<?php

namespace Pterodactyl\Tests\Unit\Repositories\Wings;

use GuzzleHttp\Client;
use GuzzleHttp\Middleware;
use Pterodactyl\Models\Node;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Pterodactyl\Models\Server;
use Pterodactyl\Tests\TestCase;
use GuzzleHttp\Handler\MockHandler;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Exceptions\Http\Server\ArchiveExtractionConflictException;

class DaemonFileRepositoryTest extends TestCase
{
    private array $history = [];

    public function testDecompressWithoutOptionsUsesTheDecompressEndpoint(): void
    {
        $repository = $this->repository(new Response(204));

        $repository->decompressFile(null, 'world.tar.gz');

        $this->assertCount(1, $this->history);
        $this->assertSame('/api/servers/test-uuid/files/decompress', $this->history[0]['request']->getUri()->getPath());
        // Exactly what has always been sent, so that every version of Wings understands it.
        $this->assertSame(['root' => '/', 'file' => 'world.tar.gz'], $this->sentJson());
    }

    public function testDecompressWithADestinationUsesTheExtractEndpointAndDoesNotOverwrite(): void
    {
        $repository = $this->repository(new Response(204));

        $repository->decompressFile('/store', 'something.zip', 'something');

        $this->assertSame('/api/servers/test-uuid/files/extract', $this->history[0]['request']->getUri()->getPath());
        $this->assertSame(
            ['root' => '/store', 'file' => 'something.zip', 'destination' => 'something', 'overwrite' => false],
            $this->sentJson()
        );
    }

    public function testDecompressWithOnlyTheOverwriteOptionStillUsesTheExtractEndpoint(): void
    {
        $repository = $this->repository(new Response(204), new Response(204));

        $repository->decompressFile('/', 'world.tar.gz', null, false);
        $this->assertSame('/api/servers/test-uuid/files/extract', $this->history[0]['request']->getUri()->getPath());
        $this->assertSame(['root' => '/', 'file' => 'world.tar.gz', 'destination' => '', 'overwrite' => false], $this->sentJson(0));

        $repository->decompressFile('/', 'world.tar.gz', '/', true);
        $this->assertSame(['root' => '/', 'file' => 'world.tar.gz', 'destination' => '/', 'overwrite' => true], $this->sentJson(1));
    }

    public function testConflictResponseBecomesAConflictException(): void
    {
        $repository = $this->repository(new Response(409, [], json_encode([
            'error' => 'Extracting this archive would overwrite files that already exist.',
            'code' => 'E_EXTRACT_CONFLICT',
            'conflicts' => ['world/level.dat', 'world/region/r.0.0.mca'],
            'total' => 250,
        ])));

        try {
            $repository->decompressFile('/', 'world.tar.gz', '/', false);
            $this->fail('Expected a conflict exception.');
        } catch (ArchiveExtractionConflictException $exception) {
            $this->assertSame(['world/level.dat', 'world/region/r.0.0.mca'], $exception->getConflicts());
            $this->assertSame(250, $exception->getTotal());
            $this->assertFalse($exception->isBlocking());
            $this->assertSame(409, $exception->getStatusCode());
        }
    }

    public function testBlockedResponseIsMarkedAsBlocking(): void
    {
        $repository = $this->repository(new Response(409, [], json_encode([
            'error' => 'This archive contains files or directories that cannot replace existing ones of a different type.',
            'code' => 'E_EXTRACT_BLOCKED',
            'conflicts' => ['data'],
            'total' => 1,
        ])));

        try {
            $repository->decompressFile('/', 'a.zip', '/', true);
            $this->fail('Expected a conflict exception.');
        } catch (ArchiveExtractionConflictException $exception) {
            $this->assertTrue($exception->isBlocking());
            $this->assertSame(['data'], $exception->getConflicts());
        }
    }

    public function testOtherConflictsAreStillDaemonErrors(): void
    {
        // Wings answers with a 409 for other reasons as well, such as a server that is busy.
        $repository = $this->repository(new Response(409, [], json_encode(['error' => 'The server is busy.'])));

        $this->expectException(DaemonConnectionException::class);

        $repository->decompressFile('/', 'a.zip', '/', false);
    }

    public function testWingsWithoutTheExtractEndpointIsReported(): void
    {
        // The router of a Wings without the endpoint answers with a plain text 404.
        $repository = $this->repository(new Response(404, [], '404 page not found'));

        $this->expectException(DisplayException::class);
        $this->expectExceptionMessageMatches('/Update Wings/');

        $repository->decompressFile('/', 'a.zip', 'dest', false);
    }

    public function testMissingServerIsStillADaemonError(): void
    {
        $repository = $this->repository(new Response(404, [], json_encode(['error' => 'The requested resource does not exist on this instance.'])));

        $this->expectException(DaemonConnectionException::class);

        $repository->decompressFile('/', 'a.zip', 'dest', false);
    }

    public function testDecompressEndpointErrorsAreNotInterpretedAsConflicts(): void
    {
        $repository = $this->repository(new Response(409, [], json_encode([
            'error' => 'x',
            'code' => 'E_EXTRACT_CONFLICT',
            'conflicts' => ['a'],
            'total' => 1,
        ])));

        // Without the new options the response is handled as it always was.
        $this->expectException(DaemonConnectionException::class);

        $repository->decompressFile('/', 'a.zip');
    }

    private function sentJson(int $index = 0): array
    {
        return json_decode((string) $this->history[$index]['request']->getBody(), true);
    }

    private function repository(Response ...$responses): DaemonFileRepository
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $client = new Client(['handler' => $stack, 'base_uri' => 'https://wings.test:8080']);

        $server = new Server(['uuid' => 'test-uuid']);
        $server->setRelation('node', new Node());

        /** @var DaemonFileRepository $repository */
        $repository = $this->partialMock(DaemonFileRepository::class, function ($mock) use ($client) {
            $mock->shouldReceive('getHttpClient')->andReturn($client);
        });

        return $repository->setServer($server);
    }
}
