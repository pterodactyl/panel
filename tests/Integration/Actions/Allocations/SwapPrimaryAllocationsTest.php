<?php

declare(strict_types=1);

namespace Pterodactyl\Tests\Pest\Integration\Actions\Allocations\SwapPrimaryAllocationsTest;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Contracts\Allocations\SwapsPrimaryAllocations;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Exceptions\Http\Server\ServerStateConflictException;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerTransfer;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Pterodactyl\Tests\Support\Fakes\FakeDaemonServer;

uses(IntegrationTestCase::class, DatabaseTransactions::class);

beforeEach(function (): void {
    $this->fake = new FakeDaemonServer;
    $this->server = $this->createServerModel();
    $this->other = $this->createServerModel(['node_id' => $this->server->node_id]);
});

test('two servers exchange their primary allocations and keep the additional ones', function (): void {
    $primary = $this->server->allocation;
    $otherPrimary = $this->other->allocation;
    $primary->update(['notes' => 'Primary notes']);
    $otherPrimary->update(['notes' => 'Other notes']);
    $additional = Allocation::factory()->create(['node_id' => $this->server->node_id, 'server_id' => $this->server->id, 'notes' => 'Additional notes']);
    $count = Allocation::query()->count();

    $server = $this->app->make(SwapsPrimaryAllocations::class)->swap($this->server, $this->other);

    expect($server->allocation->is($otherPrimary))->toBeTrue()
        ->and($server->allocations()->pluck('id')->all())->toEqualCanonicalizing([$otherPrimary->id, $additional->id])
        ->and($this->other->refresh()->allocation_id)->toBe($primary->id)
        ->and($primary->refresh()->only(['server_id', 'notes']))->toBe(['server_id' => $this->other->id, 'notes' => null])
        ->and($otherPrimary->refresh()->only(['server_id', 'notes']))->toBe(['server_id' => $this->server->id, 'notes' => null])
        ->and($additional->refresh()->only(['server_id', 'notes']))->toBe(['server_id' => $this->server->id, 'notes' => 'Additional notes'])
        // The placeholder the swap goes through is gone.
        ->and(Allocation::query()->count())->toBe($count);
    expect(array_column($this->fake->callsFor('sync'), 'server_uuid'))->toBe([$this->server->uuid, $this->other->uuid]);
});

test('a failed sync does not undo the swap or skip the other server', function (): void {
    [$primaryId, $otherPrimaryId] = [$this->server->allocation_id, $this->other->allocation_id];
    $this->fake->throwable = new DaemonConnectionException(Http::failedRequest([], 200));

    $this->app->make(SwapsPrimaryAllocations::class)->swap($this->server, $this->other);

    $this->fake->assertSyncedTimes(2);
    expect($this->server->refresh()->allocation_id)->toBe($otherPrimaryId)
        ->and($this->other->refresh()->allocation_id)->toBe($primaryId);
});

test('a server on another node or the server itself is refused', function (bool $itself): void {
    $other = $itself ? $this->server : $this->createServerModel();
    $primaryId = $this->server->allocation_id;

    try {
        $this->app->make(SwapsPrimaryAllocations::class)->swap($this->server, $other);
        $this->fail('The primary allocations were swapped.');
    } catch (ValidationException $validationException) {
        expect(array_keys($validationException->errors()))->toBe(['server_id']);
    }

    expect($this->server->refresh()->allocation_id)->toBe($primaryId)
        ->and($this->fake->callsFor('sync'))->toBe([]);
})->with(['another node' => false, 'the server itself' => true]);

test('neither server may be busy', function (string $busy, string $state): void {
    /** @var Server $server */
    $server = $this->{$busy};
    match ($state) {
        'transfer' => ServerTransfer::factory()->create(['server_id' => $server->id, 'successful' => null]),
        default => $server->update(['status' => $state]),
    };
    [$primaryId, $otherPrimaryId] = [$this->server->allocation_id, $this->other->allocation_id];

    expect(fn () => $this->app->make(SwapsPrimaryAllocations::class)->swap($this->server, $this->other))
        ->toThrow(ServerStateConflictException::class);

    expect($this->server->refresh()->allocation_id)->toBe($primaryId)
        ->and($this->other->refresh()->allocation_id)->toBe($otherPrimaryId)
        ->and($this->fake->callsFor('sync'))->toBe([]);
})->with(['server', 'other'])->with(['transfer', Server::STATUS_INSTALLING, Server::STATUS_RESTORING_BACKUP]);
