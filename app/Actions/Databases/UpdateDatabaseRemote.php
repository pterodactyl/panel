<?php

declare(strict_types=1);

namespace Pterodactyl\Actions\Databases;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Contracts\Databases\UpdatesDatabaseRemotes;
use Pterodactyl\Extensions\DynamicDatabaseConnection;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Database;
use Pterodactyl\Services\Databases\DatabaseHostGateway;
use RuntimeException;
use Throwable;

final readonly class UpdateDatabaseRemote implements UpdatesDatabaseRemotes
{
    public function __construct(
        private DynamicDatabaseConnection $dynamic,
        private DatabaseHostGateway $gateway,
    ) {}

    /** @return NormalizedValidationRules */
    public static function rules(): array
    {
        return ['remote' => [...CreateDatabase::REMOTE, 'max:191']];
    }

    public function update(Database $database, string $remote): Database
    {
        Validator::validate(['remote' => $remote], self::rules());
        $previous = null;

        try {
            $database = DB::transaction(function () use ($database, $remote, &$previous): Database {
                $current = $database->newQuery()->whereKey($database->getKey())->lockForUpdate()->firstOrFail();
                $from = $current->remote;
                if ($from === $remote) {
                    return $current;
                }

                $this->dynamic->set('dynamic', $current->database_host_id);
                if (! $current->update(['remote' => $remote]) || ! $this->gateway->renameUser($current->username, $from, $remote)) {
                    throw new RuntimeException('Failed to update database connections.');
                }

                $previous = $from;
                $this->gateway->flush();

                return $current;
            });
        } catch (Throwable $exception) {
            // The host commits RENAME USER separately. Undo it if a later step fails.
            if ($previous !== null) {
                rescue(function () use ($database, $remote, $previous): void {
                    $this->gateway->renameUser($database->username, $remote, $previous);
                    $this->gateway->flush();
                });
            }

            throw $exception;
        }

        if ($previous !== null) {
            Activity::event('server:database.update-remote')->subject($database->server, $database)
                ->property('name', $database->database)->property('old', $previous)->property('new', $remote)->log();
        }

        return $database;
    }
}
