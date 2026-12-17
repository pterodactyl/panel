<?php

declare(strict_types=1);

namespace Pterodactyl\Tests\Pest\Integration\Api\Client\Server\Database\UpdateDatabaseRemoteTest;

use Pterodactyl\Contracts\Databases\DeletesDatabases;
use Pterodactyl\Contracts\Databases\RotatesDatabasePasswords;
use Pterodactyl\Enum\Permissions;
use Pterodactyl\Facades\Hashids;
use Pterodactyl\Models\Database;
use Pterodactyl\Models\DatabaseHost;
use Pterodactyl\Services\Databases\DatabaseHostGateway;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;
use Pterodactyl\Tests\Support\Fakes\FakeDatabaseHostGateway;
use RuntimeException;

uses(ClientApiIntegrationTestCase::class);

beforeEach(function () {
    [$this->user, $this->server] = $this->generateTestAccount([Permissions::DatabaseUpdateRemote->value]);
    $this->database = Database::factory()->create([
        'server_id' => $this->server->id,
        'database_host_id' => DatabaseHost::factory()->create()->id,
        'remote' => '%',
    ]);
    $this->app->instance(DatabaseHostGateway::class, $this->gateway = new FakeDatabaseHostGateway());
    $this->url = $this->link($this->server, '/databases/'.Hashids::encode($this->database->id));
    $this->actingAs($this->user);
});

test('updates only the allowed host without exposing the password', function () {
    $password = $this->database->password;
    $this->patchJson($this->url.'?include=password', ['remote' => '10.0.0.%'])
        ->assertOk()->assertJsonPath('attributes.connections_from', '10.0.0.%')
        ->assertJsonMissingPath('attributes.relationships.password.attributes.password');

    expect($this->database->refresh()->remote)->toBe('10.0.0.%')
        ->and($this->database->password)->toBe($password)
        ->and($this->gateway->calls)->toBe([
            ['method' => 'renameUser', 'args' => [$this->database->username, '%', '10.0.0.%']],
            ['method' => 'flush', 'args' => []],
        ]);
    $this->assertActivityFor('server:database.update-remote', $this->user, $this->server, $this->database);
});

test('unchanged patterns do not rename the account', function () {
    $this->patchJson($this->url, ['remote' => '%'])->assertOk();
    expect($this->gateway->calls)->toBeEmpty();
});

test('rejects invalid patterns', function (string $remote) {
    $this->patchJson($this->url, ['remote' => $remote])->assertUnprocessable();
    expect($this->gateway->calls)->toBeEmpty();
})->with(['', 'a b', 'a,b', str_repeat('a', 192)]);

test('password rotation permission does not allow changing the remote', function () {
    [$user, $server] = $this->generateTestAccount([Permissions::DatabaseUpdate->value]);
    $this->database->update(['server_id' => $server->id]);
    $this->actingAs($user)->patchJson($this->link($server, '/databases/'.$this->database->id), ['remote' => 'localhost'])->assertForbidden();
    expect($this->gateway->calls)->toBeEmpty();
});

test('cannot edit a database on another server', function () {
    $this->database->update(['server_id' => $this->createServerModel()->id]);
    $this->patchJson($this->url, ['remote' => 'localhost'])->assertNotFound();
    expect($this->gateway->calls)->toBeEmpty();
});

test('a failed rename rolls back the panel change', function () {
    $this->gateway->throwOn['renameUser'] = new RuntimeException('Rename failed');
    $this->withoutExceptionHandling();
    expect(fn () => $this->patchJson($this->url, ['remote' => 'localhost']))->toThrow(RuntimeException::class, 'Rename failed');
    expect($this->database->refresh()->remote)->toBe('%');
});

test('a failed privilege refresh restores the original account', function () {
    $this->gateway->throwOn['flush'] = new RuntimeException('Refresh failed');
    $this->withoutExceptionHandling();
    expect(fn () => $this->patchJson($this->url, ['remote' => 'localhost']))->toThrow(RuntimeException::class, 'Refresh failed');
    expect($this->database->refresh()->remote)->toBe('%')
        ->and($this->gateway->calls[2])->toBe(['method' => 'renameUser', 'args' => [$this->database->username, 'localhost', '%']]);
});

test('rotation and deletion use the latest host even with a stale model', function () {
    $this->patchJson($this->url, ['remote' => 'app.example.com'])->assertOk();
    $this->app->make(RotatesDatabasePasswords::class)->rotate($this->database);
    $this->app->make(DeletesDatabases::class)->delete($this->database);

    expect(array_column($this->gateway->droppedUsers, 'remote'))->toBe(['app.example.com', 'app.example.com'])
        ->and($this->gateway->createdUsers[0]['remote'])->toBe('app.example.com');
});
