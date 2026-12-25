import 'dart:async';

import 'package:flutter/foundation.dart';

import '../services/api_client.dart';
import 'auth_state.dart';

class ReactionGroup {
  ReactionGroup({required this.emoji, required this.count});

  final String emoji;
  final int count;

  factory ReactionGroup.fromJson(Map<String, dynamic> json) {
    return ReactionGroup(
      emoji: json['emoji'] as String,
      count: (json['count'] as num).toInt(),
    );
  }
}

class ChatMessageModel {
  ChatMessageModel({
    required this.id,
    required this.roomId,
    required this.userId,
    required this.username,
    required this.isDeleted,
    this.displayName,
    this.body,
    this.reactions = const [],
  });

  final int id;
  final int roomId;
  final int userId;
  final String username;
  final String? displayName;
  final String? body;
  final bool isDeleted;
  final List<ReactionGroup> reactions;

  factory ChatMessageModel.fromJson(Map<String, dynamic> json) {
    final user = json['user'] as Map<String, dynamic>? ?? {};
    final reactionsList = (json['reactions'] as List<dynamic>? ?? [])
        .map((e) => ReactionGroup.fromJson(e as Map<String, dynamic>))
        .toList();

    return ChatMessageModel(
      id: (json['id'] as num).toInt(),
      roomId: (json['room_id'] as num).toInt(),
      userId: (user['id'] as num?)?.toInt() ?? 0,
      username: (user['username'] as String?) ?? 'user',
      displayName: user['display_name'] as String?,
      body: json['body'] as String?,
      isDeleted: (json['is_deleted'] as bool?) ?? false,
      reactions: reactionsList,
    );
  }
}

class AppNotificationModel {
  AppNotificationModel({
    required this.id,
    required this.type,
    required this.title,
    required this.isRead,
    this.body,
    this.payload,
  });

  final int id;
  final String type;
  final String title;
  final String? body;
  final bool isRead;
  final Map<String, dynamic>? payload;

  factory AppNotificationModel.fromJson(Map<String, dynamic> json) {
    return AppNotificationModel(
      id: (json['id'] as num).toInt(),
      type: (json['type'] as String?) ?? 'info',
      title: (json['title'] as String?) ?? '',
      body: json['body'] as String?,
      isRead: (json['is_read'] as bool?) ?? false,
      payload: json['payload'] is Map<String, dynamic>
          ? json['payload'] as Map<String, dynamic>
          : null,
    );
  }
}

class ChatState extends ChangeNotifier {
  ChatState(this.auth);

  final AuthState auth;

  List<ChatMessageModel> messages = [];
  bool isLoading = false;
  String? errorMessage;
  Timer? _chatTimer;

  void startChatPolling(int roomId) {
    _chatTimer?.cancel();
    _chatTimer = Timer.periodic(const Duration(seconds: 4), (_) async {
      try {
        final data = await auth.api.request(
          method: 'GET',
          path: '/api/rooms/$roomId/chat',
          token: auth.token,
        );
        messages = (data['messages'] as List<dynamic>? ?? [])
            .map((e) => ChatMessageModel.fromJson(e as Map<String, dynamic>))
            .toList();
        notifyListeners();
      } catch (_) {}
    });
  }

  void stopChatPolling() {
    _chatTimer?.cancel();
    _chatTimer = null;
  }

  @override
  void dispose() {
    stopChatPolling();
    super.dispose();
  }

  Future<void> loadMessages(int roomId) async {
    await _run(() async {
      final data = await auth.api.request(
        method: 'GET',
        path: '/api/rooms/$roomId/chat',
        token: auth.token,
      );
      messages = (data['messages'] as List<dynamic>? ?? [])
          .map((e) => ChatMessageModel.fromJson(e as Map<String, dynamic>))
          .toList();
    });
  }

  Future<void> sendMessage(int roomId, String body) async {
    final trimmed = body.trim();
    if (trimmed.isEmpty) return;

    await _run(() async {
      final data = await auth.api.request(
        method: 'POST',
        path: '/api/rooms/$roomId/chat',
        token: auth.token,
        body: {'body': trimmed},
      );
      final msg = ChatMessageModel.fromJson(data['message'] as Map<String, dynamic>);
      messages = [...messages, msg];
    });
  }

  Future<void> deleteMessage(int roomId, int messageId) async {
    await _run(() async {
      await auth.api.request(
        method: 'DELETE',
        path: '/api/rooms/$roomId/chat/$messageId',
        token: auth.token,
      );
    });
    await loadMessages(roomId);
  }

  Future<void> toggleReaction(int roomId, int messageId, String emoji) async {
    await _run(() async {
      await auth.api.request(
        method: 'POST',
        path: '/api/rooms/$roomId/chat/$messageId/reactions',
        token: auth.token,
        body: {'emoji': emoji},
      );
    });
    await loadMessages(roomId);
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

class NotificationState extends ChangeNotifier {
  NotificationState(this.auth);

  final AuthState auth;

  List<AppNotificationModel> notifications = [];
  int unreadCount = 0;
  bool isLoading = false;

  Future<void> loadNotifications() async {
    isLoading = true;
    notifyListeners();
    try {
      final data = await auth.api.request(
        method: 'GET',
        path: '/api/notifications',
        token: auth.token,
      );
      notifications = (data['notifications'] as List<dynamic>? ?? [])
          .map((e) => AppNotificationModel.fromJson(e as Map<String, dynamic>))
          .toList();
      unreadCount = (data['unread_count'] as num?)?.toInt() ?? 0;
    } catch (_) {
      // Keep previous state on transient network error.
    } finally {
      isLoading = false;
      notifyListeners();
    }
  }

  Future<void> markRead(int id) async {
    try {
      await auth.api.request(
        method: 'POST',
        path: '/api/notifications/$id/read',
        token: auth.token,
      );
      await loadNotifications();
    } catch (_) {}
  }

  Future<void> markAllRead() async {
    try {
      await auth.api.request(
        method: 'POST',
        path: '/api/notifications/read-all',
        token: auth.token,
      );
      await loadNotifications();
    } catch (_) {}
  }
}
