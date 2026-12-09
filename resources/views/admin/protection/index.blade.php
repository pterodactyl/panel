@extends('layouts.admin')

@section('title')
    Protection Center
@endsection

@section('content-header')
    <h1>Protection Center <small>ROXY security overview</small></h1>
@endsection

@section('content')
    <div class="row">
        <div class="col-sm-6 col-lg-4">
            <div class="box box-solid">
                <div class="box-body">
                    <h4><i class="fa fa-lock"></i> Admin Access Control</h4>
                    <p class="text-muted">ACTIVE — secondary administrator permissions are enforced by Laravel middleware.</p>
                    <span class="label label-success">ENFORCED</span>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4">
            <div class="box box-solid">
                <div class="box-body">
                    <h4><i class="fa fa-shield"></i> Roxy Shield Runtime Agent</h4>
                    <p class="text-muted">Wings-side process and network telemetry integration is required before threat detection or automatic suspension can run.</p>
                    <span class="label label-warning">INTEGRATION REQUIRED</span>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-4">
            <div class="box box-solid">
                <div class="box-body">
                    <h4><i class="fa fa-globe"></i> Network DDoS Protection</h4>
                    <p class="text-muted">Application rate limits help with request abuse, but volumetric DDoS mitigation must be provided at the network or hosting layer.</p>
                    <span class="label label-info">PROVIDER LAYER</span>
                </div>
            </div>
        </div>
    </div>

    <div class="box">
        <div class="box-header with-border">
            <h3 class="box-title">Security Event History</h3>
        </div>
        <div class="box-body table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Severity</th>
                        <th>Event</th>
                        <th>Server ID</th>
                        <th>Summary</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($events as $event)
                        <tr>
                            <td>{{ $event->created_at }}</td>
                            <td><span class="label label-{{ $event->severity === 'critical' ? 'danger' : ($event->severity === 'warning' ? 'warning' : 'info') }}">{{ strtoupper($event->severity) }}</span></td>
                            <td>{{ $event->event_type }}</td>
                            <td>{{ $event->server_id ?? '—' }}</td>
                            <td>{{ $event->summary }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted">No security events have been recorded yet. Runtime detections will appear here after the Wings agent is integrated.</td></tr>
                    @endforelse
                </tbody>
            </table>
            {{ $events->links() }}
        </div>
    </div>
@endsection
