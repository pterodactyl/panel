<?php

declare(strict_types=1);

namespace Pterodactyl\Actions\Files;

use Pterodactyl\Contracts\Files\CopiesFiles;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

final readonly class CopyFile implements CopiesFiles
{
    public function copy(Server $server, string $location, bool $returnName = false): ?string
    {
        $name = Daemon::server($server)->files()->copyFile($location, $returnName);

        Activity::event('server:file.copy')->subject($server)->property('file', $location)->log();

        return $name;
    }
}
