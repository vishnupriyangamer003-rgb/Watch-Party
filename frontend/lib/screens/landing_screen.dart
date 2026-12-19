import 'package:flutter/material.dart';

import '../state/auth_state.dart';
import '../state/server_config_state.dart';
import '../theme/wp_theme.dart';
import '../widgets/glass_widgets.dart';
import '../widgets/server_switcher.dart';

class LandingScreen extends StatefulWidget {
  const LandingScreen({
    super.key,
    required this.authState,
    required this.onLoginTap,
    required this.onRegisterTap,
    this.serverConfig,
    this.initialServerUrl,
    this.onServerUrlChanged,
  });

  final AuthState authState;
  final VoidCallback onLoginTap;
  final VoidCallback onRegisterTap;
  final ServerConfigState? serverConfig;
  final String? initialServerUrl;
  final ValueChanged<String>? onServerUrlChanged;

  @override
  State<LandingScreen> createState() => _LandingScreenState();
}

class _LandingScreenState extends State<LandingScreen> {
  final _nameController = TextEditingController();
  late final TextEditingController _serverController;

  @override
  void initState() {
    super.initState();
    _serverController = TextEditingController(text: widget.initialServerUrl ?? '');
  }

  @override
  void dispose() {
    _nameController.dispose();
    _serverController.dispose();
    super.dispose();
  }

  Future<void> _quickEnter() async {
    final name = _nameController.text.trim();
    if (name.length < 2) return;
    await widget.authState.quickEnter(name: name);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: AmbientBackground(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: ListenableBuilder(
                listenable: widget.authState,
                builder: (context, _) {
                  final auth = widget.authState;
                  return GlassCard(
                    tier: GlassTier.strong,
                    padding: const EdgeInsets.all(28),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Center(
                          child: Container(
                            width: 68,
                            height: 68,
                            decoration: BoxDecoration(
                              shape: BoxShape.circle,
                              color: WpColors.accent.withValues(alpha: 0.18),
                              border: Border.all(color: WpColors.accent),
                            ),
                            child: const Icon(
                              Icons.play_arrow_rounded,
                              size: 38,
                              color: WpColors.accent,
                            ),
                          ),
                        ),
                        const SizedBox(height: 16),
                        Text(
                          'Watch Party',
                          textAlign: TextAlign.center,
                          style: Theme.of(context).textTheme.headlineMedium,
                        ),
                        const SizedBox(height: 6),
                        Text(
                          'Enter your name to join immediately, or sign in.',
                          textAlign: TextAlign.center,
                          style: Theme.of(context).textTheme.bodySmall,
                        ),
                        const SizedBox(height: 20),
                        if (auth.errorMessage != null) ...[
                          Container(
                            padding: const EdgeInsets.all(12),
                            decoration: BoxDecoration(
                              color: WpColors.danger.withValues(alpha: 0.15),
                              borderRadius: BorderRadius.circular(12),
                              border: Border.all(color: WpColors.danger),
                            ),
                            child: Text(
                              auth.errorMessage!,
                              style: const TextStyle(color: WpColors.danger, fontSize: 13),
                            ),
                          ),
                          const SizedBox(height: 14),
                        ],
                        TextField(
                          key: const Key('quick_name_input'),
                          controller: _nameController,
                          decoration: const InputDecoration(
                            labelText: 'Your Name',
                            hintText: 'e.g. Alex',
                          ),
                        ),
                        const SizedBox(height: 12),
                        GlassButton(
                          key: const Key('quick_enter_btn'),
                          label: 'Enter Watch Party',
                          icon: Icons.bolt_rounded,
                          isLoading: auth.isLoading,
                          onPressed: _quickEnter,
                        ),
                        const SizedBox(height: 12),
                        Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            TextButton(
                              onPressed: widget.onLoginTap,
                              child: const Text('Sign In'),
                            ),
                            const Text('·', style: TextStyle(color: WpColors.textMuted)),
                            TextButton(
                              onPressed: widget.onRegisterTap,
                              child: const Text('Create Account'),
                            ),
                          ],
                        ),
                        if (widget.serverConfig != null) ...[
                          const SizedBox(height: 16),
                          ServerSwitcher(serverConfig: widget.serverConfig!),
                        ] else if (widget.onServerUrlChanged != null) ...[
                          const SizedBox(height: 16),
                          TextField(
                            controller: _serverController,
                            decoration: const InputDecoration(
                              labelText: 'Server URL',
                              hintText: 'http://192.168.29.204:8000',
                            ),
                            onChanged: widget.onServerUrlChanged,
                          ),
                        ],
                      ],
                    ),
                  );
                },
              ),
            ),
          ),
        ),
      ),
    );
  }
}
