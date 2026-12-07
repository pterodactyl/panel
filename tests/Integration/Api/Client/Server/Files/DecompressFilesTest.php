<?php

namespace Pterodactyl\Tests\Integration\Api\Client\Server\Files;

use Mockery\MockInterface;
use Pterodactyl\Models\Permission;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Exceptions\Http\Server\ArchiveExtractionConflictException;
use Pterodactyl\Tests\Integration\Api\Client\ClientApiIntegrationTestCase;

class DecompressFilesTest extends ClientApiIntegrationTestCase
{
    public function testEndpointRequiresAuthorization(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_CONTROL_CONSOLE]);

        $this->postJson($this->link($server, '/files/decompress'))->assertUnauthorized();

        $this->actingAs($user)
            ->postJson($this->link($server, '/files/decompress'))
            ->assertForbidden();
    }

    public function testFileIsRequired(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_CREATE]);

        $this->actingAs($user)
            ->postJson($this->link($server, '/files/decompress'), [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.meta', ['source_field' => 'file', 'rule' => 'required']);
    }

    /**
     * Clients that send neither a destination nor an overwrite option get the behavior they
     * always had, which is passed to Wings without either.
     */
    public function testRequestWithoutNewOptionsIsPassedOnUnchanged(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_CREATE]);

        $this->mock(DaemonFileRepository::class, function (MockInterface $mock) {
            $mock->expects('setServer->decompressFile')
                ->with('/', 'world.tar.gz', null, null)
                ->andReturn(new PsrResponse(204));
        });

        $this->actingAs($user)
            ->postJson($this->link($server, '/files/decompress'), ['root' => '/', 'file' => 'world.tar.gz'])
            ->assertNoContent();
    }

    public function testDestinationAndOverwriteArePassedToWings(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_CREATE]);

        $this->mock(DaemonFileRepository::class, function (MockInterface $mock) {
            $mock->expects('setServer->decompressFile')
                ->with('/', 'world.tar.gz', '/world-backup', true)
                ->andReturn(new PsrResponse(204));
            $mock->expects('setServer->decompressFile')
                ->with('/store', 'something.zip', 'something', false)
                ->andReturn(new PsrResponse(204));
            // Only a destination is given, so overwriting is left to the repository, which does not allow it.
            $mock->expects('setServer->decompressFile')
                ->with('/', 'world.tar.gz', 'nested/dir', null)
                ->andReturn(new PsrResponse(204));
            // Only the overwrite option is given, which extracts into the root directory.
            $mock->expects('setServer->decompressFile')
                ->with('/', 'world.tar.gz', null, false)
                ->andReturn(new PsrResponse(204));
        });

        $endpoint = $this->link($server, '/files/decompress');

        $this->actingAs($user)
            ->postJson($endpoint, ['root' => '/', 'file' => 'world.tar.gz', 'destination' => '/world-backup', 'overwrite' => true])
            ->assertNoContent();
        $this->postJson($endpoint, ['root' => '/store', 'file' => 'something.zip', 'destination' => 'something', 'overwrite' => false])
            ->assertNoContent();
        $this->postJson($endpoint, ['root' => '/', 'file' => 'world.tar.gz', 'destination' => 'nested/dir'])
            ->assertNoContent();
        $this->postJson($endpoint, ['root' => '/', 'file' => 'world.tar.gz', 'overwrite' => false])
            ->assertNoContent();
    }

    public function testOptionsAreValidated(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_CREATE]);

        $endpoint = $this->link($server, '/files/decompress');

        $this->actingAs($user)
            ->postJson($endpoint, ['file' => 'a.zip', 'destination' => ['not', 'a', 'string']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.meta', ['source_field' => 'destination', 'rule' => 'string']);

        $this->postJson($endpoint, ['file' => 'a.zip', 'overwrite' => 'maybe'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.meta', ['source_field' => 'overwrite', 'rule' => 'boolean']);
    }

    public function testConflictsAreReturnedWithTheirPaths(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_CREATE]);

        $this->mock(DaemonFileRepository::class, function (MockInterface $mock) {
            $mock->expects('setServer->decompressFile')
                ->with('/', 'world.tar.gz', '/', false)
                ->andThrow(new ArchiveExtractionConflictException(
                    'Extracting this archive would overwrite files that already exist.',
                    ['world/level.dat', 'world/region/r.0.0.mca'],
                    2,
                    false
                ));
        });

        $this->actingAs($user)
            ->postJson($this->link($server, '/files/decompress'), ['root' => '/', 'file' => 'world.tar.gz', 'destination' => '/', 'overwrite' => false])
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', 'ArchiveExtractionConflictException')
            ->assertJsonPath('errors.0.status', '409')
            ->assertJsonPath('errors.0.detail', 'Extracting this archive would overwrite files that already exist.')
            ->assertJsonPath('errors.0.meta.conflicts', ['world/level.dat', 'world/region/r.0.0.mca'])
            ->assertJsonPath('errors.0.meta.total', 2)
            ->assertJsonPath('errors.0.meta.blocking', false);
    }

    public function testBlockingConflictsAreMarked(): void
    {
        [$user, $server] = $this->generateTestAccount([Permission::ACTION_FILE_CREATE]);

        $this->mock(DaemonFileRepository::class, function (MockInterface $mock) {
            $mock->expects('setServer->decompressFile')->andThrow(new ArchiveExtractionConflictException(
                'This archive contains files or directories that cannot replace existing ones of a different type.',
                ['data'],
                1,
                true
            ));
        });

        $this->actingAs($user)
            ->postJson($this->link($server, '/files/decompress'), ['file' => 'a.zip', 'overwrite' => true])
            ->assertStatus(409)
            ->assertJsonPath('errors.0.meta.blocking', true)
            ->assertJsonPath('errors.0.meta.conflicts', ['data']);
    }
}
