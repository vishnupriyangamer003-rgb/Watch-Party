import 'package:flutter/material.dart';

import 'screens/dashboard_shell.dart';
import 'screens/landing_screen.dart';
import 'screens/login_screen.dart';
import 'screens/register_screen.dart';
import 'state/auth_state.dart';
import 'state/server_config_state.dart';
import 'theme/wp_theme.dart';

void main() {
  runApp(WatchPartyApp());
}

enum _AuthView { landing, login, register }

class WatchPartyApp extends StatefulWidget {
  WatchPartyApp({super.key, AuthState? authState})
      : authState = authState ?? AuthState();

  final AuthState authState;

  @override
  State<WatchPartyApp> createState() => _WatchPartyAppState();
}

class _WatchPartyAppState extends State<WatchPartyApp> {
  _AuthView _view = _AuthView.landing;
  late final ServerConfigState _serverConfig;

  @override
  void initState() {
    super.initState();
    _serverConfig = ServerConfigState(widget.authState.api);
    _serverConfig.load();
  }

  @override
  void dispose() {
    _serverConfig.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<ThemeMode>(
      valueListenable: wpThemeMode,
      builder: (context, mode, _) {
        return MaterialApp(
          title: 'Watch Party',
          debugShowCheckedModeBanner: false,
          theme: WpTheme.light,
          darkTheme: WpTheme.dark,
          themeMode: mode,
          home: ListenableBuilder(
        listenable: widget.authState,
        builder: (context, _) {
          if (widget.authState.isAuthenticated) {
            return DashboardShell(
              authState: widget.authState,
              serverConfig: _serverConfig,
            );
          }

          return switch (_view) {
            _AuthView.landing => LandingScreen(
                authState: widget.authState,
                serverConfig: _serverConfig,
                onLoginTap: () => setState(() => _view = _AuthView.login),
                onRegisterTap: () => setState(() => _view = _AuthView.register),
              ),
            _AuthView.login => LoginScreen(
                authState: widget.authState,
                onBack: () => setState(() => _view = _AuthView.landing),
                onSwitchToRegister: () => setState(() => _view = _AuthView.register),
              ),
            _AuthView.register => RegisterScreen(
                authState: widget.authState,
                onBack: () => setState(() => _view = _AuthView.landing),
                onSwitchToLogin: () => setState(() => _view = _AuthView.login),
              ),
          };
        },
      ),
        );
      },
    );
  }
}
