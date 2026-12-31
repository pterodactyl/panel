<?php

declare(strict_types=1);

namespace Pterodactyl\Http\Requests\Api\Admin\Servers;

use Pterodactyl\Actions\Allocations\SwapPrimaryAllocations;
use Pterodactyl\Models\Server;

class SwapPrimaryAllocationRequest extends ServerWriteRequest
{
    /**
     * Validation rules for swapping primary allocations with another server.
     *
     * @return ValidationRules
     */
    public function rules(): array
    {
        return SwapPrimaryAllocations::rules($this->parameter('server', Server::class));
    }
}
