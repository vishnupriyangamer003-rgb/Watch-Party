<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Watch Party – Super Admin Console</title>
    <style>
        :root {
            --bg: #070913;
            --sidebar: rgba(15, 23, 42, 0.72);
            --card: rgba(255, 255, 255, 0.05);
            --card-hover: rgba(255, 255, 255, 0.08);
            --border: rgba(255, 255, 255, 0.11);
            --text: #f8fafc;
            --muted: #94a3b8;
            --accent: #818cf8;
            --primary: #6366f1;
            --success: #34d399;
            --warning: #fbbf24;
            --danger: #f87171;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background: radial-gradient(circle at 12% 10%, rgba(99,102,241,0.18), transparent 40%),
                        radial-gradient(circle at 90% 85%, rgba(34,211,238,0.12), transparent 40%),
                        var(--bg);
            color: var(--text);
            margin: 0;
            min-height: 100vh;
            display: flex;
        }
        .sidebar {
            width: 240px;
            background: var(--sidebar);
            backdrop-filter: blur(18px);
            border-right: 1px solid var(--border);
            padding: 24px 16px;
            position: sticky;
            top: 0;
            height: 100vh;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .brand { font-weight: 800; font-size: 18px; letter-spacing: -0.4px; padding: 0 10px 16px; border-bottom: 1px solid var(--border); margin-bottom: 10px; }
        .brand span { color: var(--accent); }
        .nav-link {
            display: block;
            padding: 9px 12px;
            border-radius: 10px;
            color: var(--muted);
            text-decoration: none;
            font-size: 13.5px;
            font-weight: 500;
            transition: all 0.15s;
        }
        .nav-link:hover { background: var(--card-hover); color: var(--text); }
        .main { flex: 1; padding: 26px 30px; max-width: 1240px; margin: 0 auto; width: 100%; }
        .topbar { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 24px; }
        .pills { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
        .pill {
            font-size: 12px;
            font-weight: 600;
            padding: 5px 11px;
            border-radius: 999px;
            background: var(--card);
            border: 1px solid var(--border);
            color: var(--muted);
        }
        .pill.ok { color: var(--success); border-color: rgba(52,211,153,0.4); background: rgba(52,211,153,0.12); }
        .pill.warn { color: var(--warning); border-color: rgba(251,191,36,0.4); background: rgba(251,191,36,0.12); }
        .pill.danger { color: var(--danger); border-color: rgba(248,113,113,0.4); background: rgba(248,113,113,0.12); }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(175px, 1fr)); gap: 14px; margin-bottom: 22px; }
        .panel-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 18px; margin-bottom: 18px; }
        .panel-grid .card { margin-bottom: 0; }
        .kpi-card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 18px;
        }
        .kpi-label { color: var(--muted); font-size: 12.5px; margin-bottom: 6px; }
        .kpi-value { font-size: 26px; font-weight: 700; color: var(--text); }
        .card {
            background: var(--card);
            backdrop-filter: blur(14px);
            border: 1px solid var(--border);
            border-radius: 18px;
            padding: 20px 22px;
            margin-bottom: 18px;
        }
        .card h2 { margin: 0 0 14px; font-size: 16px; font-weight: 600; color: #e2e8f0; }
        .row { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 10px 0; border-bottom: 1px solid rgba(255,255,255,0.06); flex-wrap: wrap; }
        .row:last-child { border-bottom: 0; }
        .btn {
            padding: 8px 14px;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: rgba(255,255,255,0.07);
            color: var(--text);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s;
        }
        .btn:hover { background: rgba(255,255,255,0.14); }
        .btn.active { background: linear-gradient(135deg, #6366f1, #8b5cf6); border-color: transparent; box-shadow: 0 4px 16px rgba(99,102,241,0.35); }
        .btn.danger { color: #fecaca; border-color: rgba(248,113,113,0.4); background: rgba(248,113,113,0.12); }
        .flash { background: rgba(52,211,153,0.14); border: 1px solid rgba(52,211,153,0.45); color: #a7f3d0; padding: 12px 16px; border-radius: 12px; margin-bottom: 18px; font-size: 13.5px; }
        input[type="text"] {
            padding: 8px 12px;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: rgba(15,23,42,0.75);
            color: var(--text);
            font-size: 13px;
            min-width: 190px;
        }
        @media (max-width: 820px) {
            body { flex-direction: column; }
            .sidebar { width: 100%; height: auto; position: static; flex-direction: row; flex-wrap: wrap; }
            .brand { width: 100%; }
        }
    </style>
</head>
<body>
<aside class="sidebar">
    <div class="brand">Watch<span>Party</span> Admin</div>
    <a class="nav-link" href="#overview">Overview</a>
    <a class="nav-link" href="#env-mode">Environment Mode</a>
    <a class="nav-link" href="#storage">Storage Providers</a>
    <a class="nav-link" href="#queues">Queue Management</a>
    <a class="nav-link" href="#features">Feature Flags</a>
    <a class="nav-link" href="#settings">System Settings</a>
    <a class="nav-link" href="#users">Users</a>
    <a class="nav-link" href="#rooms">Active Rooms</a>
    <a class="nav-link" href="#audit">Audit Logs</a>
</aside>

<main class="main">
    <div class="topbar" id="overview">
        <div>
            <h1 style="margin:0 0 6px; font-size:22px;">Super Admin Console</h1>
            <div class="pills">
                <span class="pill">User: {{ $user->username }}</span>
                <span class="pill">APP_ENV: {{ $appEnv }}</span>
                <span class="pill {{ $appMode === 'live_production' ? 'ok' : ($appMode === 'maintenance' ? 'danger' : 'warn') }}">
                    MODE: {{ $appMode }}
                </span>
                <span class="pill {{ $dbOk ? 'ok' : 'danger' }}">DB: {{ $dbOk ? 'Connected' : 'Error' }}</span>
            </div>
        </div>
        <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
            <form method="POST" action="{{ route('super-admin.cache-clear') }}">
                @csrf
                <button class="btn" type="submit">Clear Cache</button>
            </form>
            <form method="POST" action="{{ route('super-admin.logout') }}">
                @csrf
                <button class="btn danger" type="submit">Sign Out</button>
            </form>
        </div>
    </div>

    @if (session('status'))
        <div class="flash">{{ session('status') }}</div>
    @endif

    <div class="grid">
        <div class="kpi-card"><div class="kpi-label">Registered Users</div><div class="kpi-value">{{ $usersCount }}</div></div>
        <div class="kpi-card"><div class="kpi-label">Active Rooms</div><div class="kpi-value">{{ $roomsCount }}</div></div>
        <div class="kpi-card"><div class="kpi-label">Uploaded Videos</div><div class="kpi-value">{{ $videosCount }}</div></div>
        <div class="kpi-card"><div class="kpi-label">Scheduled Streams</div><div class="kpi-value">{{ $scheduledCount }}</div></div>
        <div class="kpi-card"><div class="kpi-label">Pending / Failed Jobs</div><div class="kpi-value">{{ $pendingJobs }} / {{ $failedJobs }}</div></div>
    </div>

    <div class="panel-grid">
        <section class="card" id="env-mode">
            <h2>Environment Operational Mode</h2>
            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                @foreach (['local_testing', 'live_production', 'maintenance'] as $m)
                    <form method="POST" action="{{ route('super-admin.env-mode') }}">
                        @csrf
                        <input type="hidden" name="mode" value="{{ $m }}">
                        <button class="btn {{ $appMode === $m ? 'active' : '' }}" type="submit">{{ str_replace('_', ' ', strtoupper($m)) }}</button>
                    </form>
                @endforeach
            </div>
        </section>

        <section class="card" id="queues">
            <h2>Queue Management</h2>
            <div class="row">
                <div>Pending Jobs: <strong>{{ $pendingJobs }}</strong> · Failed Jobs: <strong>{{ $failedJobs }}</strong></div>
                <form method="POST" action="{{ route('super-admin.queues-retry') }}">
                    @csrf
                    <button class="btn active" type="submit">Retry All Failed Jobs</button>
                </form>
            </div>
        </section>
    </div>

    <div class="panel-grid">
        <section class="card" id="storage">
            <h2>Storage Providers</h2>
            @foreach ($storageProviders as $sp)
                <div class="row">
                    <div>
                        <strong>{{ strtoupper($sp['provider']) }}</strong>
                        <span class="pill {{ $sp['is_configured'] ? 'ok' : 'warn' }}" style="margin-left:8px;">{{ $sp['status'] }}</span>
                    </div>
                    <span class="pill">{{ $sp['is_primary'] ? 'Primary' : ($sp['is_enabled'] ? 'Enabled' : 'Disabled') }}</span>
                </div>
            @endforeach
        </section>

        <section class="card" id="rooms">
            <h2>Active Rooms</h2>
            @forelse ($activeRooms as $r)
                <div class="row">
                    <div><strong>{{ $r->name }}</strong> <span class="pill" style="margin-left:6px;">{{ $r->invite_code }}</span></div>
                    <form method="POST" action="{{ route('super-admin.room-close', $r->id) }}">
                        @csrf
                        <button class="btn danger" type="submit">Close Room</button>
                    </form>
                </div>
            @empty
                <div style="color:var(--muted); font-size:13px;">No active rooms right now.</div>
            @endforelse
        </section>
    </div>

    <div class="panel-grid">
        <section class="card" id="features">
            <h2>Feature Flags (Backend-Enforced)</h2>
            @foreach ($features as $f)
                <div class="row">
                    <div><strong>{{ $f['name'] }}</strong> <span style="color:var(--muted); font-size:12px;">({{ $f['key'] }})</span></div>
                    <form method="POST" action="{{ route('super-admin.feature', $f['key']) }}">
                        @csrf
                        <input type="hidden" name="is_enabled" value="{{ $f['is_enabled'] ? '0' : '1' }}">
                        <button class="btn {{ $f['is_enabled'] ? 'active' : '' }}" type="submit">
                            {{ $f['is_enabled'] ? 'Enabled' : 'Disabled' }}
                        </button>
                    </form>
                </div>
            @endforeach
        </section>

        <section class="card" id="users">
            <h2>Users (Latest 15)</h2>
            @foreach ($recentUsers as $u)
                <div class="row">
                    <div>
                        <strong>{{ $u->username }}</strong>
                        <span style="color:var(--muted); font-size:12.5px;"> · {{ $u->email }}</span>
                        <span class="pill" style="margin-left:6px;">{{ $u->role }}</span>
                    </div>
                    @if ($u->id !== $user->id)
                        <form method="POST" action="{{ route('super-admin.user-toggle', $u->id) }}">
                            @csrf
                            <button class="btn {{ $u->is_active ? 'active' : 'danger' }}" type="submit">
                                {{ $u->is_active ? 'Active' : 'Disabled' }}
                            </button>
                        </form>
                    @endif
                </div>
            @endforeach
        </section>
    </div>

    <section class="card" id="settings">
        <h2>System Settings</h2>
        @foreach ($settings as $s)
            <form class="row" method="POST" action="{{ route('super-admin.setting') }}">
                @csrf
                <div><strong>{{ $s['key'] }}</strong> <span style="color:var(--muted); font-size:12px;">({{ $s['group'] }})</span></div>
                <div style="display:flex; gap:8px; align-items:center;">
                    <input type="hidden" name="key" value="{{ $s['key'] }}">
                    <input type="text" name="value" value="{{ $s['raw_value'] ?? '' }}">
                    <button class="btn" type="submit">Save</button>
                </div>
            </form>
        @endforeach
    </section>

    <section class="card" id="audit">
        <h2>Recent Audit Logs</h2>
        @foreach ($auditLogs as $log)
            <div class="row">
                <div><strong>{{ $log->action }}</strong> <span style="color:var(--muted); font-size:12.5px;">· {{ $log->target_type }}#{{ $log->target_id ?? '-' }}</span></div>
                <div style="color:var(--muted); font-size:12.5px;">{{ $log->actor?->username ?? 'system' }} · {{ $log->created_at }}</div>
            </div>
        @endforeach
    </section>

    <footer style="margin-top:20px; text-align:center; color:var(--muted); font-size:12.5px;">
        © 2026 Watch Party · Built by <strong style="color:var(--text);">Vishnupriyan</strong> ·
        <a href="mailto:vishnupriyangamer003@gmail.com" style="color:var(--accent); text-decoration:none;">vishnupriyangamer003@gmail.com</a>
    </footer>
</main>
</body>
</html>
