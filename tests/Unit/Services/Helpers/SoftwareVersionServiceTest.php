<?php

namespace Pterodactyl\Tests\Unit\Services\Helpers;

use GuzzleHttp\Client;
use GuzzleHttp\Middleware;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Pterodactyl\Tests\TestCase;
use GuzzleHttp\Handler\MockHandler;
use Illuminate\Contracts\Cache\Repository;
use Pterodactyl\Services\Helpers\SoftwareVersionService;

class SoftwareVersionServiceTest extends TestCase
{
    private array $history = [];

    private function makeService(array $responses): SoftwareVersionService
    {
        $this->history = [];

        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return new SoftwareVersionService(
            $this->app->make(Repository::class),
            new Client(['handler' => $stack]),
        );
    }

    /**
     * Constructing the service must not perform any network request. Every console command class
     * is instantiated during Artisan bootstrap, so a blocking call here hangs unrelated commands.
     */
    public function testConstructorDoesNotPerformRequest()
    {
        $this->makeService([new Response(200, [], json_encode(['panel' => '1.15.3']))]);

        $this->assertSame(0, count($this->history), 'No request may be issued from the constructor.');
    }

    /**
     * The deferred request must carry explicit connect and total timeouts, otherwise a dropped or
     * filtered CDN connection blocks the process for the kernel TCP timeout.
     */
    public function testRequestIsIssuedWithExplicitTimeouts()
    {
        $service = $this->makeService([new Response(200, [], json_encode(['panel' => '1.15.3']))]);

        $this->assertSame('1.15.3', $service->getPanel());
        $this->assertCount(1, $this->history);

        $options = $this->history[0]['options'];

        $this->assertArrayHasKey('connect_timeout', $options);
        $this->assertArrayHasKey('timeout', $options);
        $this->assertLessThanOrEqual(2, $options['connect_timeout']);
        $this->assertLessThanOrEqual(5, $options['timeout']);
    }

    /**
     * The fetched data must still be memoized so repeated getters do not re-hit the CDN.
     */
    public function testDataIsMemoizedAcrossGetters()
    {
        $service = $this->makeService([
            new Response(200, [], json_encode(['panel' => '1.15.3', 'wings' => '1.11.10'])),
        ]);

        $this->assertSame('1.15.3', $service->getPanel());
        $this->assertSame('1.11.10', $service->getDaemon());
        $this->assertCount(1, $this->history, 'A second getter must reuse the memoized result.');
    }
}
