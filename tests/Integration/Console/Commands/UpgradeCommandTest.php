<?php

declare(strict_types=1);

namespace Pterodactyl\Tests\Pest\Integration\Console\Commands\UpgradeCommandTest;

use Closure;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use Pterodactyl\Console\Commands\UpgradeCommand;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use RuntimeException;

uses(IntegrationTestCase::class);

const OPTIONS = ['--user' => 'tester', '--group' => 'tester', '--no-interaction' => true];

/** @param array<string, mixed> $overrides */
function release(string $tag, array $overrides = []): array
{
    return ['tag_name' => $tag, 'draft' => false, 'prerelease' => false, ...$overrides];
}

/**
 * Fakes the GitHub releases API. By default it lists a newer 2.x draft and prerelease, a 1.x
 * release published after the newest 2.x one, and an old tag that isn't a plain version.
 *
 * @param  list<array<string, mixed>>|null  $releases
 */
function fakeReleases(?array $releases = null): void
{
    Http::fake([UpgradeCommand::RELEASES_URL.'*' => Http::response($releases ?? [
        release('v2.2.0', ['draft' => true]),
        release('v2.2.0-beta.1', ['prerelease' => true]),
        release('v1.15.9'),
        release('v2.1.0'),
        release('v2.0.10'),
        release('v0.7.8-fixed'),
    ])]);
}

/**
 * Fakes every process. The archive check reads config/app.php from the archive, so the fake
 * writes one carrying $version where tar would have unpacked it, or none when $version is null.
 *
 * @param  array{archive?: string|null, permissions?: int|null}  $seen
 */
function fakeProcesses(?string $version = '2.1.0', ?string $failed = null, array &$seen = []): void
{
    Process::fake(function (PendingProcess $process) use ($version, $failed, &$seen) {
        $command = $process->command;
        $step = match (true) {
            $command[0] === PHP_BINARY => $command[2],
            $command[0] === 'tar' && end($command) === 'config/app.php' => 'check',
            default => $command[0],
        };

        if ($step === 'curl') {
            $seen['archive'] = $command[4];
            $seen['permissions'] = fileperms(dirname($command[4])) & 0777;
        }

        if ($step === $failed) {
            return Process::result(errorOutput: 'Deployment failed', exitCode: 1);
        }

        if ($step === 'check' && $version !== null) {
            File::ensureDirectoryExists($command[4].'/config');
            File::put($command[4].'/config/app.php', "<?php\n\nreturn [\n    'version' => '{$version}',\n];\n");
        }

        return Process::result();
    });
}

function artisan(string $command): Closure
{
    return fn (PendingProcess $process): bool => $process->command === [PHP_BINARY, 'artisan', $command, '--no-interaction'];
}

test('upgrade downloads the newest published 2.x release', function (): void {
    fakeReleases();
    fakeProcesses();

    expect(Artisan::call('p:upgrade', OPTIONS))->toBe(0);

    Process::assertRan(fn (PendingProcess $process): bool => $process->command[0] === 'curl'
        && end($process->command) === 'https://github.com/pterodactyl/panel/releases/download/v2.1.0/panel.tar.gz');
    Process::assertRan(fn (PendingProcess $process): bool => $process->command[0] === 'tar' && $process->command[1] === '-xzvf');
    Process::assertRan(artisan('up'));
    expect(Artisan::output())->toContain('Panel has been successfully upgraded.');
});

test('upgrade downloads the requested release', function (string $release): void {
    fakeProcesses('2.0.10');

    expect(Artisan::call('p:upgrade', [...OPTIONS, '--release' => $release]))->toBe(0);

    Http::assertNothingSent();
    Process::assertRan(fn (PendingProcess $process): bool => $process->command[0] === 'curl'
        && end($process->command) === 'https://github.com/pterodactyl/panel/releases/download/v2.0.10/panel.tar.gz');
})->with(['2.0.10', 'v2.0.10']);

test('upgrade refuses a release from another major version before changing anything', function (): void {
    fakeProcesses();

    expect(fn () => Artisan::call('p:upgrade', [...OPTIONS, '--release' => '1.15.9']))
        ->toThrow(RuntimeException::class, 'Release 1.15.9 is not a 2.x release.');

    Process::assertNothingRan();
});

