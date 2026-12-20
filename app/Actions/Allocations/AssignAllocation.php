<?php

declare(strict_types=1);

namespace Pterodactyl\Actions\Allocations;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Contracts\Allocations\AssignsAllocations;
use Pterodactyl\Contracts\Allocations\AssignsAvailableAllocations;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;

final readonly class AssignAllocation implements AssignsAllocations
{
    public function __construct(private AssignsAvailableAllocations $assignable) {}

    public function assign(Server $server): Allocation
    {
        return DB::transaction(function () use ($server): Allocation {
            // Lock the server row rather than a range of allocations so assigns on different servers cannot deadlock.
            // The count below must stay a plain read so it sees rows committed while waiting on this lock.
            $server = $server->newQuery()->whereKey($server->getKey())->lockForUpdate()->firstOrFail();

            throw_if($server->allocations()->count() >= $server->allocation_limit, DisplayException::class, 'Cannot assign additional allocations to this server: limit has been reached.');

            return $this->assignable->assignAvailable($server);
        });
    }
}
