<?php

namespace Pterodactyl\Tests\Integration\Http\Middleware;

use Pterodactyl\Models\User;
use Illuminate\Support\Facades\Event;
use Pterodactyl\Events\Auth\DirectLogin;
use Pterodactyl\Tests\Integration\Http\HttpTestCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class AuthenticateFromTrustedHeaderTest extends HttpTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();

        config()->set('pterodactyl.auth.header', [
            'enabled' => true,
            'auto_create' => false,
            'username_header' => 'Remote-User',
            'email_header' => 'Remote-Email',
        ]);
        config()->set('trustedproxy.proxies', ['10.0.0.2']);

        Event::fake([DirectLogin::class]);

        // The panel shell needs an asset manifest; provide an empty one for tests.
        if (!is_file(public_path('assets/manifest.json'))) {
            @mkdir(public_path('assets'), 0755, true);
            file_put_contents(public_path('assets/manifest.json'), '{}');
        }
    }

    private function request(array $headers, string $remote = '10.0.0.2')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $remote])
            ->withHeaders($headers)
            ->get('/');
    }

    public function testTrustedProxyHeaderSignsInTheMatchingAccount(): void
    {
        $user = User::factory()->create(['username' => 'jdoe', 'email' => 'jdoe@example.com']);

        $this->request(['Remote-User' => 'jdoe', 'Remote-Email' => 'jdoe@example.com'])->assertOk();

        $this->assertAuthenticatedAs($user);
        Event::assertDispatched(DirectLogin::class, fn (DirectLogin $event) => $event->user->is($user));
    }

    public function testHeadersFromAnUntrustedAddressAreIgnored(): void
    {
        User::factory()->create(['username' => 'jdoe', 'email' => 'jdoe@example.com']);

        $this->request(['Remote-User' => 'jdoe', 'Remote-Email' => 'jdoe@example.com'], '10.9.9.9');

        $this->assertGuest();
    }

    public function testTheFeatureStaysOffUnlessEnabled(): void
    {
        config()->set('pterodactyl.auth.header.enabled', false);
        User::factory()->create(['username' => 'jdoe', 'email' => 'jdoe@example.com']);

        $this->request(['Remote-User' => 'jdoe', 'Remote-Email' => 'jdoe@example.com']);

        $this->assertGuest();
    }

    public function testUnknownHeaderIdentityWithoutAccountIsRejected(): void
    {
        $this->request(['Remote-User' => 'nobody', 'Remote-Email' => 'nobody@example.com'])->assertForbidden();

        $this->assertGuest();
    }

    public function testAutoCreateRegistersANewAccountFromTheHeaderIdentity(): void
    {
        config()->set('pterodactyl.auth.header.auto_create', true);

        $this->request(['Remote-User' => 'newuser', 'Remote-Email' => 'newuser@example.com'])->assertOk();

        $user = User::query()->where('username', 'newuser')->firstOrFail();
        $this->assertEquals('newuser@example.com', $user->email);
        $this->assertFalse((bool) $user->root_admin);
        $this->assertAuthenticatedAs($user);
    }

    public function testAnEmailAddressInTheUsernameHeaderIsAccepted(): void
    {
        $user = User::factory()->create(['username' => 'jdoe', 'email' => 'jdoe@example.com']);

        $this->request(['Remote-User' => 'jdoe@example.com'])->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    public function testWildcardTrustedProxyDoesNotAcceptIdentityHeaders(): void
    {
        config()->set('trustedproxy.proxies', '*');
        User::factory()->create(['username' => 'jdoe', 'email' => 'jdoe@example.com']);

        $this->request(['Remote-User' => 'jdoe', 'Remote-Email' => 'jdoe@example.com']);

        $this->assertGuest();
    }

    public function testAutoCreateWithoutEmailHeaderIsRejected(): void
    {
        config()->set('pterodactyl.auth.header.auto_create', true);

        $this->request(['Remote-User' => 'newuser'])->assertStatus(400);

        $this->assertGuest();
    }

    public function testMismatchedEmailForKnownUsernameIsRejected(): void
    {
        User::factory()->create(['username' => 'jdoe', 'email' => 'jdoe@example.com']);

        $this->request(['Remote-User' => 'jdoe', 'Remote-Email' => 'other@example.com'])->assertStatus(409);

        $this->assertGuest();
    }
}
