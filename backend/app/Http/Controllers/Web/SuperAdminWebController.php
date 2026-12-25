<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ScheduledStream;
use App\Models\User;
use App\Models\Video;
use App\Models\WatchRoom;
use App\Services\AuditService;
use App\Services\Config\EnvironmentModeService;
use App\Services\Config\FeatureFlagService;
use App\Services\Config\StorageHealthService;
use App\Services\Config\SystemSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

class SuperAdminWebController extends Controller
{
    public function __construct(
        private readonly EnvironmentModeService $envMode,
        private readonly FeatureFlagService $flags,
        private readonly SystemSettingService $settings,
        private readonly StorageHealthService $storageHealth,
        private readonly AuditService $audit,
    ) {}

    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check() && Auth::user()?->isSuperAdmin()) {
            return redirect()->route('super-admin.dashboard');
        }

        return view('super-admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $identifier = trim($validated['login']);
        $user = User::where('email', strtolower($identifier))
            ->orWhere('username', $identifier)
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return back()->withErrors(['login' => 'Invalid username/email or password.'])->withInput();
        }

        if (! $user->is_active) {
            return back()->withErrors(['login' => 'Account is disabled.'])->withInput();
        }

        if (! $user->isSuperAdmin()) {
            return back()->withErrors(['login' => 'Super Admin role required.'])->withInput();
        }

        Auth::login($user);
        $request->session()->regenerate();
        $this->audit->log($user, 'super_admin.web_login', 'user', $user->id, [], $request);

        return redirect()->route('super-admin.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('super-admin.login');
    }

    public function dashboard(): View|RedirectResponse
    {
        if (! Auth::check() || ! Auth::user()?->isSuperAdmin()) {
            return redirect()->route('super-admin.login');
        }

        $dbOk = true;
        try {
            DB::select('SELECT 1');
        } catch (Throwable) {
            $dbOk = false;
        }

        return view('super-admin.dashboard', [
            'user' => Auth::user(),
            'appEnv' => config('app.env'),
            'appMode' => $this->envMode->currentMode(),
            'dbOk' => $dbOk,
            'usersCount' => User::count(),
            'roomsCount' => WatchRoom::where('status', 'active')->count(),
            'videosCount' => Video::whereNull('deleted_at')->count(),
            'scheduledCount' => ScheduledStream::where('status', 'scheduled')->count(),
            'storageProviders' => $this->storageHealth->providersStatus(),
            'features' => array_values($this->flags->all()),
            'settings' => array_values($this->settings->all()),
            'recentUsers' => User::orderByDesc('id')->limit(15)->get(),
            'activeRooms' => WatchRoom::where('status', 'active')->orderByDesc('id')->limit(15)->get(),
            'pendingJobs' => Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0,
            'failedJobs' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
            'auditLogs' => AuditLog::with('actor:id,username')->orderByDesc('id')->limit(15)->get(),
        ]);
    }

    public function toggleUserStatus(Request $request, User $user): RedirectResponse
    {
        if (! Auth::check() || ! Auth::user()?->isSuperAdmin()) {
            return redirect()->route('super-admin.login');
        }

        if ($user->id === Auth::id()) {
            return redirect()->route('super-admin.dashboard')->with('status', 'Cannot deactivate your own Super Admin account.');
        }

        $next = ! $user->is_active;
        $user->update(['is_active' => $next]);
        if (! $next) {
            $user->tokens()->delete();
        }

        $this->audit->log(Auth::user(), $next ? 'user.activated' : 'user.deactivated', 'user', $user->id, ['is_active' => $next], $request);

        return redirect()->route('super-admin.dashboard')->with('status', "User '{$user->username}' ".($next ? 'activated' : 'deactivated').'.');
    }

    public function closeRoom(Request $request, WatchRoom $room): RedirectResponse
    {
        if (! Auth::check() || ! Auth::user()?->isSuperAdmin()) {
            return redirect()->route('super-admin.login');
        }

        $room->update(['status' => 'closed']);
        $this->audit->log(Auth::user(), 'room.closed', 'watch_room', $room->id, [], $request);

        return redirect()->route('super-admin.dashboard')->with('status', "Room '{$room->name}' closed.");
    }

    public function retryQueues(Request $request): RedirectResponse
    {
        if (! Auth::check() || ! Auth::user()?->isSuperAdmin()) {
            return redirect()->route('super-admin.login');
        }

        Artisan::call('queue:retry', ['id' => ['all']]);
        $this->audit->log(Auth::user(), 'queues.retried', 'system', null, [], $request);

        return redirect()->route('super-admin.dashboard')->with('status', 'Queued failed jobs for retry.');
    }

    public function clearCache(Request $request): RedirectResponse
    {
        if (! Auth::check() || ! Auth::user()?->isSuperAdmin()) {
            return redirect()->route('super-admin.login');
        }

        Artisan::call('optimize:clear');
        Cache::flush();
        $this->audit->log(Auth::user(), 'system.cache_cleared', 'system', null, [], $request);

        return redirect()->route('super-admin.dashboard')->with('status', 'Application cache, config, routes, and views cleared.');
    }

    public function updateEnvironmentMode(Request $request): RedirectResponse
    {
        if (! Auth::check() || ! Auth::user()?->isSuperAdmin()) {
            return redirect()->route('super-admin.login');
        }

        $validated = $request->validate([
            'mode' => ['required', 'string', 'in:'.implode(',', EnvironmentModeService::MODES)],
        ]);

        $this->envMode->setMode(
            $validated['mode'],
            Auth::user(),
            $validated['mode'] === EnvironmentModeService::MODE_LIVE_PRODUCTION,
            $request
        );

        return redirect()->route('super-admin.dashboard')->with('status', "Operational mode switched to {$validated['mode']}.");
    }

    public function toggleFeature(Request $request, string $key): RedirectResponse
    {
        if (! Auth::check() || ! Auth::user()?->isSuperAdmin()) {
            return redirect()->route('super-admin.login');
        }

        $enabled = $request->boolean('is_enabled');
        $this->flags->setFlag($key, $enabled, Auth::user(), $request);

        return redirect()->route('super-admin.dashboard')->with('status', "Feature '{$key}' updated.");
    }

    public function updateSetting(Request $request): RedirectResponse
    {
        if (! Auth::check() || ! Auth::user()?->isSuperAdmin()) {
            return redirect()->route('super-admin.login');
        }

        $validated = $request->validate([
            'key' => ['required', 'string', 'max:120'],
            'value' => ['required', 'string', 'max:2000'],
        ]);

        $this->settings->set($validated['key'], $validated['value'], Auth::user(), $request);

        return redirect()->route('super-admin.dashboard')->with('status', "Setting '{$validated['key']}' updated.");
    }
}
