<?php

declare(strict_types=1);

namespace Pterodactyl\Actions\Servers;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Contracts\Servers\ReadsServerState;
use Pterodactyl\Data\ServerState;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

final readonly class ReadServerState implements ReadsServerState
{
    private const int CACHE_SECONDS = 20;

    public function read(Server $server): ServerState
    {
        $stats = Cache::remember(
            "resources:$server->uuid",
            now()->addSeconds(self::CACHE_SECONDS),
            fn (): array => Daemon::server($server)->details(),
        );

        return ServerState::fromDaemon($stats);
    }

    /**
     * @param  list<Server>  $servers
     * @return array<string, ServerState>
     */
    public function readMany(array $servers): array
    {
        $keys = array_map(fn (Server $server): string => "resources:$server->uuid", $servers);
        /** @var array<string, DaemonStats|null> $cached */
        $cached = Cache::many($keys);
        $states = $clients = [];

        foreach ($servers as $server) {
            $stats = $cached["resources:$server->uuid"] ?? null;
            if ($stats !== null) {
                $states[$server->uuid] = ServerState::fromDaemon($stats);
            } else {
                $clients[$server->uuid] = Daemon::server($server);
            }
        }

        if ($clients === []) {
            return $states;
        }

        $responses = Http::pool(function (Pool $pool) use ($clients): void {
            foreach ($clients as $client) {
                $client->poolDetails($pool);
            }
        }, concurrency: 10);

        $fresh = [];
        foreach ($clients as $uuid => $client) {
            $response = $responses[$uuid] ?? null;
            if (! $response instanceof Response || ! $response->successful()) {
                continue;
            }

            try {
                $stats = $client->decodeDetails($response);
            } catch (DaemonConnectionException $exception) {
                report($exception);

                continue;
            }

            $fresh["resources:$uuid"] = $stats;
            $states[$uuid] = ServerState::fromDaemon($stats);
        }

        if ($fresh !== []) {
            Cache::putMany($fresh, self::CACHE_SECONDS);
        }

        return $states;
    }
}
