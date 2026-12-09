<?php

namespace Pterodactyl\\Http\\Controllers\\Admin;

use Illuminate\\Support\\Facades\\DB;
use Illuminate\\View\\View;
use Pterodactyl\\Http\\Controllers\\Controller;

class ProtectionCenterController extends Controller
{
    public function index(): View
    {
        $events = DB::table('roxy_security_events')->latest()->paginate(25);

        return view('admin.protection.index', [
            'events' => $events,
        ]);
    }
}
