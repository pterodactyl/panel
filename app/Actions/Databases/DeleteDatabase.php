<?php

declare(strict_types=1);

namespace Pterodactyl\Actions\Databases;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Contracts\Databases\DeletesDatabases;
use Pterodactyl\Extensions\DynamicDatabaseConnection;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Database;
use Pterodactyl\Services\Databases\DatabaseHostGateway;

final readonly class DeleteDatabase implements DeletesDatabases
{
    public function __construct(
        private DynamicDatabaseConnection $dynamic,
        private DatabaseHostGateway $gateway,
    ) {}

    public function delete(Database $database): ?bool
    {
        $deleted = DB::transaction(function () use ($database): ?bool {
            // Server deletion already locked and removed the row before handing us the account.
            $remote = $database->exists
                ? $database->newQuery()->whereKey($database->getKey())->lockForUpdate()->firstOrFail()->remote
                : $database->remote;
            $this->dynamic->set('dynamic', $database->relationLoaded('host') ? $database->host : $database->database_host_id);
            $this->gateway->dropDatabase($database->database);
            $this->gateway->dropUser($database->username, $remote);
            $this->gateway->flush();

            return $database->delete();
        });

        Activity::event('server:database.delete')->subject($database->server, $database)->property('name', $database->database)->log();

        return $deleted;
    }
}
