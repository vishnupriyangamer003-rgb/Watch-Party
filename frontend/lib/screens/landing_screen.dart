import 'package:flutter/material.dart';

import '../theme/wp_theme.dart';
import '../widgets/glass_widgets.dart';

class LandingScreen extends StatefulWidget {
  const LandingScreen({
    super.key,
    required this.onLoginTap,
    required this.onRegisterTap,
    this.initialServerUrl,
    this.onServerUrlChanged,
  });

  final VoidCallback onLoginTap;
  final VoidCallback onRegisterTap;
  final String? initialServerUrl;
  final ValueChanged<String>? onServerUrlChanged;

  @override
  State<LandingScreen> createState() => _LandingScreenState();
}

class _LandingScreenState extends State<LandingScreen> {
  late final TextEditingController _serverController;

  @override
  void initState() {
    super.initState();
    _serverController = TextEditingController(text: widget.initialServerUrl ?? '');
  }

  @override
  void dispose() {
    _serverController.dispose();
    super.dispose();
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
              child: GlassCard(
                tier: GlassTier.strong,
                padding: const EdgeInsets.all(28),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Container(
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
                    const SizedBox(height: 20),
                    Text(
                      'Watch Party',
                      style: Theme.of(context).textTheme.headlineMedium,
                    ),
                    const SizedBox(height: 8),
                    Text(
                      'Watch together in real-time sync with private rooms and live chat.',
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                    const SizedBox(height: 28),
                    SizedBox(
                      width: double.infinity,
                      child: GlassButton(
                        label: 'Sign In',
                        icon: Icons.login_rounded,
                        onPressed: widget.onLoginTap,
                      ),
                    ),
                    const SizedBox(height: 12),
                    SizedBox(
                      width: double.infinity,
                      child: GlassButton(
                        label: 'Create Account',
                        icon: Icons.person_add_alt_1_rounded,
                        isPrimary: false,
                        onPressed: widget.onRegisterTap,
                      ),
                    ),
                    if (widget.onServerUrlChanged != null) ...[
                      const SizedBox(height: 18),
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
              ),
            ),
          ),
        ),
      ),
    );
  }
}