test('upgrade refuses an archive from another major version and stays online', function (?string $version, string $message): void {
    $seen = [];
    fakeProcesses($version, seen: $seen);

    expect(fn () => Artisan::call('p:upgrade', [...OPTIONS, '--url' => 'https://example.com/panel.tar.gz']))
        ->toThrow(RuntimeException::class, $message);

    Process::assertNotRan(artisan('down'));
    Process::assertNotRan(fn (PendingProcess $process): bool => $process->command[0] === 'tar' && $process->command[1] === '-xzvf');
    $this->assertDirectoryDoesNotExist(dirname($seen['archive']));
})->with([
    ['1.15.9', 'The downloaded archive is Panel 1.15.9, not a 2.x release.'],
    ['canary', 'The downloaded archive is Panel canary, not a 2.x release.'],
    [null, 'The downloaded archive is not a Panel 2.x release.'],
]);

test('upgrade looks past the first page of releases', function (): void {
    $firstPage = array_map(fn (int $patch): array => release("v1.15.{$patch}"), range(1, 100));
    Http::fake([UpgradeCommand::RELEASES_URL.'*' => Http::sequence()->push($firstPage)->push([release('v2.0.3')])]);
    fakeProcesses('2.0.3');

    expect(Artisan::call('p:upgrade', OPTIONS))->toBe(0);

    Http::assertSentCount(2);
    Process::assertRan(fn (PendingProcess $process): bool => $process->command[0] === 'curl'
        && end($process->command) === 'https://github.com/pterodactyl/panel/releases/download/v2.0.3/panel.tar.gz');
});

test('upgrade refuses a release that is not a full version number', function (): void {
    fakeProcesses();

    expect(fn () => Artisan::call('p:upgrade', [...OPTIONS, '--release' => '2.1']))
        ->toThrow(InvalidArgumentException::class, '--release must be a full version number, such as 2.0.1.');

    Process::assertNothingRan();
});

test('upgrade explains how to continue when GitHub cannot be reached', function (Closure $response): void {
    Http::fake([UpgradeCommand::RELEASES_URL.'*' => $response]);
    fakeProcesses();

    expect(fn () => Artisan::call('p:upgrade', OPTIONS))
        ->toThrow(RuntimeException::class, 'Pass --release to choose the release to install.');

    Process::assertNothingRan();
})->with([
    'rate limited' => fn (): Closure => fn () => Http::response(['message' => 'API rate limit exceeded'], 403),
    'unreachable' => fn (): Closure => fn () => Http::failedConnection(),
]);

test('upgrade stops when no 2.x release has been published', function (): void {
    fakeReleases([release('v1.15.9'), release('v2.0.0', ['draft' => true])]);
    fakeProcesses();

    expect(fn () => Artisan::call('p:upgrade', OPTIONS))
        ->toThrow(RuntimeException::class, 'No 2.x release has been published yet.');

    Process::assertNothingRan();
});

test('upgrade stays online when the download fails', function (string $failed): void {
    fakeReleases();
    $seen = [];
    fakeProcesses(failed: $failed, seen: $seen);

    expect(fn () => Artisan::call('p:upgrade', OPTIONS))->toThrow(ProcessFailedException::class);

    Process::assertNotRan(artisan('down'));
    expect($seen['permissions'])->toBe(0700);
    $this->assertDirectoryDoesNotExist(dirname($seen['archive']));
})->with(['curl', 'check']);

test('upgrade keeps maintenance enabled and reports failure when a deployment step fails', function (string $failed): void {
    fakeReleases();
    $seen = [];
    fakeProcesses(failed: $failed, seen: $seen);

    expect(fn () => Artisan::call('p:upgrade', OPTIONS))->toThrow(ProcessFailedException::class);

    Process::assertRan(artisan('down'));
    Process::assertNotRan(artisan('up'));
    expect(Artisan::output())->not->toContain('Panel has been successfully upgraded.');
    $this->assertDirectoryDoesNotExist(dirname($seen['archive']));
})->with(['tar', 'chmod', 'composer', 'view:clear', 'config:clear', 'migrate', 'chown', 'queue:restart']);

test('upgrade leaves maintenance only after every deployment step succeeds', function (): void {
    Process::fake();

    expect(Artisan::call('p:upgrade', ['--skip-download' => true, ...OPTIONS]))->toBe(0);

    Http::assertNothingSent();
    Process::assertRan(fn (PendingProcess $process): bool => $process->command === [PHP_BINARY, 'artisan', 'migrate', '--no-interaction', '--force', '--seed']);
    Process::assertRan(fn (PendingProcess $process): bool => $process->command === [PHP_BINARY, 'artisan', 'up', '--no-interaction']);
    Process::assertRanTimes(fn (PendingProcess $process): bool => true, 9);
    expect(Artisan::output())->toContain('Panel has been successfully upgraded.');
});
