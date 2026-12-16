<?php

declare(strict_types=1);

namespace Pterodactyl\Contracts\Files;

use Pterodactyl\Models\Server;

interface DecompressesFiles
{
    /**
     * Extracts an archive. Without a destination or overwrite option the archive is extracted into
     * the root directory and replaces the files that exist there. With either it is extracted into the
     * destination, and files that exist are only replaced when overwrite is true.
     */
    public function decompress(Server $server, ?string $root, string $file, ?string $destination = null, ?bool $overwrite = null): void;
}
