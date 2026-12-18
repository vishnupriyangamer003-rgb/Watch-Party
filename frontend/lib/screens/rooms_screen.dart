import 'package:material_ui/material_ui.dart';

import '../state/social_state.dart';
import '../theme/wp_theme.dart';
import '../widgets/glass_widgets.dart';
import 'room_detail_screen.dart';

class RoomsScreen extends StatefulWidget {
  const RoomsScreen({super.key, required this.socialState});

  final SocialState socialState;

  @override
  State<RoomsScreen> createState() => _RoomsScreenState();
}

class _RoomsScreenState extends State<RoomsScreen> {
  final _roomNameController = TextEditingController();
  final _roomPasswordController = TextEditingController();
  final _joinCodeController = TextEditingController();
  final _joinPasswordController = TextEditingController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) widget.socialState.loadRoomsAndInvitations();
    });
  }

  @override
  void dispose() {
    _roomNameController.dispose();
    _roomPasswordController.dispose();
    _joinCodeController.dispose();
    _joinPasswordController.dispose();
    super.dispose();
  }

  void _openRoom(RoomSummary room) {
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
      listenable: widget.socialState,
      builder: (context, _) {
        final state = widget.socialState;
        return ListView(
          padding: const EdgeInsets.all(20),
          children: [
            if (state.errorMessage != null) ...[
              Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: Text(state.errorMessage!, style: const TextStyle(color: WpColors.danger)),
              ),
            ],
            GlassCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text('Create Room', style: Theme.of(context).textTheme.titleLarge),
                  const SizedBox(height: 12),
                  TextField(
                    key: const Key('create_room_name'),
                    controller: _roomNameController,
                    decoration: const InputDecoration(labelText: 'Room Name'),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: _roomPasswordController,
                    obscureText: true,
                    decoration: const InputDecoration(labelText: 'Password (optional)'),
                  ),
                  const SizedBox(height: 14),
                  GlassButton(
                    key: const Key('create_room_btn'),
                    label: 'Create Watch Room',
                    isLoading: state.isLoading,
                    onPressed: () async {
                      final name = _roomNameController.text.trim();
                      if (name.isEmpty) return;
                      final created = await state.createRoom(
                        name: name,
                        password: _roomPasswordController.text,
                      );
                      if (created != null && mounted) {
                        _roomNameController.clear();
                        _roomPasswordController.clear();
                      }
                    },
                  ),
                ],
              ),
            ),
            const SizedBox(height: 16),
            GlassCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text('Join by Code', style: Theme.of(context).textTheme.titleLarge),
                  const SizedBox(height: 12),
                  TextField(
                    key: const Key('join_room_code'),
                    controller: _joinCodeController,
                    decoration: const InputDecoration(labelText: 'Invite Code'),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: _joinPasswordController,
                    obscureText: true,
                    decoration: const InputDecoration(labelText: 'Password (if required)'),
                  ),
                  const SizedBox(height: 14),
                  GlassButton(
                    key: const Key('join_room_btn'),
                    label: 'Join Room',
                    isPrimary: false,
                    onPressed: () async {
                      final code = _joinCodeController.text.trim();
                      if (code.isEmpty) return;
                      final joined = await state.joinRoom(
                        inviteCode: code,
                        password: _joinPasswordController.text,
                      );
                      if (joined != null && mounted) {
                        _joinCodeController.clear();
                        _joinPasswordController.clear();
                      }
                    },
                  ),
                ],
              ),
            ),
            if (state.invitations.isNotEmpty) ...[
              const SizedBox(height: 16),
              GlassCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Room Invitations', style: Theme.of(context).textTheme.titleLarge),
                    const SizedBox(height: 10),
                    for (final inv in state.invitations)
                      Padding(
                        padding: const EdgeInsets.only(top: 8),
                        child: GlassCard(
                          tier: GlassTier.subtle,
                          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                          borderRadius: 14,
                          child: Row(
                            children: [
                              Expanded(
                                child: Text('${inv.roomName} · from @${inv.inviterUsername}'),
                              ),
                              TextButton(
                                onPressed: () =>
                                    state.respondInvitation(inv.token, accept: true),
                                child: const Text('Join',
                                    style: TextStyle(color: WpColors.success)),
                              ),
                              TextButton(
                                onPressed: () =>
                                    state.respondInvitation(inv.token, accept: false),
                                child: const Text('Decline',
                                    style: TextStyle(color: WpColors.danger)),
                              ),
                            ],
                          ),
                        ),
                      ),
                  ],
                ),
              ),
            ],
            const SizedBox(height: 16),
            GlassCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('My Rooms (${state.rooms.length})',
                      style: Theme.of(context).textTheme.titleLarge),
                  const SizedBox(height: 10),
                  if (state.rooms.isEmpty)
                    Text('No active rooms yet.', style: Theme.of(context).textTheme.bodySmall),
                  for (final r in state.rooms)
                    Padding(
                      padding: const EdgeInsets.only(top: 8),
                      child: InkWell(
                        onTap: () => _openRoom(r),
                        borderRadius: BorderRadius.circular(14),
                        child: GlassCard(
                          tier: GlassTier.subtle,
                          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                          borderRadius: 14,
                          child: Row(
                            children: [
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(r.name,
                                        style: const TextStyle(fontWeight: FontWeight.w600)),
                                    Text(
                                      'Code: ${r.inviteCode} · ${r.memberCount}/${r.maxMembers} members',
                                      style: Theme.of(context).textTheme.bodySmall,
                                    ),
                                  ],
                                ),
                              ),
                              const Icon(Icons.chevron_right_rounded, color: WpColors.accent),
                            ],
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
          ],
        );
      },
    );
  }
}
