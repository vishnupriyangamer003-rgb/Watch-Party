import 'package:flutter/material.dart';

import 'screens/dashboard_shell.dart';
import 'screens/landing_screen.dart';
import 'state/auth_state.dart';
import 'state/server_config_state.dart';
import 'theme/wp_theme.dart';

void main() {
  runApp(WatchPartyApp());
}

class WatchPartyApp extends StatefulWidget {
  WatchPartyApp({super.key, AuthState? authState})
      : authState = authState ?? AuthState();

  final AuthState authState;

  @override
  State<WatchPartyApp> createState() => _WatchPartyAppState();
}

class _WatchPartyAppState extends State<WatchPartyApp> {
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

              return LandingScreen(
                authState: widget.authState,
                serverConfig: _serverConfig,
              );
            },
          ),
        );
      },
    );
  }
}
