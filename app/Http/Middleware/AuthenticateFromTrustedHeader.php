<?php

namespace Pterodactyl\Http\Middleware;

use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Pterodactyl\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Pterodactyl\Events\Auth\DirectLogin;
use Symfony\Component\HttpFoundation\IpUtils;
use Pterodactyl\Services\Users\UserCreationService;

/**
 * Signs a browser session in from an identity header set by a trusted reverse proxy
 * (Authelia, Authentik, oauth2-proxy, ...).
 *
 * The header is only trusted when the direct peer (REMOTE_ADDR) is listed in
 * TRUSTED_PROXIES as an explicit address or CIDR range. The proxy must strip or
 * overwrite the header before forwarding, otherwise clients could send it themselves.
 *
 * The proxy is treated as having completed authentication, so a matching account is
 * signed in without the panel's TOTP checkpoint. Enable this only when the proxy
 * enforces its own second factor.
 */
class AuthenticateFromTrustedHeader
{
    /**
     * AuthenticateFromTrustedHeader constructor.
     */
    public function __construct(private UserCreationService $creationService)
    {
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, \Closure $next): mixed
    {
        $settings = config('pterodactyl.auth.header');

        if (!is_array($settings) || !($settings['enabled'] ?? false)) {
            return $next($request);
        }

        // Never replace an existing session or run on an already signed-in request.
        if (Auth::guard()->check()) {
            return $next($request);
        }

        // Let the user actually sign out instead of being signed straight back in.
        if ($request->routeIs('auth.logout')) {
            return $next($request);
        }

        // Ignore the headers entirely unless the request reached us from a trusted proxy.
        $remote = $request->server->get('REMOTE_ADDR');
        if (!is_string($remote) || !$this->isTrustedProxy($remote)) {
            return $next($request);
        }

        $usernameHeader = is_string($settings['username_header'] ?? null) ? $settings['username_header'] : 'Remote-User';
        $emailHeader = is_string($settings['email_header'] ?? null) ? $settings['email_header'] : 'Remote-Email';

        $username = $this->header($request, $usernameHeader);
        $email = $this->header($request, $emailHeader);

        if (is_null($username) && is_null($email)) {
            return $next($request);
        }

        // Some proxies put the email address in the username header.
        if (is_null($email) && filter_var($username, FILTER_VALIDATE_EMAIL)) {
            $email = $username;
            $username = Str::before($username, '@');
        }

        if (is_null($username)) {
            $username = Str::before((string) $email, '@');
        }

        $username = Str::lower($username);

        $user = $this->resolveUser($username, $email, (bool) ($settings['auto_create'] ?? false));

        $request->session()->remove('auth_confirmation_token');
        $request->session()->regenerate();
        Auth::guard()->login($user, true);
        Event::dispatch(new DirectLogin($user, true));

        return $next($request);
    }

    /**
     * Find the account named by the header, creating it when auto-create is enabled.
     */
    private function resolveUser(string $username, ?string $email, bool $autoCreate): User
    {
        $byUsername = User::query()->where('username', $username)->first();
        $byEmail = is_null($email) ? null : User::query()->where('email', $email)->first();

        // The two lookups must agree on the same account, otherwise the header is ambiguous.
        if (!is_null($byUsername) && !is_null($byEmail) && !$byUsername->is($byEmail)) {
            abort(409, 'The authentication header matches more than one account.');
        }

        $user = $byUsername ?? $byEmail;

        if (is_null($user)) {
            if (!$autoCreate) {
                abort(403, 'No account exists for the identity supplied by the proxy.');
            }

            if (is_null($email)) {
                abort(400, 'The email header is required to create an account from the proxy identity.');
            }

            $user = $this->creationService->handle([
                'username' => $username,
                'email' => $email,
                'name_first' => $username,
                'name_last' => 'Proxy',
                'root_admin' => false,
            ]);
        }

        // An account matched by username must belong to the same email the proxy sent.
        if (!is_null($email) && !is_null($byUsername) && !hash_equals($user->email, $email)) {
            abort(409, 'The authentication header does not match the account email address.');
        }

        return $user;
    }

    /**
     * Read a header, returning null when it is missing or empty.
     */
    private function header(Request $request, string $name): ?string
    {
        $value = $request->headers->get($name);

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Determine whether the given address is a trusted reverse proxy.
     */
    private function isTrustedProxy(string $address): bool
    {
        $proxies = config('trustedproxy.proxies', []);

        if (is_string($proxies)) {
            $proxies = $proxies === '' ? [] : [$proxies];
        }

        $proxies = array_values(array_filter((array) $proxies, function ($proxy) {
            return is_string($proxy) && $proxy !== '';
        }));

        // "*" / "**" trust whatever connects directly to the server. That is fine for
        // reading X-Forwarded-* headers, but identity headers must only be accepted
        // from explicitly listed proxies or any client could choose its own account.
        if (in_array('*', $proxies, true) || in_array('**', $proxies, true)) {
            return false;
        }

        foreach ($proxies as $proxy) {
            if (IpUtils::checkIp($address, $proxy)) {
                return true;
            }
        }

        return false;
    }
}
