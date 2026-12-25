<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Watch Party – Super Admin Dashboard</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #0b0e1a; color: #f1f5f9; margin: 0; padding: 24px; }
        .wrap { max-width: 1100px; margin: 0 auto; }
        .top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 20px; }
        .card { background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.12); border-radius: 14px; padding: 16px; margin-bottom: 16px; }
        .kpi { font-size: 24px; font-weight: 700; color: #818cf8; }
        .muted { color: #94a3b8; font-size: 13px; }
        .btn { padding: 8px 14px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.2); background: rgba(255,255,255,0.08); color: #f1f5f9; cursor: pointer; }
        .btn.active { background: #6366f1; border-color: #6366f1; }
        .row { display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid rgba(255,255,255,0.07); }
        .ok { background: rgba(52,211,153,0.15); border: 1px solid #34d399; color: #a7f3d0; padding: 10px 14px; border-radius: 10px; margin-bottom: 16px; }
        input { padding: 6px 10px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.2); background: #0f172a; color: #f1f5f9; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="top">
        <div>
            <h1 style="margin:0;">Watch Party – Super Admin</h1>
            <div class="muted">Signed in as {{ $user->username }} · APP_ENV={{ $appEnv }} · APP_MODE={{ $appMode }}</div>
        </div>
        <form method="POST" action="{{ route('super-admin.logout') }}">
            @csrf
            <button class="btn" type="submit">Logout</button>
        </form>
    </div>

    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif

    <div class="grid">
        <div class="card"><div class="muted">Database</div><div class="kpi">{{ $dbOk ? 'OK' : 'ERROR' }}</div></div>
        <div class="card"><div class="muted">Users</div><div class="kpi">{{ $usersCount }}</div></div>
        <div class="card"><div class="muted">Active Rooms</div><div class="kpi">{{ $roomsCount }}</div></div>
        <div class="card"><div class="muted">Videos</div><div class="kpi">{{ $videosCount }}</div></div>
        <div class="card"><div class="muted">Scheduled</div><div class="kpi">{{ $scheduledCount }}</div></div>
    </div>

    <div class="card">
        <h2 style="margin-top:0;">Environment Mode</h2>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            @foreach (['local_testing', 'live_production', 'maintenance'] as $m)
                <form method="POST" action="{{ route('super-admin.env-mode') }}">
                    @csrf
                    <input type="hidden" name="mode" value="{{ $m }}">
                    <button class="btn {{ $appMode === $m ? 'active' : '' }}" type="submit">{{ $m }}</button>
                </form>
            @endforeach
        </div>
    </div>

    <div class="card">
        <h2 style="margin-top:0;">Storage Providers</h2>
        @foreach ($storageProviders as $sp)
            <div class="row">
                <div><strong>{{ $sp['provider'] }}</strong> <span class="muted">({{ $sp['status'] }})</span></div>
                <div class="muted">{{ $sp['is_primary'] ? 'Primary' : ($sp['is_enabled'] ? 'Enabled' : 'Disabled') }}</div>
            </div>
        @endforeach
    </div>

    <div class="card">
        <h2 style="margin-top:0;">Feature Flags</h2>
        @foreach ($features as $f)
            <div class="row">
                <div><strong>{{ $f['name'] }}</strong> <span class="muted">({{ $f['key'] }})</span></div>
                <form method="POST" action="{{ route('super-admin.feature', $f['key']) }}">
                    @csrf
                    <input type="hidden" name="is_enabled" value="{{ $f['is_enabled'] ? '0' : '1' }}">
                    <button class="btn {{ $f['is_enabled'] ? 'active' : '' }}" type="submit">
                        {{ $f['is_enabled'] ? 'Enabled' : 'Disabled' }}
                    </button>
                </form>
            </div>
        @endforeach
    </div>

    <div class="card">
        <h2 style="margin-top:0;">System Settings</h2>
        @foreach ($settings as $s)
            <form class="row" method="POST" action="{{ route('super-admin.setting') }}">
                @csrf
                <div><strong>{{ $s['key'] }}</strong> <span class="muted">({{ $s['group'] }})</span></div>
                <div style="display:flex; gap:8px;">
                    <input type="hidden" name="key" value="{{ $s['key'] }}">
                    <input type="text" name="value" value="{{ $s['raw_value'] ?? '' }}">
                    <button class="btn" type="submit">Save</button>
                </div>
            </form>
        @endforeach
    </div>

    <div class="card">
        <h2 style="margin-top:0;">Recent Audit Logs</h2>
        @foreach ($auditLogs as $log)
            <div class="row">
                <div>{{ $log->action }} · <span class="muted">{{ $log->target_type }}#{{ $log->target_id ?? '-' }}</span></div>
                <div class="muted">{{ $log->actor?->username ?? 'system' }} · {{ $log->created_at }}</div>
            </div>
        @endforeach
    </div>
</div>
</body>
</html>
