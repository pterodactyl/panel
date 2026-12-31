<?php

declare(strict_types=1);

namespace Pterodactyl\Actions\Allocations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Pterodactyl\Contracts\Allocations\SwapsPrimaryAllocations;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;

final readonly class SwapPrimaryAllocations implements SwapsPrimaryAllocations
{
    /**
     * @return NormalizedValidationRules
     */
    public static function rules(Server $server): array
    {
        return [
            'server_id' => [
                'required',
                'bail',
                'integer',
                Rule::notIn([$server->id]),
                Rule::exists('servers', 'id')->where('node_id', $server->node_id),
            ],
        ];
    }

    public function swap(Server $server, Server $other): Server
    {
        [$server, $other] = DB::transaction(function () use ($server, $other): array {
            // Locked in id order so two swaps of the same pair cannot deadlock.
            $servers = Server::query()
                ->with(['node', 'transfer'])
                ->whereKey([$server->id, $other->id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Checked under the lock, so neither server can change node before the swap.
            $server = $servers->findOrFail($server->id);
            Validator::make(['server_id' => $other->id], self::rules($server))->validate();
            $other = $servers->findOrFail($other->id);

            $server->validateTransferState();
            $other->validateTransferState();

            $this->exchange($server, $other);

            return [$server->refresh(), $other->refresh()];
        });

        foreach ([$server, $other] as $swapped) {
            try {
                Daemon::server($swapped)->sync();
            } catch (DaemonConnectionException $daemonConnectionException) {
                // Wings fetches fresh Panel configuration when the server boots, so a
                // failed live sync can be logged without undoing the committed change.
                Log::warning($daemonConnectionException->getMessage(), ['exception' => $daemonConnectionException, 'server_id' => $swapped->id]);
            }
        }

        return $server;
    }

    private function exchange(Server $server, Server $other): void
    {
        [$allocationId, $otherAllocationId] = [$server->allocation_id, $other->allocation_id];

        // servers.allocation_id is unique and cannot be null, so one server is parked on a
        // placeholder that never leaves this transaction. The uuid keeps its address unique.
        $placeholderId = Allocation::query()->insertGetId(['node_id' => $server->node_id, 'ip' => $server->uuid, 'port' => 0]);

        $server->forceFill(['allocation_id' => $placeholderId])->saveOrFail();
        $other->forceFill(['allocation_id' => $allocationId])->saveOrFail();
        $server->forceFill(['allocation_id' => $otherAllocationId])->saveOrFail();

        // Notes are cleared as they are whenever an allocation leaves a server.
        Allocation::query()->whereKey($allocationId)->update(['server_id' => $other->id, 'notes' => null]);
        Allocation::query()->whereKey($otherAllocationId)->update(['server_id' => $server->id, 'notes' => null]);
        Allocation::query()->whereKey($placeholderId)->delete();
    }
}
