<?php

namespace Pterodactyl\Tests\Integration\Services\Deployment;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\Location;
use Illuminate\Support\Collection;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Pterodactyl\Services\Deployment\FindViableNodesService;

/**
 * The mariadb connection in config/database.php forces strict mode, which turns on
 * ONLY_FULL_GROUP_BY. Node selection selects `nodes.*` alongside SUM() aggregates, so
 * grouping on `nodes.id` is rejected by MariaDB with error 1055 - MySQL lets it through
 * because it infers the functional dependency from the primary key.
 *
 * These tests pin the session sql_mode so the assertion holds whichever server the suite
 * runs against, then exercise node selection and the paginated entry point.
 */
class FindViableNodesServiceGroupByTest extends IntegrationTestCase
{
    private string $originalSqlMode;

    public function setUp(): void
    {
        parent::setUp();

        Database::query()->delete();
        Server::query()->delete();
        Node::query()->delete();

        $this->originalSqlMode = (string) $this->connection()->selectOne('select @@session.sql_mode as mode')->mode;

        $this->setSqlMode('ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION');
    }

    public function tearDown(): void
    {
        $this->setSqlMode($this->originalSqlMode);

        parent::tearDown();
    }

    private function createNode(array $attributes = []): Node
    {
        return Node::factory()->create($attributes + [
            'location_id' => Location::factory()->create()->id,
        ]);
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
     * Unpaginated selection is the path ServerCreationService uses for automatic
     * deployment; it used to fail with "1055 'nodes.uuid' isn't in GROUP BY".
     */
    public function testViableNodesAreReturnedWhenOnlyFullGroupByIsEnabled(): void
    {
        $empty = $this->createNode(['memory' => 2048, 'disk' => 10240]);
        $used = $this->createNode(['memory' => 2048, 'disk' => 10240]);

        $this->createServerModel(['node_id' => $used->id, 'memory' => 1024, 'disk' => 4096]);

        $response = $this->getService()->setDisk(1024)->setMemory(1024)->handle();

        $this->assertInstanceOf(Collection::class, $response);
        $this->assertCount(2, $response);
        $this->assertSame([$empty->id, $used->id], $response->pluck('id')->all());
    }

    /**
     * The summed resource columns are what Node::isViable() and the deployable nodes
     * endpoint read, so assert the aggregate survives the rewrite rather than only
     * checking that the query stopped throwing.
     */
    public function testViableNodeResourceSumsAreAggregatedWhenOnlyFullGroupByIsEnabled(): void
    {
        $node = $this->createNode(['memory' => 4096, 'disk' => 102400]);

        $this->createServerModel(['node_id' => $node->id, 'memory' => 1024, 'disk' => 5120]);
        $this->createServerModel(['node_id' => $node->id, 'memory' => 512, 'disk' => 2048]);

        $response = $this->getService()->setDisk(1024)->setMemory(1024)->handle();

        $this->assertCount(1, $response);
        $this->assertSame(1536, (int) $response[0]->sum_memory);
        $this->assertSame(7168, (int) $response[0]->sum_disk);
    }

    /**
     * Nodes without any servers still have to come back with zeroed totals; the totals
     * now arrive from a joined subquery rather than a LEFT JOIN aggregate, which is
     * exactly where an inner-join mistake would silently drop them.
     */
    public function testNodeWithoutServersIsReturnedWithZeroSums(): void
    {
        $node = $this->createNode(['memory' => 2048, 'disk' => 10240]);

        $response = $this->getService()->setDisk(512)->setMemory(512)->handle();

        $this->assertCount(1, $response);
        $this->assertSame($node->id, $response[0]->id);
        $this->assertSame(0, (int) $response[0]->sum_memory);
        $this->assertSame(0, (int) $response[0]->sum_disk);
    }

    /**
     * The paginated branch is the second, separately built entry point into the same
     * query - it is used by the application API deployable-nodes endpoint.
     */
    public function testPaginatedViableNodesAreReturnedWhenOnlyFullGroupByIsEnabled(): void
    {
        $node = $this->createNode(['memory' => 2048, 'disk' => 10240]);

        $response = $this->getService()->setDisk(512)->setMemory(512)->handle(50, 1);

        $this->assertSame(1, $response->total());
        $this->assertSame($node->id, $response->items()[0]->id);
    }

    private function getService(): FindViableNodesService
    {
        return $this->app->make(FindViableNodesService::class);
    }
}
