import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../services/api_client.dart';

enum ServerMode { local, live, custom }

class ServerConfigState extends ChangeNotifier {
  ServerConfigState(this.api);

  final ApiClient api;

  static const String defaultLocalUrl = String.fromEnvironment(
    'LOCAL_API_BASE_URL',
    defaultValue: 'http://10.0.2.2/Watch-Party/backend%20-%20live',
  );

  static const String defaultLiveUrl = String.fromEnvironment(
    'LIVE_API_BASE_URL',
    defaultValue: '',
  );

  static const String _prefMode = 'wp_server_mode';
  static const String _prefLocal = 'wp_server_local_url';
  static const String _prefLive = 'wp_server_live_url';
  static const String _prefCustom = 'wp_server_custom_url';

  ServerMode mode = defaultLiveUrl.isNotEmpty ? ServerMode.live : ServerMode.local;
  String localUrl = defaultLocalUrl;
  String liveUrl = defaultLiveUrl;
  String customUrl = '';

  bool isTesting = false;
  bool? isConnected;
  String? statusMessage;

  String get activeUrl => switch (mode) {
        ServerMode.local => localUrl,
        ServerMode.live => liveUrl.isNotEmpty ? liveUrl : api.baseUrl,
        ServerMode.custom => customUrl.isNotEmpty ? customUrl : api.baseUrl,
      };

  Future<void> load() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final savedMode = prefs.getString(_prefMode);
      if (savedMode == 'local') mode = ServerMode.local;
      if (savedMode == 'live') mode = ServerMode.live;
      if (savedMode == 'custom') mode = ServerMode.custom;

      final savedLocal = prefs.getString(_prefLocal);
      if (savedLocal != null && savedLocal.isNotEmpty) localUrl = savedLocal;

      final savedLive = prefs.getString(_prefLive);
      if (savedLive != null && savedLive.isNotEmpty) liveUrl = savedLive;

      final savedCustom = prefs.getString(_prefCustom);
      if (savedCustom != null && savedCustom.isNotEmpty) customUrl = savedCustom;

      _applyActiveUrl();
      notifyListeners();
    } catch (_) {
      // Ignore in widget tests where SharedPreferences channel isn't mocked.
    }
  }

  Future<void> setMode(ServerMode next) async {
    mode = next;
    isConnected = null;
    statusMessage = null;
    _applyActiveUrl();
    notifyListeners();
    await _save();
  }

  Future<void> updateActiveUrl(String url) async {
    final normalized = url.trim().replaceAll(RegExp(r'/+$'), '');
    switch (mode) {
      case ServerMode.local:
        localUrl = normalized;
      case ServerMode.live:
        liveUrl = normalized;
      case ServerMode.custom:
        customUrl = normalized;
    }
    _applyActiveUrl();
    notifyListeners();
    await _save();
  }

  Future<void> testConnection() async {
    final target = activeUrl.trim().replaceAll(RegExp(r'/+$'), '');
    if (target.isEmpty) {
      isConnected = false;
      statusMessage = 'Enter a server URL first.';
      notifyListeners();
      return;
    }

    isTesting = true;
    statusMessage = 'Testing connection...';
    notifyListeners();

    final client = HttpClient()..connectionTimeout = const Duration(seconds: 6);
    try {
      final req = await client.getUrl(Uri.parse('$target/health/live'));
      final resp = await req.close();
      await resp.drain<void>();
      isConnected = resp.statusCode < 500;
      statusMessage = isConnected!
          ? 'Connected (${resp.statusCode})'
          : 'Server error (${resp.statusCode})';
    } catch (e) {
      isConnected = false;
      statusMessage = 'Unreachable: $e';
    } finally {
      client.close(force: true);
      isTesting = false;
      notifyListeners();
    }
  }

  void _applyActiveUrl() {
    if (activeUrl.isNotEmpty) {
      api.baseUrl = activeUrl;
    }
  }

  Future<void> _save() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_prefMode, mode.name);
      await prefs.setString(_prefLocal, localUrl);
      await prefs.setString(_prefLive, liveUrl);
      await prefs.setString(_prefCustom, customUrl);
    } catch (_) {
      // Ignore in widget tests.
    }
  }
}
