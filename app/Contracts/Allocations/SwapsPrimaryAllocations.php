<?php

declare(strict_types=1);

namespace Pterodactyl\Contracts\Allocations;

use Illuminate\Validation\ValidationException;
use Pterodactyl\Exceptions\Http\Server\ServerStateConflictException;
use Pterodactyl\Models\Server;
use Throwable;

interface SwapsPrimaryAllocations
{
    /**
     * Exchanges the primary allocations of two servers on the same node and syncs both to
     * Wings. Additional allocations stay where they are, and the notes on the two swapped
     * allocations are cleared. Running servers use their new address after a restart.
     *
     * The other server is validated here; an error is reported under server_id.
     *
     * @throws ServerStateConflictException when either server is installing, restoring a backup or being transferred
     * @throws ValidationException
     * @throws Throwable
     */
    public function swap(Server $server, Server $other): Server;
}
