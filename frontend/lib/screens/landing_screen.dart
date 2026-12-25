import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../state/auth_state.dart';
import '../state/server_config_state.dart';
import '../theme/wp_theme.dart';
import '../widgets/glass_widgets.dart';
import '../widgets/server_switcher.dart';

class LandingScreen extends StatefulWidget {
  const LandingScreen({
    super.key,
    required this.authState,
    this.serverConfig,
    this.initialServerUrl,
    this.onServerUrlChanged,
  });

  final AuthState authState;
  final ServerConfigState? serverConfig;
  final String? initialServerUrl;
  final ValueChanged<String>? onServerUrlChanged;

  @override
  State<LandingScreen> createState() => _LandingScreenState();
}

class _LandingScreenState extends State<LandingScreen> {
  final _usernameController = TextEditingController();
  final _pinController = TextEditingController();
  final _usernameFocus = FocusNode();
  final _pinFocus = FocusNode();
  late final TextEditingController _serverController;

  bool _obscurePin = true;
  String? _localError;

  @override
  void initState() {
    super.initState();
    _serverController = TextEditingController(text: widget.initialServerUrl ?? '');
  }

  @override
  void dispose() {
    _usernameController.dispose();
    _pinController.dispose();
    _usernameFocus.dispose();
    _pinFocus.dispose();
    _serverController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final username = _usernameController.text.trim();
    final pin = _pinController.text.trim();

    if (username.length < 3 || !RegExp(r'^[\p{L}\p{N}_.-]+$', unicode: true).hasMatch(username)) {
      setState(() => _localError = 'Enter a username (min 3 chars: letters, numbers, _, ., -).');
      return;
    }
    if (!RegExp(r'^\d{4}$').hasMatch(pin)) {
      setState(() => _localError = 'Enter a 4-digit numeric PIN.');
      return;
    }

    setState(() => _localError = null);

    final result = await widget.authState.quickEnter(username: username, pin: pin);
    if (!mounted) return;

    if (result.status == QuickEnterStatus.pinMismatch) {
      await _showPinMismatchDialog(
        username: username,
        suggestedUsername: result.suggestedUsername ?? '${username}_2',
      );
    }
  }

  Future<void> _showPinMismatchDialog({
    required String username,
    required String suggestedUsername,
  }) async {
    final choice = await showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        key: const Key('pin_mismatch_dialog'),
        title: const Text('Username Already Exists'),
        content: Text(
          '"$username" already exists, but the 4-digit PIN does not match.\n\n'
          'Are you an existing user (wrong PIN), or a new user?',
        ),
        actions: [
          TextButton(
            key: const Key('mismatch_existing_btn'),
            onPressed: () => Navigator.of(ctx).pop('existing'),
            child: const Text('Existing User (Retry PIN)'),
          ),
          FilledButton(
            key: const Key('mismatch_new_user_btn'),
            onPressed: () => Navigator.of(ctx).pop('new'),
            child: const Text("I'm a New User"),
          ),
        ],
      ),
    );

    if (!mounted) return;

    if (choice == 'existing') {
      _pinController.clear();
      setState(() => _localError = 'PIN is wrong. Please enter your 4-digit PIN.');
      _pinFocus.requestFocus();
    } else if (choice == 'new') {
      _usernameController.text = suggestedUsername;
      _usernameController.selection = TextSelection(
        baseOffset: 0,
        extentOffset: suggestedUsername.length,
      );
      setState(() => _localError = 'Pick a new username (suggested: $suggestedUsername) and tap Continue.');
      _usernameFocus.requestFocus();
    }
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
                  final errorText = _localError ?? auth.errorMessage;
                  return GlassCard(
                    tier: GlassTier.strong,
                    padding: const EdgeInsets.all(28),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Center(
                          child: ClipRRect(
                            borderRadius: BorderRadius.circular(18),
                            child: Image.asset(
                              'assets/images/watch_party_logo.png',
                              width: 72,
                              height: 72,
                              fit: BoxFit.cover,
                              errorBuilder: (_, __, ___) => Container(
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
                          'Enter your username and 4-digit PIN to create or open your account.',
                          textAlign: TextAlign.center,
                          style: Theme.of(context).textTheme.bodySmall,
                        ),
                        const SizedBox(height: 20),
                        if (errorText != null) ...[
                          Container(
                            padding: const EdgeInsets.all(12),
                            decoration: BoxDecoration(
                              color: WpColors.danger.withValues(alpha: 0.15),
                              borderRadius: BorderRadius.circular(12),
                              border: Border.all(color: WpColors.danger),
                            ),
                            child: Text(
                              errorText,
                              style: const TextStyle(color: WpColors.danger, fontSize: 13),
                            ),
                          ),
                          const SizedBox(height: 14),
                        ],
                        TextField(
                          key: const Key('quick_name_input'),
                          controller: _usernameController,
                          focusNode: _usernameFocus,
                          textInputAction: TextInputAction.next,
                          decoration: const InputDecoration(
                            labelText: 'Username',
                            hintText: 'e.g. alex_watch',
                            prefixIcon: Icon(Icons.person_outline_rounded),
                          ),
                        ),
                        const SizedBox(height: 12),
                        TextField(
                          key: const Key('quick_pin_input'),
                          controller: _pinController,
                          focusNode: _pinFocus,
                          obscureText: _obscurePin,
                          keyboardType: TextInputType.number,
                          maxLength: 4,
                          inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                          textInputAction: TextInputAction.done,
                          onSubmitted: (_) => _submit(),
                          decoration: InputDecoration(
                            labelText: '4-Digit PIN',
                            hintText: '••••',
                            counterText: '',
                            prefixIcon: const Icon(Icons.pin_outlined),
                            suffixIcon: IconButton(
                              tooltip: _obscurePin ? 'Show PIN' : 'Hide PIN',
                              icon: Icon(_obscurePin ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                              onPressed: () => setState(() => _obscurePin = !_obscurePin),
                            ),
                          ),
                        ),
                        const SizedBox(height: 16),
                        GlassButton(
                          key: const Key('quick_enter_btn'),
                          label: 'Continue',
                          icon: Icons.bolt_rounded,
                          isLoading: auth.isLoading,
                          onPressed: _submit,
                        ),
                        if (widget.serverConfig != null) ...[
                          const SizedBox(height: 18),
                          ServerSwitcher(serverConfig: widget.serverConfig!),
                        ] else if (widget.onServerUrlChanged != null) ...[
                          const SizedBox(height: 18),
                          TextField(
                            controller: _serverController,
                            decoration: const InputDecoration(
                              labelText: 'Server URL',
                              hintText: 'https://watch-party-tm22.onrender.com',
                            ),
                            onChanged: widget.onServerUrlChanged,
                          ),
                        ],
                        const SizedBox(height: 18),
                        Text(
                          '© 2026 Watch Party · Vishnupriyan\nvishnupriyangamer003@gmail.com',
                          textAlign: TextAlign.center,
                          style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11),
                        ),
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
