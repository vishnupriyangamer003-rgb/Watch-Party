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

class AdminState extends ChangeNotifier {
  AdminState(this.auth);

  final AuthState auth;

  Map<String, dynamic>? overview;
  List<UserModel> users = [];
  List<AdminRoomItem> rooms = [];
  List<AuditLogItem> auditLogs = [];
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
    });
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
