<?php

declare(strict_types=1);

namespace Pterodactyl\Tests\Pest\Integration\Api\Client\Server\ResourceUtilizationControllerTest;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Enum\Permissions;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;
use Pterodactyl\Tests\Support\Fakes\FakeDaemonServer;

uses(ClientApiIntegrationTestCase::class);
test('server resource utilization is returned', function () {
    $fake = new FakeDaemonServer;
    [$user, $server] = $this->generateTestAccount([Permissions::WebsocketConnect->value]);
    $fake->details = [];
    $response = $this->actingAs($user)->getJson("/api/client/servers/{$server->uuid}/resources");
    $response->assertOk();
    $response->assertJson(['object' => 'stats', 'attributes' => ['current_state' => 'stopped', 'is_suspended' => false, 'resources' => ['memory_bytes' => 0, 'cpu_absolute' => 0, 'disk_bytes' => 0, 'network_rx_bytes' => 0, 'network_tx_bytes' => 0]]]);
    $fake->assertDetailsFetched();
});
test('non-empty daemon payload passes through', function () {
    $fake = new FakeDaemonServer;
    [$user, $server] = $this->generateTestAccount([Permissions::WebsocketConnect->value]);
    $fake->details = ['state' => 'running', 'utilization' => ['memory_bytes' => 1048576, 'cpu_absolute' => 12.5, 'disk_bytes' => 5242880, 'network' => ['rx_bytes' => 100, 'tx_bytes' => 200], 'uptime' => 3600]];
    $response = $this->actingAs($user)->getJson("/api/client/servers/{$server->uuid}/resources");
    $response->assertOk();
    $response->assertJsonPath('attributes.current_state', 'running');
    $response->assertJsonPath('attributes.resources.memory_bytes', 1048576);
    $response->assertJsonPath('attributes.resources.cpu_absolute', 12.5);
    $response->assertJsonPath('attributes.resources.network_rx_bytes', 100);
    $response->assertJsonPath('attributes.resources.network_tx_bytes', 200);
    $fake->assertDetailsFetched();
});
test('resource utilization is cached between requests', function () {
    $fake = new FakeDaemonServer;
    [$user, $server] = $this->generateTestAccount();
    $fake->details = ['state' => 'running'];
    $this->actingAs($user)->getJson("/api/client/servers/{$server->uuid}/resources")->assertOk()->assertJsonPath('attributes.current_state', 'running');
    $fake->details = ['state' => 'offline'];
    $this->actingAs($user)->getJson("/api/client/servers/{$server->uuid}/resources")->assertOk()->assertJsonPath('attributes.current_state', 'running');
    expect($fake->callsFor('getDetails'))->toHaveCount(1);
    $this->travel(21)->seconds();
    $this->actingAs($user)->getJson("/api/client/servers/{$server->uuid}/resources")->assertOk()->assertJsonPath('attributes.current_state', 'offline');
});
test('error is returned when wings cannot report resource utilization', function () {
    $fake = new FakeDaemonServer;
    [$user, $server] = $this->generateTestAccount();
    $fake->throwable = new DaemonConnectionException(Http::failedRequest([], Response::HTTP_BAD_GATEWAY));
    $this->actingAs($user)->getJson("/api/client/servers/{$server->uuid}/resources")->assertStatus(Response::HTTP_BAD_GATEWAY)->assertJsonPath('errors.0.code', 'DaemonConnectionException');
});
test('wings errors are logged and returned as json to clients not requesting json', function () {
    Exceptions::fake();
    $fake = new FakeDaemonServer;
    [$user, $server] = $this->generateTestAccount();
    $fake->throwable = new DaemonConnectionException(Http::failedRequest([], Response::HTTP_BAD_GATEWAY));
    $this->actingAs($user)->get("/api/client/servers/{$server->uuid}/resources", ['Accept' => '*/*'])->assertStatus(Response::HTTP_BAD_GATEWAY)->assertJsonPath('errors.0.code', 'DaemonConnectionException');
    Exceptions::assertReported(DaemonConnectionException::class);
});

test('dashboard reads only accessible healthy servers and shares the individual resource cache', function () {
    [$user, $shared] = $this->generateTestAccount([Permissions::WebsocketConnect->value]);
    $owned = $this->createServerModel(['owner_id' => $user->id]);
    $private = $this->createServerModel();
    $suspended = $this->createServerModel(['owner_id' => $user->id, 'status' => 'suspended']);
    $failed = $this->createServerModel(['owner_id' => $user->id]);
    Http::fake([
        "*/api/servers/$failed->uuid" => Http::response([], 502),
        '*' => Http::response(['state' => 'running']),
    ]);
    $payload = ['servers' => [$owned->uuid, $shared->uuid, $private->uuid, $suspended->uuid, $failed->uuid]];
    $this->actingAs($user)->postJson('/api/client/resources', $payload)
        ->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonPath("data.$shared->uuid.attributes.current_state", 'running')
        ->assertJsonPath("data.$owned->uuid.object", 'stats');
    Http::assertSentCount(3);

    $this->getJson("/api/client/servers/$owned->uuid/resources")->assertOk()->assertJsonPath('attributes.current_state', 'running');
    $this->postJson('/api/client/resources', ['servers' => [$shared->uuid]])->assertOk()->assertJsonCount(1, 'data');
    Http::assertSentCount(3);
});

test('dashboard validates the server batch before contacting Wings', function () {
    [$user, $server] = $this->generateTestAccount();
    Http::fake();
    foreach ([[], ['bad'], [$server->uuid, $server->uuid], array_map(fn () => fake()->uuid(), range(1, 51))] as $servers) {
        $this->actingAs($user)->postJson('/api/client/resources', ['servers' => $servers])->assertUnprocessable();
    }
    Http::assertNothingSent();
});

test('root admins can batch other servers and malformed or unreachable Wings responses do not poison the cache', function () {
    [$admin] = $this->generateTestAccount();
    $admin->forceFill(['root_admin' => true])->saveOrFail();
    $server = $this->createServerModel();
    $offline = $this->createServerModel();
    Http::fake([
        "*/api/servers/$offline->uuid" => Http::failedConnection(),
        '*' => Http::sequence()->push(['utilization' => 'invalid'])->push(['state' => 'running'])->push(['state' => 'offline']),
    ]);
    $payload = ['servers' => [$server->uuid, $offline->uuid]];
    $this->actingAs($admin)->postJson('/api/client/resources', $payload)->assertOk()->assertJsonCount(0, 'data');
    $this->postJson('/api/client/resources', $payload)->assertOk()->assertJsonPath("data.$server->uuid.attributes.current_state", 'running');
    $this->travel(21)->seconds();
    $this->postJson('/api/client/resources', $payload)->assertOk()->assertJsonPath("data.$server->uuid.attributes.current_state", 'offline');
});

test('a full dashboard page reuses the single-server cache and does not fetch again on reload', function () {
    [$user, $first] = $this->generateTestAccount();
    $servers = [$first->uuid];
    for ($i = 1; $i < 50; $i++) {
        $servers[] = $this->createServerModel(['owner_id' => $user->id, 'node_id' => $first->node_id])->uuid;
    }

    Http::fake(['*' => Http::response(['state' => 'running'])]);
    $this->actingAs($user)->getJson("/api/client/servers/$first->uuid/resources")->assertOk();
    $this->postJson('/api/client/resources', ['servers' => $servers])->assertOk()->assertJsonCount(50, 'data');
    Http::assertSentCount(50);
    $this->postJson('/api/client/resources', ['servers' => $servers])->assertOk()->assertJsonCount(50, 'data');
    Http::assertSentCount(50);
});
