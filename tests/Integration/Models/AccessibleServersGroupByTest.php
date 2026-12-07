<?php

namespace Pterodactyl\Tests\Integration\Models;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\Permission;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Models\Filters\AdminServerFilter;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

/**
 * The panel's mariadb connection enables strict mode, which turns on
 * ONLY_FULL_GROUP_BY. MySQL 5.7+ still accepts `SELECT servers.* ... GROUP BY
 * servers.id` because it infers the functional dependency, MariaDB does not and
 * raises error 1055 instead.
 *
 * These tests pin the session sql_mode so the behaviour is identical whichever
 * server the suite runs against, and then exercise the queries that used to
 * depend on that MySQL-only relaxation.
 */
class AccessibleServersGroupByTest extends IntegrationTestCase
{
    private string $originalSqlMode;

    public function setUp(): void
    {
        parent::setUp();

        $this->originalSqlMode = (string) $this->connection()->selectOne('select @@session.sql_mode as mode')->mode;

        $this->setSqlMode('ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION');
    }

    public function tearDown(): void
    {
        $this->setSqlMode($this->originalSqlMode);

        parent::tearDown();
    }

    private function connection(): ConnectionInterface
    {
        return $this->app->make('db')->connection();
    }

    private function setSqlMode(string $mode): void
    {
        $this->connection()->statement('set session sql_mode = ?', [$mode]);
    }

    /**
     * The list endpoint calls accessibleServers()->pluck('id'), which keeps the
     * `select servers.*` clause and therefore still trips ONLY_FULL_GROUP_BY.
     */
    public function testUserCanListServersTheyOwnWhenOnlyFullGroupByIsEnabled(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $server = $this->createServerModel(['user_id' => $user->id]);

        $this->actingAs($user)
            ->getJson('/api/client')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attributes.identifier', $server->uuidShort);
    }

    /**
     * A user who is a subuser of one server and the owner of another gets a
     * duplicate row from the join, which the grouping used to collapse.
     */
    public function testSubuserServerListIsNotDuplicatedByTheSubuserJoin(): void
    {
        /** @var User $user */
        $user = User::factory()->create();

        $owned = $this->createServerModel(['user_id' => $user->id]);
        $shared = $this->createServerModel();

        Subuser::query()->create([
            'user_id' => $user->id,
            'server_id' => $shared->id,
            'permissions' => [Permission::ACTION_WEBSOCKET_CONNECT],
        ]);

        $response = $this->actingAs($user)->getJson('/api/client')->assertOk();

        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('meta.pagination.total', 2);

        $attributes = array_column($response->json('data'), 'attributes');
        $this->assertSame(
            [$owned->uuidShort, $shared->uuidShort],
            array_column($attributes, 'identifier'),
        );
    }

    /**
     * The admin server listing filters through AdminServerFilter, which has the
     * same `select servers.* ... group by servers.id` shape. Exercised through the
     * builder rather than the view, since rendering admin views is not supported
     * in the integration harness (it depends on the LARAVEL_START constant).
     */
    public function testAdminServerFilterWorksWhenOnlyFullGroupByIsEnabled(): void
    {
        /** @var User $admin */
        $admin = User::factory()->create(['root_admin' => true]);

        $matching = $this->createServerModel(['user_id' => $admin->id, 'name' => 'Findable']);
        $this->createServerModel(['user_id' => $admin->id, 'name' => 'Unrelated']);

        $query = Server::query();
        (new AdminServerFilter())($query, 'Findable', 'filter');

        $rows = $query->get();

        $this->assertSame([$matching->id], $rows->pluck('id')->all());
    }
}
