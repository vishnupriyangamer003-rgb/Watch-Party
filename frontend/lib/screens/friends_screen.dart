import 'package:material_ui/material_ui.dart';

import '../state/social_state.dart';
import '../theme/wp_theme.dart';
import '../widgets/glass_widgets.dart';

class FriendsScreen extends StatefulWidget {
  const FriendsScreen({super.key, required this.socialState});

  final SocialState socialState;

  @override
  State<FriendsScreen> createState() => _FriendsScreenState();
}

class _FriendsScreenState extends State<FriendsScreen> {
  final _searchController = TextEditingController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) widget.socialState.loadFriendsAndRequests();
    });
  }

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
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
            GlassCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text('Find Friends', style: Theme.of(context).textTheme.titleLarge),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          key: const Key('friend_search_input'),
                          controller: _searchController,
                          decoration: const InputDecoration(
                            hintText: 'Search by username or name...',
                          ),
                        ),
                      ),
                      const SizedBox(width: 10),
                      GlassButton(
                        key: const Key('friend_search_btn'),
                        label: 'Search',
                        onPressed: () => state.searchUsers(_searchController.text),
                      ),
                    ],
                  ),
                  if (state.searchResults.isNotEmpty) ...[
                    const SizedBox(height: 12),
                    for (final u in state.searchResults)
                      Padding(
                        padding: const EdgeInsets.only(top: 8),
                        child: GlassCard(
                          tier: GlassTier.subtle,
                          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                          borderRadius: 14,
                          child: Row(
                            children: [
                              Expanded(
                                child: Text('${u.displayName ?? u.username} (@${u.username})'),
                              ),
                              TextButton(
                                onPressed: () async {
                                  final ok = await state.sendFriendRequest(u.id);
                                  if (ok && context.mounted) {
                                    ScaffoldMessenger.of(context).showSnackBar(
                                      SnackBar(content: Text('Request sent to @${u.username}')),
                                    );
                                  }
                                },
                                child: const Text('Add'),
                              ),
                            ],
                          ),
                        ),
                      ),
                  ],
                ],
              ),
            ),
            const SizedBox(height: 16),
            if (state.incomingRequests.isNotEmpty) ...[
              GlassCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Incoming Requests', style: Theme.of(context).textTheme.titleLarge),
                    const SizedBox(height: 10),
                    for (final req in state.incomingRequests)
                      Padding(
                        padding: const EdgeInsets.only(top: 8),
                        child: GlassCard(
                          tier: GlassTier.subtle,
                          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                          borderRadius: 14,
                          child: Row(
                            children: [
                              Expanded(child: Text('@${req.user.username}')),
                              TextButton(
                                onPressed: () =>
                                    state.respondFriendRequest(req.id, accept: true),
                                child: const Text('Accept',
                                    style: TextStyle(color: WpColors.success)),
                              ),
                              TextButton(
                                onPressed: () =>
                                    state.respondFriendRequest(req.id, accept: false),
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
              const SizedBox(height: 16),
            ],
            GlassCard(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Friends (${state.friends.length})',
                      style: Theme.of(context).textTheme.titleLarge),
                  const SizedBox(height: 10),
                  if (state.friends.isEmpty)
                    Text('No friends yet.', style: Theme.of(context).textTheme.bodySmall),
                  for (final f in state.friends)
                    Padding(
                      padding: const EdgeInsets.only(top: 8),
                      child: GlassCard(
                        tier: GlassTier.subtle,
                        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                        borderRadius: 14,
                        child: Row(
                          children: [
                            Icon(
                              Icons.circle,
                              size: 10,
                              color: f.isOnline ? WpColors.success : WpColors.textMuted,
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: Text('${f.displayName ?? f.username} (@${f.username})'),
                            ),
                            IconButton(
                              tooltip: 'Block user',
                              icon: const Icon(Icons.block_rounded,
                                  size: 18, color: WpColors.danger),
                              onPressed: () => state.blockUser(f.id),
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
    );
  }
}
