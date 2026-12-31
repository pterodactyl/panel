<?php

declare(strict_types=1);

namespace Pterodactyl\Tests\Pest\Integration\Api\Admin\Servers\SwapPrimaryAllocationControllerTest;

use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Server;
use Pterodactyl\Tests\Integration\Api\Admin\AdminApiIntegrationTestCase;
use Pterodactyl\Tests\Support\Fakes\FakeDaemonServer;

uses(AdminApiIntegrationTestCase::class);

test('primary allocations are swapped and logged against both servers', function (): void {
    $server = $this->createServerModel();
    $other = $this->createServerModel(['node_id' => $server->node_id]);
    $fake = new FakeDaemonServer;

    $this->postJson(route('api.admin.servers.swap-allocation', ['server' => $server->id]), ['server_id' => $other->id])
        ->assertOk()
        ->assertJsonPath('object', 'server')
        ->assertJsonPath('attributes.id', $server->id)
        ->assertJsonPath('attributes.allocation', $other->allocation_id);

    expect($other->refresh()->allocation_id)->toBe($server->allocation_id);
    $fake->assertSyncedTimes(2);

    $log = ActivityLog::query()->where('event', 'admin:server.swap-allocation')->sole();
    expect($log->properties->all())->toMatchArray(['name' => $server->name, 'other' => $other->name])
        ->and($log->subjects()->pluck('subject_id')->all())->toEqualCanonicalizing([$server->id, $other->id]);
});

test('the other server is validated', function (string $case, string $rule): void {
    $server = $this->createServerModel();
    $fake = new FakeDaemonServer;
    $payload = match ($case) {
        'missing' => [],
        'itself' => ['server_id' => $server->id],
        'another node' => ['server_id' => $this->createServerModel()->id],
        'unknown' => ['server_id' => 0],
    };

    $this->postJson(route('api.admin.servers.swap-allocation', ['server' => $server->id]), $payload)
        ->assertUnprocessable()
        ->assertJsonCount(1, 'errors')
        ->assertJsonPath('errors.0.meta.source_field', 'server_id')
        ->assertJsonPath('errors.0.meta.rule', $rule);

    expect($fake->callsFor('sync'))->toBe([]);
})->with([['missing', 'required'], ['itself', 'not_in'], ['another node', 'exists'], ['unknown', 'exists']]);

test('a busy server is reported as a conflict', function (): void {
    $server = $this->createServerModel();
    $other = $this->createServerModel(['node_id' => $server->node_id, 'status' => Server::STATUS_INSTALLING]);

    $this->postJson(route('api.admin.servers.swap-allocation', ['server' => $server->id]), ['server_id' => $other->id])
        ->assertConflict();

    expect($server->refresh()->allocation_id)->not->toBe($other->refresh()->allocation_id);
});
