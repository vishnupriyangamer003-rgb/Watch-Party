import 'package:flutter/foundation.dart';

import '../services/api_client.dart';
import 'auth_state.dart';

class FriendRequestItem {
  FriendRequestItem({
    required this.id,
    required this.status,
    required this.user,
  });

  final int id;
  final String status;
  final UserModel user;
}

class RoomSummary {
  RoomSummary({
    required this.id,
    required this.ownerId,
    required this.name,
    required this.inviteCode,
    required this.hasPassword,
    required this.maxMembers,
    required this.memberCount,
    required this.status,
  });

  final int id;
  final int ownerId;
  final String name;
  final String inviteCode;
  final bool hasPassword;
  final int maxMembers;
  final int memberCount;
  final String status;

  factory RoomSummary.fromJson(Map<String, dynamic> json) {
    return RoomSummary(
      id: (json['id'] as num).toInt(),
      ownerId: (json['owner_id'] as num).toInt(),
      name: json['name'] as String,
      inviteCode: json['invite_code'] as String,
      hasPassword: (json['has_password'] as bool?) ?? false,
      maxMembers: (json['max_members'] as num?)?.toInt() ?? 10,
      memberCount: (json['member_count'] as num?)?.toInt() ?? 1,
      status: (json['status'] as String?) ?? 'active',
    );
  }
}

class RoomMemberModel {
  RoomMemberModel({
    required this.userId,
    required this.username,
    required this.role,
    required this.isOnline,
    this.displayName,
  });

  final int userId;
  final String username;
  final String role;
  final bool isOnline;
  final String? displayName;

  factory RoomMemberModel.fromJson(Map<String, dynamic> json) {
    return RoomMemberModel(
      userId: (json['user_id'] as num).toInt(),
      username: json['username'] as String,
      role: json['role'] as String,
      isOnline: (json['is_online'] as bool?) ?? false,
      displayName: json['display_name'] as String?,
    );
  }
}

class RoomInvitationItem {
  RoomInvitationItem({
    required this.id,
    required this.token,
    required this.roomName,
    required this.inviterUsername,
  });

  final int id;
  final String token;
  final String roomName;
  final String inviterUsername;

  factory RoomInvitationItem.fromJson(Map<String, dynamic> json) {
    final room = json['room'] as Map<String, dynamic>? ?? {};
    final inviter = json['inviter'] as Map<String, dynamic>? ?? {};
    return RoomInvitationItem(
      id: (json['id'] as num).toInt(),
      token: json['token'] as String,
      roomName: (room['name'] as String?) ?? 'Watch Room',
      inviterUsername: (inviter['username'] as String?) ?? 'Host',
    );
  }
}

class SocialState extends ChangeNotifier {
  SocialState(this.auth);

  final AuthState auth;

  List<UserModel> friends = [];
  List<FriendRequestItem> incomingRequests = [];
  List<UserModel> searchResults = [];
  List<RoomSummary> rooms = [];
  List<RoomInvitationItem> invitations = [];

  RoomSummary? activeRoom;
  String? activeRoomRole;
  List<RoomMemberModel> activeRoomMembers = [];

  bool isLoading = false;
  String? errorMessage;

  Future<void> loadFriendsAndRequests() async {
    await _run(() async {
      final fData = await auth.api.request(
        method: 'GET',
        path: '/api/friends',
        token: auth.token,
      );
      friends = (fData['friends'] as List<dynamic>? ?? [])
          .map((e) => UserModel.fromJson(e as Map<String, dynamic>))
          .toList();

      final rData = await auth.api.request(
        method: 'GET',
        path: '/api/friends/requests',
        token: auth.token,
      );
      incomingRequests = (rData['incoming'] as List<dynamic>? ?? []).map((e) {
        final m = e as Map<String, dynamic>;
        return FriendRequestItem(
          id: (m['id'] as num).toInt(),
          status: m['status'] as String,
          user: UserModel.fromJson(m['sender'] as Map<String, dynamic>),
        );
      }).toList();
    });
  }

  Future<void> searchUsers(String query) async {
    if (query.trim().length < 2) {
      searchResults = [];
      notifyListeners();
      return;
    }
    await _run(() async {
      final data = await auth.api.request(
        method: 'GET',
        path: '/api/users/search?q=${Uri.encodeQueryComponent(query.trim())}',
        token: auth.token,
      );
      searchResults = (data['users'] as List<dynamic>? ?? [])
          .map((e) => UserModel.fromJson(e as Map<String, dynamic>))
          .toList();
    });
  }

