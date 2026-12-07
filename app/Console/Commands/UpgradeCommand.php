<?php

declare(strict_types=1);

namespace Pterodactyl\Console\Commands;

use Closure;
use Exception;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Pterodactyl\Services\FilesystemChanges;
use RuntimeException;
use Symfony\Component\Console\Helper\ProgressBar;

#[Description('Downloads a new archive for Pterodactyl from GitHub and then executes the normal upgrade commands.')]
#[Signature('p:upgrade
        {--user= : The user that PHP runs under. All files will be owned by this user.}
        {--group= : The group that PHP runs under. All files will be owned by this group.}
        {--url= : The specific archive to download.}
        {--release= : A specific Pterodactyl version to download from GitHub. Leave blank to use the latest 2.x release.}
        {--skip-download : If set no archive will be downloaded.}')]
class UpgradeCommand extends Command
{
    public const string RELEASES_URL = 'https://api.github.com/repos/pterodactyl/panel/releases';

    protected const string DEFAULT_URL = 'https://github.com/pterodactyl/panel/releases/download/v%s/panel.tar.gz';

    /**
     * The only major version this command installs. Moving between major versions takes
     * the manual upgrade guide: unpacking one over the other leaves the Panel offline.
     */
    private const int MAJOR_VERSION = 2;

    private const string UPGRADE_GUIDE_URL = 'https://docs.pterodactyl.io/v2/upgrading/upgrading-from-v1';

    /**
     * Executes an upgrade command which will run through all of our standard
     * commands for Pterodactyl and enable users to basically just download
     * the archive and execute this and be done.
     *
     * This places the application in maintenance mode as well while the commands
     * are being executed.
     *
     * @throws Exception
     */
    public function handle(FilesystemChanges $files): int
    {
        $skipDownload = $this->option('skip-download');
        $url = null;
        if (! $skipDownload) {
            $url = $this->getUrl();
            $this->output->warning('This command does not verify the integrity of downloaded assets. Please ensure that you trust the download source before continuing. If you do not wish to download an archive, please indicate that using the --skip-download flag, or answering "no" to the question below.');
            $this->output->comment('Download Source (set with --url=):');
            $this->line($url);
        }

        $user = is_string($this->option('user')) ? $this->option('user') : 'www-data';
        $group = is_string($this->option('group')) ? $this->option('group') : 'www-data';
        if ($this->input->isInteractive()) {
            if (! $skipDownload) {
                $skipDownload = ! $this->confirm('Would you like to download and unpack the archive above?', true);
            }

            if (($this->option('user')) === null) {
                $ownerId = fileowner('public');
                $userDetails = $ownerId !== false ? posix_getpwuid($ownerId) : false;
                $user = $userDetails !== false ? $userDetails['name'] : 'www-data';

                if (! $this->confirm("Your webserver user has been detected as <fg=blue>[{$user}]:</> is this correct?", true)) {
                    $user = $this->anticipate(
                        'Please enter the name of the user running your webserver process. This varies from system to system, but is generally "www-data", "nginx", or "apache".',
                        [
                            'www-data',
                            'nginx',
                            'apache',
                        ]
                    );
                    throw_unless(is_string($user), InvalidArgumentException::class, 'A webserver user is required.');
                }
            }

            if (($this->option('group')) === null) {
                $groupId = filegroup('public');
                $groupDetails = $groupId !== false ? posix_getgrgid($groupId) : false;
                $group = $groupDetails !== false ? $groupDetails['name'] : 'www-data';

                if (! $this->confirm("Your webserver group has been detected as <fg=blue>[{$group}]:</> is this correct?", true)) {
                    $group = $this->anticipate(
                        'Please enter the name of the group running your webserver process. Normally this is the same as your user.',
                        [
                            'www-data',
                            'nginx',
                            'apache',
                        ]
                    );
                    throw_unless(is_string($group), InvalidArgumentException::class, 'A webserver group is required.');
                }
            }

            if (! $this->confirm('Are you sure you want to run the upgrade process for your Panel?')) {
                $this->warn('Upgrade process terminated by user.');

                return self::SUCCESS;
            }
        }

        $download = ! $skipDownload && $url !== null;
        $bar = $this->output->createProgressBar($download ? 11 : 9);
        $bar->start();

        $directory = null;

        try {
            // The archive is downloaded and checked before maintenance mode, so a failed
            // download or an archive from another major version leaves the Panel online.
            $archive = null;
            if ($download) {
                $directory = storage_path('app/.upgrade-'.Str::uuid());
                throw_unless(File::makeDirectory($directory, 0700, true), Exception::class, 'Unable to create a temporary upgrade directory.');
                $archive = $directory.DIRECTORY_SEPARATOR.'panel.tar.gz';

                $this->withProgress($bar, fn () => $this->download($url, $archive, $directory));
            }

            $this->withProgress($bar, fn () => $this->runArtisan('down'));

            if ($archive !== null) {
                $this->withProgress($bar, fn () => $this->runProcess(['tar', '-xzvf', $archive, '--directory', $this->getLaravel()->basePath()]));
            }

            $this->withProgress($bar, fn () => $this->runProcess(['chmod', '-R', '755', 'storage', 'bootstrap/cache']));

            $this->withProgress($bar, function (): void {
                $command = ['composer', 'install', '--no-ansi'];
                if ($this->getLaravel()->isProduction() && ! config('app.debug')) {
                    $command[] = '--optimize-autoloader';
                    $command[] = '--no-dev';
                }

                $this->runProcess($command);
            });

            $this->withProgress($bar, fn () => $this->runArtisan('view:clear'));
            $this->withProgress($bar, fn () => $this->runArtisan('config:clear'));
            $this->withProgress($bar, fn () => $this->runArtisan('migrate', ['--force', '--seed']));
            $this->withProgress($bar, fn () => $this->runProcess(['chown', '-R', "{$user}:{$group}", $this->getLaravel()->basePath()]));
            $this->withProgress($bar, fn () => $this->runArtisan('queue:restart'));
            $this->withProgress($bar, fn () => $this->runArtisan('up'));
        } finally {
            if ($directory !== null) {
                rescue(fn () => $files->delete($directory));
            }
        }

        $this->newLine(2);
        $this->info('Panel has been successfully upgraded. Please ensure you also update any Wings instances: https://pterodactyl.io/docs/v2/wings/upgrading');

        return self::SUCCESS;
    }

