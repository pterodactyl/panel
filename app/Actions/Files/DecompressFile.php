<?php

declare(strict_types=1);

namespace Pterodactyl\Actions\Files;

use Pterodactyl\Contracts\Files\DecompressesFiles;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

final readonly class DecompressFile implements DecompressesFiles
{
    public function decompress(Server $server, ?string $root, string $file, ?string $destination = null, ?bool $overwrite = null): void
    {
        set_time_limit(300);
        Daemon::server($server)->files()->decompressFile($root, $file, $destination, $overwrite);

        $activity = Activity::event('server:file.decompress')->subject($server)->property(['directory' => $root, 'files' => $file]);
        if ($destination !== null) {
            $activity->property('destination', $destination);
        }

        if ($overwrite === true) {
            $activity->property('overwrite', true);
        }

        $activity->log();
    }
}