  Future<bool> sendFriendRequest(int receiverId) async {
    return _run(() async {
      await auth.api.request(
        method: 'POST',
        path: '/api/friends/requests',
        token: auth.token,
        body: {'receiver_id': receiverId},
      );
    });
  }

  Future<void> respondFriendRequest(int requestId, {required bool accept}) async {
    await _run(() async {
      await auth.api.request(
        method: 'POST',
        path: '/api/friends/requests/$requestId/${accept ? 'accept' : 'reject'}',
        token: auth.token,
      );
    });
    await loadFriendsAndRequests();
  }

  Future<void> blockUser(int userId) async {
    await _run(() async {
      await auth.api.request(
        method: 'POST',
        path: '/api/friends/blocks',
        token: auth.token,
        body: {'user_id': userId},
      );
    });
    await loadFriendsAndRequests();
  }

  Future<void> loadRoomsAndInvitations() async {
    await _run(() async {
      final rData = await auth.api.request(
        method: 'GET',
        path: '/api/rooms',
        token: auth.token,
      );
      rooms = (rData['rooms'] as List<dynamic>? ?? [])
          .map((e) => RoomSummary.fromJson(e as Map<String, dynamic>))
          .toList();

      final iData = await auth.api.request(
        method: 'GET',
        path: '/api/rooms/invitations/mine',
        token: auth.token,
      );
      invitations = (iData['invitations'] as List<dynamic>? ?? [])
          .map((e) => RoomInvitationItem.fromJson(e as Map<String, dynamic>))
          .toList();
    });
  }

  Future<RoomSummary?> createRoom({
    required String name,
    String? password,
    int maxMembers = 10,
  }) async {
    RoomSummary? created;
    await _run(() async {
      final data = await auth.api.request(
        method: 'POST',
        path: '/api/rooms',
        token: auth.token,
        body: {
          'name': name,
          if (password != null && password.isNotEmpty) 'password': password,
          'max_members': maxMembers,
        },
      );
      created = RoomSummary.fromJson(data['room'] as Map<String, dynamic>);
    });
    if (created != null) {
      await loadRoomsAndInvitations();
    }
    return created;
  }

  Future<RoomSummary?> joinRoom({required String inviteCode, String? password}) async {
    RoomSummary? joined;
    await _run(() async {
      final data = await auth.api.request(
        method: 'POST',
        path: '/api/rooms/join',
        token: auth.token,
        body: {
          'invite_code': inviteCode.trim().toUpperCase(),
          if (password != null && password.isNotEmpty) 'password': password,
        },
      );
      joined = RoomSummary.fromJson(data['room'] as Map<String, dynamic>);
    });
    if (joined != null) {
      await loadRoomsAndInvitations();
    }
    return joined;
  }

  Future<void> loadRoomDetails(int roomId) async {
    await _run(() async {
      final data = await auth.api.request(
        method: 'GET',
        path: '/api/rooms/$roomId',
        token: auth.token,
      );
      activeRoom = RoomSummary.fromJson(data['room'] as Map<String, dynamic>);
      activeRoomRole = data['my_role'] as String?;
      activeRoomMembers = (data['members'] as List<dynamic>? ?? [])
          .map((e) => RoomMemberModel.fromJson(e as Map<String, dynamic>))
          .toList();
    });
  }

  Future<void> respondInvitation(String token, {required bool accept}) async {
    await _run(() async {
      await auth.api.request(
        method: 'POST',
        path: '/api/rooms/invitations/$token/${accept ? 'accept' : 'decline'}',
        token: auth.token,
      );
    });
    await loadRoomsAndInvitations();
  }

  Future<void> moderateMember(int roomId, int userId, String action) async {
    await _run(() async {
      await auth.api.request(
        method: 'POST',
        path: '/api/rooms/$roomId/members/$userId/$action',
        token: auth.token,
      );
    });
    await loadRoomDetails(roomId);
  }

  Future<void> updateMemberRole(int roomId, int userId, String role) async {
    await _run(() async {
      await auth.api.request(
        method: 'PATCH',
        path: '/api/rooms/$roomId/members/$userId/role',
        token: auth.token,
        body: {'role': role},
      );
    });
    await loadRoomDetails(roomId);
  }

  Future<bool> _run(Future<void> Function() action) async {
    isLoading = true;
    errorMessage = null;
    notifyListeners();
    try {
      await action();
      return true;
    } on ApiException catch (e) {
      errorMessage = e.message;
      return false;
    } catch (e) {
      errorMessage = 'Network error: $e';
      return false;
    } finally {
      isLoading = false;
      notifyListeners();
    }
  }
}
