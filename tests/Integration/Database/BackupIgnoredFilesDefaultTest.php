<?php

namespace Pterodactyl\Tests\Integration\Database;

use Pterodactyl\Models\Backup;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

class BackupIgnoredFilesDefaultTest extends IntegrationTestCase
{
    /**
     * The `backups.ignored_files` column is NOT NULL with no default, but the model casts it to an
     * array and the factory does not set it. On a strict-mode connection MySQL/MariaDB reject the
     * insert outright with "Field 'ignored_files' doesn't have a default value" instead of writing
     * an empty string, so every factory-created backup blows up.
     */
    public function testBackupFactoryProvidesIgnoredFilesSoStrictModeInsertsSucceed()
    {
        // Force strict mode on this connection so the test does not depend on the ambient
        // DB_STRICT_MODE setting, which differs between the mysql and mariadb connections.
        DB::statement("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");

        $server = $this->createServerModel();
        $backup = Backup::factory()->create(['server_id' => $server->id]);

        $this->assertSame([], $backup->refresh()->ignored_files);
        $this->assertDatabaseHas('backups', ['id' => $backup->id, 'ignored_files' => '[]']);
    }
}
