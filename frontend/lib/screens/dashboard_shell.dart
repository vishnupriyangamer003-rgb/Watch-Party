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
import 'room_detail_screen.dart';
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
      if (!mounted) return;
      _notificationState.loadNotifications();
      _socialState.loadRoomsAndInvitations();
      _socialState.loadFriendsAndRequests();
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
      0 => _HomeTab(
          username: user?.displayName ?? user?.username ?? 'Viewer',
          socialState: _socialState,
          notificationState: _notificationState,
          onNavigate: (tabIndex) => setState(() => _index = tabIndex),
        ),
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

class _HomeTab extends StatefulWidget {
  const _HomeTab({
    required this.username,
    required this.socialState,
    required this.notificationState,
    required this.onNavigate,
  });

  final String username;
  final SocialState socialState;
  final NotificationState notificationState;
  final ValueChanged<int> onNavigate;

  @override
  State<_HomeTab> createState() => _HomeTabState();
}

class _HomeTabState extends State<_HomeTab> {
  final _inviteController = TextEditingController();

  @override
  void dispose() {
    _inviteController.dispose();
    super.dispose();
  }

  Future<void> _quickJoin() async {
    final code = _inviteController.text.trim().toUpperCase();
    if (code.isEmpty) return;
    final room = await widget.socialState.joinRoom(inviteCode: code);
    if (!mounted || room == null) return;
    _inviteController.clear();
    Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => RoomDetailScreen(
          socialState: widget.socialState,
          roomId: room.id,
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: Listenable.merge([widget.socialState, widget.notificationState]),
      builder: (context, _) {
        final social = widget.socialState;
        final notif = widget.notificationState;
        final onlineFriends = social.friends.where((f) => f.isOnline).toList();

        final roomsCard = GlassCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      'Active Rooms (${social.rooms.length})',
                      style: Theme.of(context).textTheme.titleLarge,
                    ),
                  ),
                  TextButton(
                    onPressed: () => widget.onNavigate(1),
                    child: const Text('View All'),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              if (social.rooms.isEmpty)
                Text(
                  'No rooms yet. Create one in Rooms or enter an invite code above.',
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              for (final r in social.rooms.take(3))
                Padding(
                  padding: const EdgeInsets.only(top: 8),
                  child: GlassCard(
                    tier: GlassTier.subtle,
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                    borderRadius: 14,
                    child: Row(
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(r.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                              Text(
                                'Code: ${r.inviteCode} · ${r.memberCount} members',
                                style: Theme.of(context).textTheme.bodySmall,
                              ),
                            ],
                          ),
                        ),
                        TextButton(
                          onPressed: () {
                            Navigator.of(context).push(
                              MaterialPageRoute<void>(
                                builder: (_) => RoomDetailScreen(
                                  socialState: social,
                                  roomId: r.id,
                                ),
                              ),
                            );
                          },
                          child: const Text('Enter'),
                        ),
                      ],
                    ),
                  ),
                ),
            ],
          ),
        );

        final socialAlertsCard = GlassCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      'Friends & Alerts',
                      style: Theme.of(context).textTheme.titleLarge,
                    ),
                  ),
                  TextButton(
                    onPressed: () => widget.onNavigate(2),
                    child: const Text('Friends'),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              if (social.friends.isEmpty)
                Text(
                  'Add friends to invite them to your Watch Party.',
                  style: Theme.of(context).textTheme.bodySmall,
                )
              else
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    for (final f in social.friends.take(6))
                      GlassCard(
                        tier: GlassTier.subtle,
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                        borderRadius: 999,
                        child: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Icon(
                              Icons.circle,
                              size: 8,
                              color: f.isOnline ? WpColors.success : WpColors.textMuted,
                            ),
                            const SizedBox(width: 6),
                            Text(
                              f.displayName ?? f.username,
                              style: const TextStyle(fontSize: 12),
                            ),
                          ],
                        ),
                      ),
                  ],
                ),
              if (notif.notifications.isNotEmpty) ...[
                const SizedBox(height: 12),
                for (final n in notif.notifications.take(2))
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: GlassCard(
                      tier: GlassTier.subtle,
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                      borderRadius: 12,
                      child: Row(
                        children: [
                          Icon(
                            n.isRead
                                ? Icons.notifications_none_rounded
                                : Icons.notifications_active_rounded,
                            size: 16,
                            color: n.isRead ? WpColors.textMuted : WpColors.accent,
                          ),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              n.title,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(fontSize: 12),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
              ],
            ],
          ),
        );

        return ListView(
          padding: const EdgeInsets.all(20),
          children: [
            GlassCard(
              tier: GlassTier.strong,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Row(
                    children: [
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: WpColors.accent.withValues(alpha: 0.16),
                          border: Border.all(
                            color: WpColors.accent.withValues(alpha: 0.45),
                          ),
                        ),
                        child: const Icon(
                          Icons.live_tv_rounded,
                          color: WpColors.accent,
                          size: 26,
                        ),
                      ),
                      const SizedBox(width: 14),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Welcome, ${widget.username}',
                              style: Theme.of(context).textTheme.headlineMedium,
                            ),
                            const SizedBox(height: 2),
                            Text(
                              '${social.rooms.length} Rooms · ${onlineFriends.length} Online · ${notif.unreadCount} Unread',
                              style: Theme.of(context).textTheme.bodySmall,
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 16),
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          key: const Key('home_quick_join_input'),
                          controller: _inviteController,
                          textCapitalization: TextCapitalization.characters,
                          decoration: const InputDecoration(
                            hintText: 'Enter Room Invite Code...',
                          ),
                        ),
                      ),
                      const SizedBox(width: 10),
                      GlassButton(
                        key: const Key('home_quick_join_btn'),
                        label: 'Join',
                        icon: Icons.login_rounded,
                        isLoading: social.isLoading,
                        onPressed: _quickJoin,
                      ),
                    ],
                  ),
                  const SizedBox(height: 14),
                  Wrap(
                    spacing: 10,
                    runSpacing: 10,
                    children: [
                      GlassButton(
                        label: 'Open Rooms',
                        icon: Icons.meeting_room_rounded,
                        onPressed: () => widget.onNavigate(1),
                      ),
                      GlassButton(
                        label: 'Friends',
                        icon: Icons.group_rounded,
                        isPrimary: false,
                        onPressed: () => widget.onNavigate(2),
                      ),
                      GlassButton(
                        label: 'My Profile',
                        icon: Icons.person_rounded,
                        isPrimary: false,
                        onPressed: () => widget.onNavigate(3),
                      ),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(height: 16),
            LayoutBuilder(
              builder: (context, constraints) {
                if (constraints.maxWidth >= 720) {
                  return Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Expanded(child: roomsCard),
                      const SizedBox(width: 16),
                      Expanded(child: socialAlertsCard),
                    ],
                  );
                }
                return Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    roomsCard,
                    const SizedBox(height: 16),
                    socialAlertsCard,
                  ],
                );
              },
            ),
          ],
        );
      },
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
              const SizedBox(height: 18),
              Text(
                '© 2026 Watch Party · Built by Vishnupriyan\nvishnupriyangamer003@gmail.com',
                textAlign: TextAlign.center,
                style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11.5),
              ),
            ],
          ),
        ),
      ],
    );
  }
}
