import 'package:material_ui/material_ui.dart';

import '../state/auth_state.dart';
import '../theme/wp_theme.dart';
import '../widgets/glass_widgets.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key, required this.authState});

  final AuthState authState;

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  late final TextEditingController _displayNameController;
  late final TextEditingController _firstNameController;
  late final TextEditingController _lastNameController;
  late final TextEditingController _bioController;
  String? _savedNotice;

  @override
  void initState() {
    super.initState();
    final u = widget.authState.user;
    _displayNameController = TextEditingController(text: u?.displayName ?? '');
    _firstNameController = TextEditingController(text: u?.firstName ?? '');
    _lastNameController = TextEditingController(text: u?.lastName ?? '');
    _bioController = TextEditingController(text: u?.bio ?? '');
  }

  @override
  void dispose() {
    _displayNameController.dispose();
    _firstNameController.dispose();
    _lastNameController.dispose();
    _bioController.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    setState(() => _savedNotice = null);
    final ok = await widget.authState.updateProfile(
      displayName: _displayNameController.text.trim(),
      firstName: _firstNameController.text.trim(),
      lastName: _lastNameController.text.trim(),
      bio: _bioController.text.trim(),
    );
    if (ok && mounted) {
      setState(() => _savedNotice = 'Profile updated.');
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: widget.authState,
      builder: (context, _) {
        final user = widget.authState.user;
        if (user == null) return const SizedBox.shrink();

        return SingleChildScrollView(
          padding: const EdgeInsets.all(20),
          child: GlassCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    CircleAvatar(
                      radius: 26,
                      backgroundColor: WpColors.accent.withValues(alpha: 0.25),
                      child: Text(
                        user.username.substring(0, 1).toUpperCase(),
                        style: const TextStyle(
                          fontSize: 22,
                          fontWeight: FontWeight.bold,
                          color: WpColors.accent,
                        ),
                      ),
                    ),
                    const SizedBox(width: 14),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            user.displayName ?? user.username,
                            style: Theme.of(context).textTheme.titleLarge,
                          ),
                          Text(
                            '@${user.username} · ${user.email}',
                            style: Theme.of(context).textTheme.bodySmall,
                          ),
                        ],
                      ),
                    ),
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(
                        color: (user.isOnline ? WpColors.success : WpColors.textMuted)
                            .withValues(alpha: 0.16),
                        borderRadius: BorderRadius.circular(999),
                      ),
                      child: Text(
                        user.isOnline ? 'Online' : 'Offline',
                        style: TextStyle(
                          fontSize: 12,
                          color: user.isOnline ? WpColors.success : WpColors.textMuted,
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 20),
                if (_savedNotice != null) ...[
                  Text(_savedNotice!, style: const TextStyle(color: WpColors.success)),
                  const SizedBox(height: 12),
                ],
                TextField(
                  key: const Key('profile_display_name'),
                  controller: _displayNameController,
                  decoration: const InputDecoration(labelText: 'Display Name'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _firstNameController,
                  decoration: const InputDecoration(labelText: 'First Name'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _lastNameController,
                  decoration: const InputDecoration(labelText: 'Last Name'),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _bioController,
                  maxLines: 3,
                  decoration: const InputDecoration(labelText: 'Bio'),
                ),
                const SizedBox(height: 18),
                GlassButton(
                  key: const Key('profile_save'),
                  label: 'Save Profile',
                  isLoading: widget.authState.isLoading,
                  onPressed: _save,
                ),
              ],
            ),
          ),
        );
      },
    );
  }
}
