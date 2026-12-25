import 'package:flutter/material.dart';

import '../state/admin_state.dart';
import '../state/auth_state.dart';
import '../state/chat_notification_state.dart';
import '../state/server_config_state.dart';
import '../state/social_state.dart';
import '../theme/wp_theme.dart';
import '../widgets/glass_widgets.dart';
import '../widgets/server_switcher.dart';
import 'admin_screen.dart';
import 'friends_screen.dart';
import 'notifications_screen.dart';
import 'profile_screen.dart';
import 'rooms_screen.dart';

class DashboardShell extends StatefulWidget {
  const DashboardShell({
    super.key,
    required this.authState,
    this.serverConfig,
  });

  final AuthState authState;
  final ServerConfigState? serverConfig;

  @override
  State<DashboardShell> createState() => _DashboardShellState();
}

class _DashboardShellState extends State<DashboardShell> {
  int _index = 0;
  late final SocialState _socialState;
  late final NotificationState _notificationState;

  @override
  void initState() {
    super.initState();
    _socialState = SocialState(widget.authState);
    _notificationState = NotificationState(widget.authState);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _notificationState.loadNotifications();
    });
  }

  @override
  void dispose() {
    _socialState.dispose();
    _notificationState.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final user = widget.authState.user;

    final body = switch (_index) {
      0 => _HomeTab(username: user?.displayName ?? user?.username ?? 'Viewer'),
      1 => RoomsScreen(socialState: _socialState),
      2 => FriendsScreen(socialState: _socialState),
      3 => ProfileScreen(authState: widget.authState),
      _ => _SettingsTab(
          authState: widget.authState,
          serverConfig: widget.serverConfig,
        ),
    };

    return Scaffold(
      body: AmbientBackground(
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 14, 20, 8),
              child: Row(
                children: [
                  const Icon(Icons.movie_filter_rounded, color: WpColors.accent),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text('Watch Party', style: Theme.of(context).textTheme.titleLarge),
                  ),
                  const ThemeToggleButton(),
                  if (user?.role == 'admin' || user?.role == 'super_admin')
                    IconButton(
                      key: const Key('admin_dashboard_btn'),
                      tooltip: 'Admin Dashboard',
                      onPressed: () {
                        Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => AdminScreen(
                              adminState: AdminState(widget.authState),
                            ),
                          ),
                        );
                      },
                      icon: const Icon(Icons.admin_panel_settings_rounded,
                          color: WpColors.warning),
                    ),
                  ListenableBuilder(
                    listenable: _notificationState,
                    builder: (context, _) {
                      return IconButton(
                        key: const Key('notifications_bell_btn'),
                        onPressed: () {
                          Navigator.of(context).push(
                            MaterialPageRoute<void>(
                              builder: (_) => NotificationsScreen(
                                notificationState: _notificationState,
                              ),
                            ),
                          );
                        },
                        icon: Badge(
                          isLabelVisible: _notificationState.unreadCount > 0,
                          label: Text('${_notificationState.unreadCount}'),
                          child: const Icon(Icons.notifications_rounded),
                        ),
                      );
                    },
                  ),
                ],
              ),
            ),
            Expanded(child: body),
            Padding(
              padding: const EdgeInsets.all(12),
              child: GlassCard(
                tier: GlassTier.strong,
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
                borderRadius: 999,
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceAround,
                  children: [
                    _NavButton(
                      icon: Icons.home_rounded,
                      label: 'Home',
                      selected: _index == 0,
                      onTap: () => setState(() => _index = 0),
                    ),
                    _NavButton(
                      icon: Icons.meeting_room_rounded,
                      label: 'Rooms',
                      selected: _index == 1,
                      onTap: () => setState(() => _index = 1),
                    ),
                    _NavButton(
                      icon: Icons.group_rounded,
                      label: 'Friends',
                      selected: _index == 2,
                      onTap: () => setState(() => _index = 2),
                    ),
                    _NavButton(
                      icon: Icons.person_rounded,
                      label: 'Profile',
                      selected: _index == 3,
                      onTap: () => setState(() => _index = 3),
                    ),
                    _NavButton(
                      icon: Icons.settings_rounded,
                      label: 'Settings',
                      selected: _index == 4,
                      onTap: () => setState(() => _index = 4),
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class _NavButton extends StatelessWidget {
  const _NavButton({
    required this.icon,
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final color = selected ? WpColors.accent : WpColors.textMuted;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(999),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(icon, size: 20, color: color),
            const SizedBox(height: 2),
            Text(
              label,
              style: TextStyle(color: color, fontSize: 11, fontWeight: FontWeight.w600),
            ),
          ],
        ),
      ),
    );
  }
}

class _HomeTab extends StatelessWidget {
  const _HomeTab({required this.username});

  final String username;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        GlassCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Welcome, $username', style: Theme.of(context).textTheme.headlineMedium),
              const SizedBox(height: 8),
              Text(
                'Your Watch Party backend is ready for rooms, friends, synced playback, and chat.',
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ],
          ),
        ),
      ],
    );
  }
}

class _SettingsTab extends StatelessWidget {
  const _SettingsTab({
    required this.authState,
    this.serverConfig,
  });

  final AuthState authState;
  final ServerConfigState? serverConfig;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        GlassCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text('Account & Server', style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 8),
              Text(
                'API Endpoint: ${authState.api.baseUrl}',
                style: Theme.of(context).textTheme.bodySmall,
              ),
              if (serverConfig != null) ...[
                const SizedBox(height: 14),
                ServerSwitcher(serverConfig: serverConfig!),
              ],
              const SizedBox(height: 20),
              GlassButton(
                key: const Key('logout_button'),
                label: 'Sign Out',
                isPrimary: false,
                icon: Icons.logout_rounded,
                onPressed: authState.logout,
              ),
            ],
          ),
        ),
      ],
    );
  }
}
