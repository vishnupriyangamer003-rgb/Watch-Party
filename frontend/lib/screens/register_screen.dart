import 'package:material_ui/material_ui.dart';

import '../state/auth_state.dart';
import '../theme/wp_theme.dart';
import '../widgets/glass_widgets.dart';

class RegisterScreen extends StatefulWidget {
  const RegisterScreen({
    super.key,
    required this.authState,
    required this.onBack,
    required this.onSwitchToLogin,
  });

  final AuthState authState;
  final VoidCallback onBack;
  final VoidCallback onSwitchToLogin;

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _formKey = GlobalKey<FormState>();
  final _usernameController = TextEditingController();
  final _emailController = TextEditingController();
  final _displayNameController = TextEditingController();
  final _passwordController = TextEditingController();
  final _confirmController = TextEditingController();

  @override
  void dispose() {
    _usernameController.dispose();
    _emailController.dispose();
    _displayNameController.dispose();
    _passwordController.dispose();
    _confirmController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    await widget.authState.register(
      username: _usernameController.text.trim(),
      email: _emailController.text.trim(),
      password: _passwordController.text,
      passwordConfirmation: _confirmController.text,
      displayName: _displayNameController.text.trim(),
    );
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
                    child: Form(
                      key: _formKey,
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Row(
                            children: [
                              IconButton(
                                onPressed: widget.onBack,
                                icon: const Icon(Icons.arrow_back_rounded),
                              ),
                              Text(
                                'Create Account',
                                style: Theme.of(context).textTheme.titleLarge,
                              ),
                            ],
                          ),
                          const SizedBox(height: 16),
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
                                style: const TextStyle(color: WpColors.danger),
                              ),
                            ),
                            const SizedBox(height: 16),
                          ],
                          TextFormField(
                            key: const Key('register_username'),
                            controller: _usernameController,
                            decoration: const InputDecoration(labelText: 'Username'),
                            validator: (v) =>
                                (v == null || v.trim().length < 3) ? 'Min 3 characters' : null,
                          ),
                          const SizedBox(height: 12),
                          TextFormField(
                            key: const Key('register_email'),
                            controller: _emailController,
                            keyboardType: TextInputType.emailAddress,
                            decoration: const InputDecoration(labelText: 'Email'),
                            validator: (v) =>
                                (v == null || !v.contains('@')) ? 'Enter a valid email' : null,
                          ),
                          const SizedBox(height: 12),
                          TextFormField(
                            key: const Key('register_display_name'),
                            controller: _displayNameController,
                            decoration: const InputDecoration(labelText: 'Display Name (optional)'),
                          ),
                          const SizedBox(height: 12),
                          TextFormField(
                            key: const Key('register_password'),
                            controller: _passwordController,
                            obscureText: true,
                            decoration: const InputDecoration(labelText: 'Password'),
                            validator: (v) =>
                                (v == null || v.length < 8) ? 'Min 8 characters' : null,
                          ),
                          const SizedBox(height: 12),
                          TextFormField(
                            key: const Key('register_confirm'),
                            controller: _confirmController,
                            obscureText: true,
                            decoration: const InputDecoration(labelText: 'Confirm Password'),
                            validator: (v) => v != _passwordController.text
                                ? 'Passwords do not match'
                                : null,
                          ),
                          const SizedBox(height: 20),
                          GlassButton(
                            key: const Key('register_submit'),
                            label: 'Register',
                            isLoading: auth.isLoading,
                            onPressed: _submit,
                          ),
                          const SizedBox(height: 12),
                          TextButton(
                            onPressed: widget.onSwitchToLogin,
                            child: const Text('Already have an account? Sign In'),
                          ),
                        ],
                      ),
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
