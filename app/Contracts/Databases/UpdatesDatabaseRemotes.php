<?php

declare(strict_types=1);

namespace Pterodactyl\Contracts\Databases;

use Pterodactyl\Models\Database;
use Throwable;

interface UpdatesDatabaseRemotes
{
    /** @throws Throwable */
    public function update(Database $database, string $remote): Database;
}
