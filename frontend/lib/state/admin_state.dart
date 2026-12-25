import 'package:flutter/foundation.dart';

import '../services/api_client.dart';
import 'auth_state.dart';

class AuditLogItem {
  AuditLogItem({
    required this.id,
    required this.action,
    required this.targetType,
    this.targetId,
    this.actorUsername,
  });

  final int id;
  final String action;
  final String targetType;
  final int? targetId;
  final String? actorUsername;

  factory AuditLogItem.fromJson(Map<String, dynamic> json) {
    final actor = json['actor'] as Map<String, dynamic>?;
    return AuditLogItem(
      id: (json['id'] as num).toInt(),
      action: json['action'] as String,
      targetType: json['target_type'] as String,
      targetId: (json['target_id'] as num?)?.toInt(),
      actorUsername: actor?['username'] as String?,
    );
  }
}

class AdminRoomItem {
  AdminRoomItem({
    required this.id,
    required this.name,
    required this.inviteCode,
    required this.status,
    required this.memberCount,
  });

  final int id;
  final String name;
  final String inviteCode;
  final String status;
  final int memberCount;

  factory AdminRoomItem.fromJson(Map<String, dynamic> json) {
    return AdminRoomItem(
      id: (json['id'] as num).toInt(),
      name: json['name'] as String,
      inviteCode: json['invite_code'] as String,
      status: json['status'] as String,
      memberCount: (json['member_count'] as num?)?.toInt() ?? 0,
    );
  }
}

class StorageProviderItem {
  StorageProviderItem({
    required this.provider,
    required this.isEnabled,
    required this.isPrimary,
    required this.hasCredentials,
  });

  final String provider;
  final bool isEnabled;
  final bool isPrimary;
  final bool hasCredentials;

  String get displayLabel => switch (provider) {
        'terabox' => 'TeraBox',
        'google_drive' => 'Google Drive',
        _ => provider,
      };

  factory StorageProviderItem.fromJson(Map<String, dynamic> json) {
    return StorageProviderItem(
      provider: json['provider'] as String,
      isEnabled: (json['is_enabled'] as bool?) ?? false,
      isPrimary: (json['is_primary'] as bool?) ?? false,
      hasCredentials: (json['has_credentials'] as bool?) ?? false,
    );
  }
}

class AdminState extends ChangeNotifier {
  AdminState(this.auth);

  final AuthState auth;

  Map<String, dynamic>? overview;
  List<UserModel> users = [];
  List<AdminRoomItem> rooms = [];
  List<AuditLogItem> auditLogs = [];
  List<StorageProviderItem> storageProviders = [];
  String? appMode;
  List<Map<String, dynamic>> features = [];
  bool isLoading = false;
  String? errorMessage;

  Future<void> loadAll() async {
    await _run(() async {
      final ov = await auth.api.request(
        method: 'GET',
        path: '/api/admin/overview',
        token: auth.token,
      );
      overview = ov;

      final uData = await auth.api.request(
        method: 'GET',
        path: '/api/admin/users',
        token: auth.token,
      );
      users = (uData['users'] as List<dynamic>? ?? [])
          .map((e) => UserModel.fromJson(e as Map<String, dynamic>))
          .toList();

      final rData = await auth.api.request(
        method: 'GET',
        path: '/api/admin/rooms',
        token: auth.token,
      );
      rooms = (rData['rooms'] as List<dynamic>? ?? [])
          .map((e) => AdminRoomItem.fromJson(e as Map<String, dynamic>))
          .toList();

      final aData = await auth.api.request(
        method: 'GET',
        path: '/api/admin/audit-logs',
        token: auth.token,
      );
      auditLogs = (aData['audit_logs'] as List<dynamic>? ?? [])
          .map((e) => AuditLogItem.fromJson(e as Map<String, dynamic>))
          .toList();

      final sData = await auth.api.request(
        method: 'GET',
        path: '/api/admin/storage-providers',
        token: auth.token,
      );
      storageProviders = (sData['storage_providers'] as List<dynamic>? ?? [])
          .map((e) => StorageProviderItem.fromJson(e as Map<String, dynamic>))
          .toList();

      if (auth.user?.role == 'super_admin') {
        final envData = await auth.api.request(
          method: 'GET',
          path: '/api/admin/super/environment-mode',
          token: auth.token,
        );
        appMode = envData['app_mode'] as String?;

        final featData = await auth.api.request(
          method: 'GET',
          path: '/api/admin/super/features',
          token: auth.token,
        );
        features = (featData['features'] as List<dynamic>? ?? [])
            .map((e) => e as Map<String, dynamic>)
            .toList();
      }
    });
  }

  Future<void> setEnvironmentMode(String mode, {bool confirmed = false}) async {
    await _run(() async {
      final data = await auth.api.request(
        method: 'PATCH',
        path: '/api/admin/super/environment-mode',
        token: auth.token,
        body: {'mode': mode, 'confirmed': confirmed},
      );
      appMode = data['app_mode'] as String?;
    });
  }

  Future<void> toggleFeature(String key, bool isEnabled) async {
    await _run(() async {
      await auth.api.request(
        method: 'PATCH',
        path: '/api/admin/super/features/$key',
        token: auth.token,
        body: {'is_enabled': isEnabled},
      );
    });
    await loadAll();
  }

  Future<void> toggleStorageProvider(
    String provider, {
    bool? isEnabled,
    bool? isPrimary,
  }) async {
    await _run(() async {
      await auth.api.request(
        method: 'PATCH',
        path: '/api/admin/storage-providers/$provider',
        token: auth.token,
        body: {
          if (isEnabled != null) 'is_enabled': isEnabled,
          if (isPrimary != null) 'is_primary': isPrimary,
        },
      );
    });
    await loadAll();
  }

  Future<void> closeRoom(int roomId) async {
    await _run(() async {
      await auth.api.request(
        method: 'POST',
        path: '/api/admin/rooms/$roomId/close',
        token: auth.token,
      );
    });
    await loadAll();
  }

  Future<void> _run(Future<void> Function() action) async {
    isLoading = true;
    errorMessage = null;
    notifyListeners();
    try {
      await action();
    } on ApiException catch (e) {
      errorMessage = e.message;
    } catch (e) {
      errorMessage = 'Network error: $e';
    } finally {
      isLoading = false;
      notifyListeners();
    }
  }
}
