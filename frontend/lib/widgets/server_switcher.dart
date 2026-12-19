import 'package:flutter/material.dart';

import '../state/server_config_state.dart';
import '../theme/wp_theme.dart';
import 'glass_widgets.dart';

class ServerSwitcher extends StatefulWidget {
  const ServerSwitcher({super.key, required this.serverConfig});

  final ServerConfigState serverConfig;

  @override
  State<ServerSwitcher> createState() => _ServerSwitcherState();
}

class _ServerSwitcherState extends State<ServerSwitcher> {
  late final TextEditingController _urlController;

  @override
  void initState() {
    super.initState();
    _urlController = TextEditingController(text: widget.serverConfig.activeUrl);
    widget.serverConfig.addListener(_syncController);
  }

  @override
  void dispose() {
    widget.serverConfig.removeListener(_syncController);
    _urlController.dispose();
    super.dispose();
  }

  void _syncController() {
    final active = widget.serverConfig.activeUrl;
    if (_urlController.text != active) {
      _urlController.text = active;
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: widget.serverConfig,
      builder: (context, _) {
        final cfg = widget.serverConfig;
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            SegmentedButton<ServerMode>(
              key: const Key('server_mode_selector'),
              segments: const [
                ButtonSegment<ServerMode>(
                  value: ServerMode.local,
                  label: Text('Local'),
                  icon: Icon(Icons.computer_rounded, size: 16),
                ),
                ButtonSegment<ServerMode>(
                  value: ServerMode.live,
                  label: Text('Live'),
                  icon: Icon(Icons.public_rounded, size: 16),
                ),
                ButtonSegment<ServerMode>(
                  value: ServerMode.custom,
                  label: Text('Custom'),
                  icon: Icon(Icons.tune_rounded, size: 16),
                ),
              ],
              selected: {cfg.mode},
              onSelectionChanged: (selected) {
                cfg.setMode(selected.first);
              },
            ),
            const SizedBox(height: 10),
            Row(
              children: [
                Expanded(
                  child: TextField(
                    key: const Key('server_url_input'),
                    controller: _urlController,
                    decoration: InputDecoration(
                      labelText: switch (cfg.mode) {
                        ServerMode.local => 'Local Server URL (XAMPP / LAN)',
                        ServerMode.live => 'Live Server URL',
                        ServerMode.custom => 'Custom Server URL',
                      },
                      hintText: cfg.mode == ServerMode.local
                          ? 'http://10.0.2.2/Watch-Party/backend%20-%20live'
                          : 'https://your-live-domain.com',
                    ),
                    onChanged: cfg.updateActiveUrl,
                  ),
                ),
                const SizedBox(width: 8),
                GlassButton(
                  key: const Key('test_server_btn'),
                  label: 'Test',
                  isPrimary: false,
                  isLoading: cfg.isTesting,
                  onPressed: cfg.testConnection,
                ),
              ],
            ),
            if (cfg.statusMessage != null) ...[
              const SizedBox(height: 6),
              Text(
                cfg.statusMessage!,
                style: TextStyle(
                  fontSize: 12,
                  color: cfg.isConnected == true
                      ? WpColors.success
                      : (cfg.isConnected == false
                          ? WpColors.danger
                          : WpColors.textMuted),
                ),
              ),
            ],
          ],
        );
      },
    );
  }
}
