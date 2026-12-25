<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Watch Party – Super Admin Login</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #0b0e1a; color: #f1f5f9; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; }
        .card { background: rgba(255,255,255,0.07); border: 1px solid rgba(255,255,255,0.14); border-radius: 16px; padding: 32px; width: 100%; max-width: 380px; box-shadow: 0 16px 40px rgba(0,0,0,0.4); }
        h1 { margin: 0 0 6px; font-size: 22px; }
        p { margin: 0 0 20px; color: #94a3b8; font-size: 14px; }
        label { display: block; font-size: 13px; margin-bottom: 6px; color: #cbd5e1; }
        input { width: 100%; box-sizing: border-box; padding: 10px 12px; border-radius: 10px; border: 1px solid rgba(255,255,255,0.2); background: rgba(15,23,42,0.7); color: #f1f5f9; margin-bottom: 14px; font-size: 14px; }
        button { width: 100%; padding: 11px; border: 0; border-radius: 10px; background: #6366f1; color: #fff; font-weight: 600; font-size: 15px; cursor: pointer; }
        button:hover { background: #4f46e5; }
        .err { background: rgba(248,113,113,0.15); border: 1px solid #f87171; color: #fecaca; padding: 10px 12px; border-radius: 10px; margin-bottom: 14px; font-size: 13px; }
    </style>
</head>
<body>
<div class="card">
    <h1>Super Admin Login</h1>
    <p>Backend control panel for Watch Party</p>
    @if ($errors->any())
        <div class="err">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('super-admin.login.submit') }}">
        @csrf
        <label for="login">Username or Email</label>
        <input id="login" name="login" type="text" value="{{ old('login') }}" placeholder="superadmin" required autofocus>
        <label for="password">Password</label>
        <input id="password" name="password" type="password" required>
        <button type="submit">Sign In</button>
    </form>
</div>
</body>
</html>
