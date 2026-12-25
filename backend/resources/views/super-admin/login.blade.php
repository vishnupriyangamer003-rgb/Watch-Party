<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Watch Party – Super Admin</title>
    <style>
        :root {
            --bg: #070913;
            --card: rgba(255, 255, 255, 0.055);
            --border: rgba(255, 255, 255, 0.12);
            --text: #f8fafc;
            --muted: #94a3b8;
            --accent: #6366f1;
            --accent-2: #8b5cf6;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background: radial-gradient(circle at 15% 15%, rgba(99,102,241,0.22), transparent 45%),
                        radial-gradient(circle at 85% 80%, rgba(168,85,247,0.18), transparent 45%),
                        var(--bg);
            color: var(--text);
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px;
        }
        .card {
            background: var(--card);
            backdrop-filter: blur(20px);
            border: 1px solid var(--border);
            border-radius: 22px;
            padding: 36px;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55);
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 12px;
            border-radius: 999px;
            background: rgba(99, 102, 241, 0.16);
            border: 1px solid rgba(129, 140, 248, 0.35);
            color: #a5b4fc;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 16px;
        }
        h1 { margin: 0 0 6px; font-size: 24px; letter-spacing: -0.4px; }
        p { margin: 0 0 24px; color: var(--muted); font-size: 14px; }
        label { display: block; font-size: 13px; font-weight: 500; margin-bottom: 6px; color: #cbd5e1; }
        input {
            width: 100%;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1px solid var(--border);
            background: rgba(15, 23, 42, 0.72);
            color: var(--text);
            margin-bottom: 16px;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s;
        }
        input:focus { border-color: #818cf8; }
        button {
            width: 100%;
            padding: 12px;
            border: 0;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--accent), var(--accent-2));
            color: #fff;
            font-weight: 600;
            font-size: 15px;
            cursor: pointer;
            box-shadow: 0 8px 24px rgba(99, 102, 241, 0.35);
        }
        button:hover { filter: brightness(1.08); }
        .err {
            background: rgba(248, 113, 113, 0.14);
            border: 1px solid rgba(248, 113, 113, 0.45);
            color: #fecaca;
            padding: 11px 14px;
            border-radius: 12px;
            margin-bottom: 16px;
            font-size: 13px;
        }
    </style>
</head>
<body>
<div class="card">
    <div style="display:flex; align-items:center; gap:12px; margin-bottom:10px;">
        <img src="/images/watch-party-logo.png" alt="Watch Party" width="44" height="44" style="border-radius:12px;">
        <div class="badge" style="margin-bottom:0;">Watch Party · Control Plane</div>
    </div>
    <h1>Super Admin</h1>
    <p>Sign in to manage platform modes, storage, users, and security.</p>
    @if ($errors->any())
        <div class="err">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('super-admin.login.submit') }}">
        @csrf
        <label for="login">Username or Email</label>
        <input id="login" name="login" type="text" value="{{ old('login') }}" placeholder="superadmin" required autofocus>
        <label for="password">Password</label>
        <input id="password" name="password" type="password" placeholder="••••••••" required>
        <button type="submit">Sign In to Console</button>
    </form>
    <p style="margin:18px 0 0; text-align:center; font-size:12px; color:#94a3b8;">
        © 2026 Watch Party · Built by <strong style="color:#e2e8f0;">Vishnupriyan</strong><br>
        <a href="mailto:vishnupriyangamer003@gmail.com" style="color:#34d399; text-decoration:none;">vishnupriyangamer003@gmail.com</a>
    </p>
</div>
</body>
</html>
