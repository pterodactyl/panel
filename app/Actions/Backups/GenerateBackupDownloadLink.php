<?php

declare(strict_types=1);

namespace Pterodactyl\Actions\Backups;

use Carbon\CarbonImmutable;
use LogicException;
use Pterodactyl\Contracts\Backups\GeneratesBackupDownloadLinks;
use Pterodactyl\Enum\JwtScope;
use Pterodactyl\Extensions\Backups\BackupManager;
use Pterodactyl\Extensions\Filesystem\S3Filesystem;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Nodes\NodeJwt;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final readonly class GenerateBackupDownloadLink implements GeneratesBackupDownloadLinks
{
    public function __construct(private BackupManager $backupManager, private NodeJwt $jwt) {}

    public function generate(Backup $backup, User $user): string
    {
        throw_if($backup->disk !== Backup::ADAPTER_AWS_S3 && $backup->disk !== Backup::ADAPTER_WINGS, BadRequestHttpException::class, 'The backup requested references an unknown disk driver type and cannot be downloaded.');

        if ($backup->disk === Backup::ADAPTER_AWS_S3) {
            return $this->getS3BackupUrl($backup);
        }

        $token = $this->jwt->issue(
            $backup->server->node,
            JwtScope::BackupDownload,
            identifiedBy: $user->id.$backup->server->uuid,
            expiresAt: CarbonImmutable::now()->addMinutes(15),
            user: $user,
            claims: [
                'backup_uuid' => $backup->uuid,
                'server_uuid' => $backup->server->uuid,
                'download_name' => $this->downloadName($backup),
            ],
        );

        return sprintf('%s/download/backup?token=%s', $backup->server->node->getConnectionAddress(), $token->toString());
    }

    private function downloadName(Backup $backup): string
    {
        // Leave room for both names, the UTC timestamp and the extension within a 255-byte filename.
        $part = static function (string $name, string $fallback): string {
            $clean = preg_replace('/[^\p{L}\p{M}\p{N}_-]+/u', '-', $name) ?? '';

            $part = mb_trim(mb_strcut($clean, 0, 100, 'UTF-8'), '-_');

            return $part === '' ? $fallback : $part;
        };

        // Automatically named backups already contain a timestamp.
        $name = preg_match('/^Backup at \d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $backup->name) ? 'Backup' : $backup->name;

        return sprintf('%s_%s_%s.tar.gz',
            $part($backup->server->name, 'Server'),
            $part($name, 'Backup'),
            $backup->created_at?->utc()->format('Y-m-d_H-i-s\Z') ?? $backup->uuid,
        );
    }

    private function getS3BackupUrl(Backup $backup): string
    {
        $adapter = $this->backupManager->adapter(Backup::ADAPTER_AWS_S3);
        throw_unless($adapter instanceof S3Filesystem, LogicException::class, 'The S3 backup adapter is not configured correctly.');

        $filename = $this->downloadName($backup);
        $fallback = mb_check_encoding($filename, 'ASCII') ? $filename : $backup->uuid.'.tar.gz';
        $request = $adapter->getClient()->createPresignedRequest(
            $adapter->getClient()->getCommand('GetObject', [
                'Bucket' => $adapter->getBucket(),
                'Key' => sprintf('%s/%s.tar.gz', $backup->server->uuid, $backup->uuid),
                'ContentType' => 'application/x-gzip',
                'ResponseContentDisposition' => HeaderUtils::makeDisposition('attachment', $filename, $fallback),
            ]),
            CarbonImmutable::now()->addMinutes(5)
        );

        return $request->getUri()->__toString();
    }
}
