import 'package:flutter/foundation.dart';

import '../services/api_client.dart';

class UserModel {
  UserModel({
    required this.id,
    required this.username,
    required this.email,
    required this.role,
    required this.isOnline,
    this.firstName,
    this.lastName,
    this.displayName,
    this.bio,
    this.hasAvatar = false,
  });

  final int id;
  final String username;
  final String email;
  final String role;
  final bool isOnline;
  final String? firstName;
  final String? lastName;
  final String? displayName;
  final String? bio;
  final bool hasAvatar;

  factory UserModel.fromJson(Map<String, dynamic> json) {
    final profile = json['profile'] as Map<String, dynamic>?;
    return UserModel(
      id: (json['id'] as num).toInt(),
      username: json['username'] as String,
      email: json['email'] as String,
      role: (json['role'] as String?) ?? 'member',
      isOnline: (json['is_online'] as bool?) ?? false,
      firstName: json['first_name'] as String?,
      lastName: json['last_name'] as String?,
      displayName: profile?['display_name'] as String?,
      bio: profile?['bio'] as String?,
      hasAvatar: (profile?['has_avatar'] as bool?) ?? false,
    );
  }
}

enum QuickEnterStatus { authenticated, pinMismatch, error }

class QuickEnterResult {
  const QuickEnterResult({
    required this.status,
    this.message,
    this.suggestedUsername,
  });

  final QuickEnterStatus status;
  final String? message;
  final String? suggestedUsername;
}

class AuthState extends ChangeNotifier {
  AuthState({ApiClient? apiClient}) : api = apiClient ?? ApiClient();

  final ApiClient api;

  UserModel? user;
  String? token;
  bool isLoading = false;
  String? errorMessage;

  bool get isAuthenticated => token != null && user != null;

  Future<QuickEnterResult> quickEnter({
    required String username,
    required String pin,
  }) async {
    isLoading = true;
    errorMessage = null;
    notifyListeners();
    try {
      final data = await api.request(
        method: 'POST',
        path: '/api/accounts/quick-enter',
        body: {
          'username': username.trim(),
          'pin': pin.trim(),
        },
      );
      token = data['token'] as String;
      user = UserModel.fromJson(data['user'] as Map<String, dynamic>);
      return const QuickEnterResult(status: QuickEnterStatus.authenticated);
    } on ApiException catch (e) {
      if (e.statusCode == 409 || e.data?['code'] == 'pin_mismatch') {
        return QuickEnterResult(
          status: QuickEnterStatus.pinMismatch,
          message: e.message,
          suggestedUsername: e.data?['suggested_username'] as String?,
        );
      }
      errorMessage = e.message;
      return QuickEnterResult(status: QuickEnterStatus.error, message: e.message);
    } catch (e) {
      errorMessage = 'Network error: $e';
      return QuickEnterResult(status: QuickEnterStatus.error, message: errorMessage);
    } finally {
      isLoading = false;
      notifyListeners();
    }
  }

  Future<bool> login({required String email, required String password}) async {
    return _run(() async {
      final data = await api.request(
        method: 'POST',
        path: '/api/accounts/login',
        body: {'email': email, 'password': password, 'device_name': 'flutter-app'},
      );
      token = data['token'] as String;
      user = UserModel.fromJson(data['user'] as Map<String, dynamic>);
    });
  }

  Future<bool> register({
    required String username,
    required String email,
    required String password,
    required String passwordConfirmation,
    String? displayName,
  }) async {
    return _run(() async {
      final data = await api.request(
        method: 'POST',
        path: '/api/accounts/register',
        body: {
          'username': username,
          'email': email,
          'password': password,
          'password_confirmation': passwordConfirmation,
          if (displayName != null && displayName.isNotEmpty) 'display_name': displayName,
        },
      );
      token = data['token'] as String;
      user = UserModel.fromJson(data['user'] as Map<String, dynamic>);
    });
  }

  Future<bool> updateProfile({
    String? firstName,
    String? lastName,
    String? displayName,
    String? bio,
  }) async {
    return _run(() async {
      final data = await api.request(
        method: 'PATCH',
        path: '/api/accounts/me',
        token: token,
        body: {
          'first_name': firstName,
          'last_name': lastName,
          'display_name': displayName,
          'bio': bio,
        },
      );
      user = UserModel.fromJson(data['user'] as Map<String, dynamic>);
    });
  }

  Future<bool> forgotPassword(String email) async {
    return _run(() async {
      await api.request(
        method: 'POST',
        path: '/api/accounts/password/forgot',
        body: {'email': email},
      );
    });
  }

  Future<void> logout() async {
    final currentToken = token;
    token = null;
    user = null;
    notifyListeners();

    if (currentToken != null) {
      try {
        await api.request(
          method: 'POST',
          path: '/api/accounts/logout',
          token: currentToken,
        );
      } catch (_) {
        // Local session already cleared.
      }
    }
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
