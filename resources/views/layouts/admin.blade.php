<!DOCTYPE html>
<html>
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <title>{{ config('app.name', 'Pterodactyl') }} - @yield('title')</title>
        <meta content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no" name="viewport">
        <meta name="_token" content="{{ csrf_token() }}">

        <link rel="apple-touch-icon" sizes="180x180" href="/favicons/apple-touch-icon.png">
        <link rel="icon" type="image/png" href="/favicons/favicon-32x32.png" sizes="32x32">
        <link rel="icon" type="image/png" href="/favicons/favicon-16x16.png" sizes="16x16">
        <link rel="manifest" href="/favicons/manifest.json">
        <link rel="mask-icon" href="/favicons/safari-pinned-tab.svg" color="#bc6e3c">
        <link rel="shortcut icon" href="/favicons/favicon.ico">
        <meta name="msapplication-config" content="/favicons/browserconfig.xml">
        <meta name="theme-color" content="#0e4688">

        @include('layouts.scripts')

        @section('scripts')
            {!! Theme::css('vendor/select2/select2.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/bootstrap/bootstrap.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/adminlte/admin.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/adminlte/colors/skin-blue.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/sweetalert/sweetalert.min.css?t={cache-version}') !!}
            {!! Theme::css('vendor/animate/animate.min.css?t={cache-version}') !!}
            {!! Theme::css('css/pterodactyl.css?t={cache-version}') !!}
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/ionicons/2.0.1/css/ionicons.min.css">

            <!--[if lt IE 9]>
            <script src="https://oss.maxcdn.com/html5shiv/3.7.3/html5shiv.min.js"></script>
            <script src="https://oss.maxcdn.com/respond/1.4.2/respond.min.js"></script>
            <![endif]-->
            <style>
                /* ROXY Liquid Glass — progressive enhancement for the legacy admin UI. */
                body.roxy-liquid-glass { background: radial-gradient(ellipse at 15% 0%, rgba(54, 111, 190, .28), transparent 42%), linear-gradient(145deg, #08111f, #101b2c 58%, #0b1422); color: #eaf2ff; }
                .roxy-liquid-glass .main-header, .roxy-liquid-glass .main-sidebar, .roxy-liquid-glass .navbar,
                .roxy-liquid-glass .content-wrapper, .roxy-liquid-glass .main-footer {
                    background: rgba(13, 25, 43, .72) !important; color: #eaf2ff !important;
                    border-color: rgba(190, 215, 255, .13) !important; backdrop-filter: blur(24px) saturate(165%);
                    -webkit-backdrop-filter: blur(24px) saturate(165%);
                }
                .roxy-liquid-glass .main-header, .roxy-liquid-glass .main-sidebar { box-shadow: 0 12px 38px rgba(0,0,0,.22); }
                .roxy-liquid-glass .content-wrapper { background: transparent !important; }
                .roxy-liquid-glass .content { padding: 22px; }
                .roxy-liquid-glass .box, .roxy-liquid-glass .small-box, .roxy-liquid-glass .info-box,
                .roxy-liquid-glass .callout, .roxy-liquid-glass .modal-content, .roxy-liquid-glass .dropdown-menu {
                    color: #eaf2ff !important; background: linear-gradient(145deg, rgba(255,255,255,.105), rgba(255,255,255,.035)) !important;
                    border: 1px solid rgba(210,230,255,.17) !important; border-radius: 18px !important;
                    box-shadow: 0 18px 45px rgba(0,0,0,.2), inset 0 1px 0 rgba(255,255,255,.12);
                    backdrop-filter: blur(22px) saturate(160%); -webkit-backdrop-filter: blur(22px) saturate(160%);
                }
                .roxy-liquid-glass .box-header, .roxy-liquid-glass .box-footer { border-color: rgba(210,230,255,.12) !important; }
                .roxy-liquid-glass .box-body, .roxy-liquid-glass .content-header, .roxy-liquid-glass .main-footer { color: #dce9fb !important; }
                .roxy-liquid-glass .sidebar-menu>li>a, .roxy-liquid-glass .navbar a, .roxy-liquid-glass .main-header .logo { color: #dce9fb !important; transition: background .2s ease, color .2s ease; }
                .roxy-liquid-glass .sidebar-menu>li>a:hover, .roxy-liquid-glass .sidebar-menu>li.active>a { background: rgba(130,180,255,.14) !important; color: #fff !important; border-left-color: #8fc5ff !important; }
                .roxy-liquid-glass .sidebar-menu .header { color: #8ea8c8 !important; }
                .roxy-liquid-glass .form-control, .roxy-liquid-glass select, .roxy-liquid-glass textarea {
                    background: rgba(4,12,24,.45) !important; border: 1px solid rgba(190,215,255,.2) !important;
                    border-radius: 10px !important; color: #edf5ff !important; box-shadow: inset 0 1px 4px rgba(0,0,0,.15);
                }
                .roxy-liquid-glass .table, .roxy-liquid-glass .table>thead>tr>th, .roxy-liquid-glass .table>tbody>tr>td { color: #e5efff; border-color: rgba(210,230,255,.12) !important; }
                .roxy-liquid-glass .btn { border-radius: 10px; transition: transform .18s ease, box-shadow .18s ease; }
                .roxy-liquid-glass .btn:hover { transform: translateY(-1px); box-shadow: 0 8px 22px rgba(0,0,0,.2); }
                .roxy-liquid-glass .text-muted, .roxy-liquid-glass .help-block { color: #9db2ce !important; }
                @media (max-width: 767px) { .roxy-liquid-glass .content { padding: 12px; } .roxy-liquid-glass .box { border-radius: 14px !important; } }
                @media (prefers-reduced-motion: reduce) { .roxy-liquid-glass * { transition: none !important; animation: none !important; } }
            </style>
        @show
    </head>
    <body class="hold-transition skin-blue fixed sidebar-mini roxy-liquid-glass">
        <div class="wrapper">
            <header class="main-header">
                <a href="{{ route('index') }}" class="logo">
                    <span>{{ config('app.name', 'Pterodactyl') }}</span>
                </a>
                <nav class="navbar navbar-static-top">
                    <a href="#" class="sidebar-toggle" data-toggle="push-menu" role="button">
                        <span class="sr-only">Toggle navigation</span>
                        <span class="icon-bar"></span>
                        <span class="icon-bar"></span>
                        <span class="icon-bar"></span>
                    </a>
                    <div class="navbar-custom-menu">
                        <ul class="nav navbar-nav">
                            <li class="user-menu">
                                <a href="{{ route('account') }}">
                                    <img src="https://www.gravatar.com/avatar/{{ md5(strtolower(Auth::user()->email)) }}?s=160" class="user-image" alt="User Image">
                                    <span class="hidden-xs">{{ Auth::user()->name_first }} {{ Auth::user()->name_last }}</span>
                                </a>
                            </li>
                            <li>
                                <li><a href="{{ route('index') }}" data-toggle="tooltip" data-placement="bottom" title="Exit Admin Control"><i class="fa fa-server"></i></a></li>
                            </li>
                            <li>
                                <li><a href="{{ route('auth.logout') }}" id="logoutButton" data-toggle="tooltip" data-placement="bottom" title="Logout"><i class="fa fa-sign-out"></i></a></li>
                            </li>
                        </ul>
                    </div>
                </nav>
            </header>
            <aside class="main-sidebar">
                <section class="sidebar">
                    <ul class="sidebar-menu">
                        <li class="header">BASIC ADMINISTRATION</li>
                        <li class="{{ Route::currentRouteName() !== 'admin.index' ?: 'active' }}">
                            <a href="{{ route('admin.index') }}">
                                <i class="fa fa-home"></i> <span>Overview</span>
                            </a>
                        </li>
                        @if (Auth::id() === 1)
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.settings') ?: 'active' }}">
                            <a href="{{ route('admin.settings')}}">
                                <i class="fa fa-wrench"></i> <span>Settings</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.api') ?: 'active' }}">
                            <a href="{{ route('admin.api.index')}}">
                                <i class="fa fa-gamepad"></i> <span>Application API</span>
                            </a>
                        </li>
                        @endif
                        <li class="header">MANAGEMENT</li>
                        @if (Auth::id() === 1)
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.databases') ?: 'active' }}">
                            <a href="{{ route('admin.databases') }}">
                                <i class="fa fa-database"></i> <span>Databases</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.locations') ?: 'active' }}">
                            <a href="{{ route('admin.locations') }}">
                                <i class="fa fa-globe"></i> <span>Locations</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.nodes') ?: 'active' }}">
                            <a href="{{ route('admin.nodes') }}">
                                <i class="fa fa-sitemap"></i> <span>Nodes</span>
                            </a>
                        </li>
                        @endif
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.servers') ?: 'active' }}">
                            <a href="{{ route('admin.servers') }}">
                                <i class="fa fa-server"></i> <span>Servers</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.users') ?: 'active' }}">
                            <a href="{{ Auth::id() === 1 ? route('admin.users') : route('admin.users.new') }}">
                                <i class="fa fa-users"></i> <span>{{ Auth::id() === 1 ? 'Users' : 'Create User' }}</span>
                            </a>
                        </li>
                        @if (Auth::id() === 1)
                        <li class="{{ Route::currentRouteName() !== 'admin.protection' ?: 'active' }}">
                            <a href="{{ route('admin.protection') }}"><i class="fa fa-shield"></i> <span>Protection Center</span></a>
                        </li>
                        <li class="header">SERVICE MANAGEMENT</li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.mounts') ?: 'active' }}">
                            <a href="{{ route('admin.mounts') }}">
                                <i class="fa fa-magic"></i> <span>Mounts</span>
                            </a>
                        </li>
                        <li class="{{ ! starts_with(Route::currentRouteName(), 'admin.nests') ?: 'active' }}">
                            <a href="{{ route('admin.nests') }}">
                                <i class="fa fa-th-large"></i> <span>Nests</span>
                            </a>
                        </li>
                        @endif
                    </ul>
                </section>
            </aside>
            <div class="content-wrapper">
                <section class="content-header">
                    @yield('content-header')
                </section>
                <section class="content">
                    <div class="row">
                        <div class="col-xs-12">
                            @if (count($errors) > 0)
                                <div class="alert alert-danger">
                                    There was an error validating the data provided.<br><br>
                                    <ul>
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            @foreach (Alert::getMessages() as $type => $messages)
                                @foreach ($messages as $message)
                                    <div class="alert alert-{{ $type }} alert-dismissable" role="alert">
                                        {{ $message }}
                                    </div>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                    @yield('content')
                </section>
            </div>
            <footer class="main-footer">
                <div class="pull-right small text-gray" style="margin-right:10px;margin-top:-7px;">
                    <strong><i class="fa fa-fw {{ $appIsGit ? 'fa-git-square' : 'fa-code-fork' }}"></i></strong> {{ $appVersion }}<br />
                    <strong><i class="fa fa-fw fa-clock-o"></i></strong> {{ round(microtime(true) - LARAVEL_START, 3) }}s
                </div>
                Copyright &copy; 2015 - {{ date('Y') }} <a href="https://pterodactyl.io/">Pterodactyl Software</a>.
            </footer>
        </div>
        @section('footer-scripts')
            <script src="/js/keyboard.polyfill.js" type="application/javascript"></script>
            <script>keyboardeventKeyPolyfill.polyfill();</script>

            {!! Theme::js('vendor/jquery/jquery.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/sweetalert/sweetalert.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/bootstrap/bootstrap.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/slimscroll/jquery.slimscroll.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/adminlte/app.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/bootstrap-notify/bootstrap-notify.min.js?t={cache-version}') !!}
            {!! Theme::js('vendor/select2/select2.full.min.js?t={cache-version}') !!}
            {!! Theme::js('js/admin/functions.js?t={cache-version}') !!}
            <script src="/js/autocomplete.js" type="application/javascript"></script>

            @if(Auth::user()->root_admin)
                <script>
                    $('#logoutButton').on('click', function (event) {
                        event.preventDefault();

                        var that = this;
                        swal({
                            title: 'Do you want to log out?',
                            type: 'warning',
                            showCancelButton: true,
                            confirmButtonColor: '#d9534f',
                            cancelButtonColor: '#d33',
                            confirmButtonText: 'Log out'
                        }, function () {
                             $.ajax({
                                type: 'POST',
                                url: '{{ route('auth.logout') }}',
                                data: {
                                    _token: '{{ csrf_token() }}'
                                },complete: function () {
                                    window.location.href = '{{route('auth.login')}}';
                                }
                        });
                    });
                });
                </script>
            @endif

            <script>
                $(function () {
                    $('[data-toggle="tooltip"]').tooltip();
                })
            </script>
        @show
    </body>
</html>
