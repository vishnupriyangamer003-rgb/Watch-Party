import 'package:flutter/material.dart';

import '../state/social_state.dart';
import '../theme/wp_theme.dart';
import '../widgets/glass_widgets.dart';

class RoomDetailScreen extends StatefulWidget {
  const RoomDetailScreen({
    super.key,
    required this.socialState,
    required this.roomId,
  });

  final SocialState socialState;
  final int roomId;

  @override
  State<RoomDetailScreen> createState() => _RoomDetailScreenState();
}

class _RoomDetailScreenState extends State<RoomDetailScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) widget.socialState.loadRoomDetails(widget.roomId);
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: AmbientBackground(
        child: ListenableBuilder(
          listenable: widget.socialState,
          builder: (context, _) {
            final state = widget.socialState;
            final room = state.activeRoom;
            final myRole = state.activeRoomRole ?? 'member';
            final isStaff = myRole == 'owner' || myRole == 'moderator';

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
                          room?.name ?? 'Room',
                          style: Theme.of(context).textTheme.titleLarge,
                        ),
                      ),
                      if (room != null)
                        GlassCard(
                          tier: GlassTier.subtle,
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                          borderRadius: 999,
                          child: Text(
                            room.inviteCode,
                            style: const TextStyle(
                              color: WpColors.accent,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
                Expanded(
                  child: ListView(
                    padding: const EdgeInsets.all(20),
                    children: [
                      GlassCard(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              'Members (${state.activeRoomMembers.length})',
                              style: Theme.of(context).textTheme.titleLarge,
                            ),
                            const SizedBox(height: 10),
                            for (final m in state.activeRoomMembers)
                              Padding(
                                padding: const EdgeInsets.only(top: 8),
                                child: GlassCard(
                                  tier: GlassTier.subtle,
                                  padding: const EdgeInsets.symmetric(
                                      horizontal: 14, vertical: 10),
                                  borderRadius: 14,
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: Text(
                                          '${m.displayName ?? m.username} (${m.role})',
                                        ),
                                      ),
                                      if (isStaff && m.role != 'owner') ...[
                                        TextButton(
                                          onPressed: () => state.moderateMember(
                                            widget.roomId,
                                            m.userId,
                                            'kick',
                                          ),
                                          child: const Text('Kick',
                                              style: TextStyle(color: WpColors.warning)),
                                        ),
                                        TextButton(
                                          onPressed: () => state.moderateMember(
                                            widget.roomId,
                                            m.userId,
                                            'ban',
                                          ),
                                          child: const Text('Ban',
                                              style: TextStyle(color: WpColors.danger)),
                                        ),
                                      ],
                                    ],
                                  ),
                                ),
                              ),
                          ],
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
