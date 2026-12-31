<?php

declare(strict_types=1);

namespace Pterodactyl\Http\Controllers\Api\Admin\Servers;

use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Subgroup;
use Pterodactyl\Contracts\Allocations\SwapsPrimaryAllocations;
use Pterodactyl\Extensions\Scribe\Attributes\ResponseFromResource;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Http\Controllers\Api\Admin\AdminApiController;
use Pterodactyl\Http\Requests\Api\Admin\Servers\SwapPrimaryAllocationRequest;
use Pterodactyl\Http\Resources\Api\Admin\ServerResource;
use Pterodactyl\Models\Server;

#[Group('Admin API', 'Root administrator endpoints for managing panel configuration and resources.')]
#[Subgroup('Servers', 'Create, update, retrieve, and operate servers.')]
class SwapPrimaryAllocationController extends AdminApiController
{
    /**
     * Swap primary allocations.
     */
    #[Endpoint('Swap server primary allocation', 'Exchanges the primary allocations of two servers on the same node.')]
    #[BodyParam('server_id', 'integer', 'The server to swap primary allocations with. It must be on the same node.', required: true, example: 2)]
    #[ResponseFromResource(ServerResource::class, Server::class, description: 'Primary allocations swapped.', factoryStates: ['withRelationships'], resourceKey: 'server')]
    public function __invoke(SwapPrimaryAllocationRequest $request, SwapsPrimaryAllocations $allocations, Server $server): ServerResource
    {
        $other = Server::query()->findOrFail($request->safe()->integer('server_id'));
        $server = $allocations->swap($server, $other);

        Activity::event('admin:server.swap-allocation')
            ->subject($server, $other)
            ->property('name', $server->name)
            ->property('other', $other->name)
            ->log();

        return ServerResource::make($server);
    }
}
