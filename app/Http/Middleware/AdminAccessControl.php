<?php

namespace Pterodactyl\\Http\\Middleware;

use Closure;
use Illuminate\\Http\\Request;
use Pterodactyl\\Models\\Server;
use Symfony\\Component\\HttpKernel\\Exception\\AccessDeniedHttpException;

/**
 * Restricts secondary administrators to creating accounts/servers and managing
 * only servers they own. This is enforced server-side; hiding navigation is
 * not considered an authorization boundary.
 */
class AdminAccessControl
{
    public function handle(Request $request, Closure $next): mixed
    {
        $user = $request->user();

        if (!$user || !$user->root_admin) {
            throw new AccessDeniedHttpException();
        }

        // Account ID 1 is the immutable panel owner/super administrator.
        if ((int) $user->id === 1) {
            return $next($request);
        }

        $path = trim($request->path(), '/');
        $method = strtoupper($request->method());

        // Secondary administrators may use the overview and create resources.
        if ($path === 'admin' || $path === 'admin/' ||
            ($path === 'admin/users/new' && in_array($method, ['GET', 'POST'], true)) ||
            ($path === 'admin/servers/new' && in_array($method, ['GET', 'POST'], true))) {
            return $next($request);
        }

        // They may view the server list, which is filtered to their own servers.
        if ($path === 'admin/servers' && $method === 'GET') {
            return $next($request);
        }

        // All routes for an existing server are allowed only when it belongs
        // to the requesting administrator. Ownership changes are blocked in
        // the controller as an additional safeguard.
        $server = $request->route('server');
        if ($server instanceof Server && (int) $server->owner_id === (int) $user->id) {
            return $next($request);
        }

        throw new AccessDeniedHttpException('This administrator account is restricted to its own servers and resource creation.');
    }
}
