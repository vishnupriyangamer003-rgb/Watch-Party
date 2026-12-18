import 'package:material_ui/material_ui.dart';

import '../state/chat_notification_state.dart';
import '../state/social_state.dart';
import '../theme/wp_theme.dart';
import '../widgets/glass_widgets.dart';
import 'room_detail_screen.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key, required this.notificationState});

  final NotificationState notificationState;

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) widget.notificationState.loadNotifications();
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: AmbientBackground(
        child: ListenableBuilder(
          listenable: widget.notificationState,
          builder: (context, _) {
            final state = widget.notificationState;
            return Column(
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(8, 10, 16, 6),
                  child: Row(
                    children: [
                      IconButton(
                        onPressed: () => Navigator.of(context).pop(),
                        icon: const Icon(Icons.arrow_back_rounded),
                      ),
                      Expanded(
                        child: Text(
                          'Notifications (${state.unreadCount} unread)',
                          style: Theme.of(context).textTheme.titleLarge,
                        ),
                      ),
                      TextButton(
                        key: const Key('mark_all_read_btn'),
                        onPressed: state.unreadCount > 0 ? state.markAllRead : null,
                        child: const Text('Mark all read'),
                      ),
                    ],
                  ),
                ),
                Expanded(
                  child: ListView(
                    padding: const EdgeInsets.all(20),
                    children: [
                      if (state.notifications.isEmpty)
                        GlassCard(
                          child: Text(
                            'No notifications yet.',
                            style: Theme.of(context).textTheme.bodySmall,
                          ),
                        ),
                      for (final n in state.notifications)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 10),
                          child: GlassCard(
                            tier: n.isRead ? GlassTier.subtle : GlassTier.medium,
                            padding: const EdgeInsets.all(14),
                            child: Row(
                              children: [
                                Icon(
                                  n.isRead
                                      ? Icons.notifications_none_rounded
                                      : Icons.notifications_active_rounded,
                                  color: n.isRead ? WpColors.textMuted : WpColors.accent,
                                ),
                                const SizedBox(width: 12),
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text(
                                        n.title,
                                        style: const TextStyle(fontWeight: FontWeight.w600),
                                      ),
                                      if (n.body != null && n.body!.isNotEmpty)
                                        Text(
                                          n.body!,
                                          style: Theme.of(context).textTheme.bodySmall,
                                        ),
                                    ],
                                  ),
                                ),
                                if (n.type == 'stream_started' &&
                                    n.payload?['room_id'] != null)
                                  TextButton(
                                    onPressed: () {
                                      final roomId =
                                          (n.payload!['room_id'] as num).toInt();
                                      if (!n.isRead) {
                                        state.markRead(n.id);
                                      }
                                      Navigator.of(context).push(
                                        MaterialPageRoute(
                                          builder: (_) => RoomDetailScreen(
                                            socialState: SocialState(state.auth),
                                            roomId: roomId,
                                          ),
                                        ),
                                      );
                                    },
                                    child: const Text('Join'),
                                  ),
                                if (!n.isRead)
                                  TextButton(
                                    onPressed: () => state.markRead(n.id),
                                    child: const Text('Read'),
                                  ),
                              ],
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}