    protected function withProgress(ProgressBar $bar, Closure $callback): void
    {
        $bar->clear();
        $callback();
        $bar->advance();
        $bar->display();
    }

    protected function getUrl(): string
    {
        $url = $this->option('url');
        if (is_string($url) && $url !== '') {
            return $url;
        }

        $release = $this->option('release');
        if (is_string($release) && $release !== '') {
            $release = mb_ltrim($release, 'v');
            throw_if(
                $this->majorVersion($release) === null,
                InvalidArgumentException::class,
                sprintf('--release must be a full version number, such as %d.0.1.', self::MAJOR_VERSION),
            );
            throw_unless(
                $this->majorVersion($release) === self::MAJOR_VERSION,
                RuntimeException::class,
                $this->otherMajorMessage(sprintf('Release %s is not a %d.x release.', $release, self::MAJOR_VERSION)),
            );

            return sprintf(self::DEFAULT_URL, $release);
        }

        return sprintf(self::DEFAULT_URL, $this->latestRelease());
    }

    /**
     * The newest published, stable release of this major version. GitHub's "latest release"
     * is not used: it can point at another major version, such as a 1.x release published
     * after 2.0.
     */
    private function latestRelease(): string
    {
        $latest = null;
        for ($page = 1; $page <= 10; $page++) {
            try {
                $releases = Http::acceptJson()
                    ->connectTimeout(5)
                    ->timeout(15)
                    ->get(self::RELEASES_URL, ['per_page' => 100, 'page' => $page])
                    ->throw()
                    ->json();
            } catch (ConnectionException|RequestException $exception) {
                // Unauthenticated GitHub API requests are rate limited per IP address, which
                // shared hosts can run into.
                throw new RuntimeException(sprintf('Could not look up the newest %d.x release on GitHub: %s Pass --release to choose the release to install.', self::MAJOR_VERSION, mb_rtrim($exception->getMessage(), '.').'.'), $exception->getCode(), previous: $exception);
            }

            if (! is_array($releases)) {
                break;
            }

            foreach ($releases as $release) {
                if (! is_array($release) || ($release['draft'] ?? true) !== false || ($release['prerelease'] ?? true) !== false) {
                    continue;
                }

                $tag = $release['tag_name'] ?? null;
                if (! is_string($tag) || preg_match('/^v(\d+\.\d+\.\d+)$/', $tag, $matches) !== 1) {
                    continue;
                }

                $version = $matches[1];
                if ($this->majorVersion($version) === self::MAJOR_VERSION && ($latest === null || version_compare($version, $latest, '>'))) {
                    $latest = $version;
                }
            }

            if (count($releases) < 100) {
                break;
            }
        }

        if ($latest === null) {
            throw new RuntimeException(sprintf('No %d.x release has been published yet. Pass --release or --url to choose the archive to install.', self::MAJOR_VERSION));
        }

        return $latest;
    }

    /**
     * Downloads the archive and checks, from the version it carries, that it is a release of
     * this major version. This also covers --url, where the version isn't known in advance.
     */
    private function download(string $url, string $archive, string $directory): void
    {
        $this->runProcess(['curl', '--fail', '--location', '--output', $archive, $url]);
        $this->runProcess(['tar', '-xzf', $archive, '--directory', $directory, 'config/app.php']);

        $config = $directory.'/config/app.php';
        $version = File::exists($config) && preg_match("/'version'\s*=>\s*'([^']+)'/", File::get($config), $matches) === 1 ? $matches[1] : null;

        throw_unless(
            $version !== null && $this->majorVersion($version) === self::MAJOR_VERSION,
            RuntimeException::class,
            $this->otherMajorMessage($version === null
                ? sprintf('The downloaded archive is not a Panel %d.x release.', self::MAJOR_VERSION)
                : sprintf('The downloaded archive is Panel %s, not a %d.x release.', $version, self::MAJOR_VERSION)),
        );
    }

    private function majorVersion(string $version): ?int
    {
        return preg_match('/^(\d+)\.\d+\.\d+/', $version, $matches) === 1 ? (int) $matches[1] : null;
    }

    private function otherMajorMessage(string $problem): string
    {
        return sprintf(
            '%s p:upgrade only installs %d.x releases. To move between major versions, follow %s',
            $problem,
            self::MAJOR_VERSION,
            self::UPGRADE_GUIDE_URL,
        );
    }

    /** @param list<string> $arguments */
    private function runArtisan(string $command, array $arguments = []): void
    {
        $this->runProcess([PHP_BINARY, 'artisan', $command, '--no-interaction', ...$arguments]);
    }

    /** @param list<string> $command */
    private function runProcess(array $command): void
    {
        $this->line('$upgrader> '.implode(' ', $command));
        Process::path($this->getLaravel()->basePath())
            ->timeout(10 * 60)
            ->run($command, fn (string $type, string $output) => $this->output->write($output))
            ->throw();
    }
}
