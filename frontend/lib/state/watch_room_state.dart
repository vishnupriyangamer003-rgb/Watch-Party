import 'package:flutter/foundation.dart';

import '../services/api_client.dart';
import 'auth_state.dart';

class PlaybackStateModel {
  PlaybackStateModel({
    required this.roomId,
    required this.isPlaying,
    required this.positionSeconds,
    required this.currentPositionSeconds,
    required this.playbackRate,
    required this.version,
    this.videoId,
    this.youtubeId,
  });

  final int roomId;
  final int? videoId;
  final String? youtubeId;
  final bool isPlaying;
  final double positionSeconds;
  final double currentPositionSeconds;
  final double playbackRate;
  final int version;

  factory PlaybackStateModel.fromJson(Map<String, dynamic> json) {
    return PlaybackStateModel(
      roomId: (json['room_id'] as num).toInt(),
      videoId: (json['video_id'] as num?)?.toInt(),
      youtubeId: json['youtube_id'] as String?,
      isPlaying: (json['is_playing'] as bool?) ?? false,
      positionSeconds: (json['position_seconds'] as num?)?.toDouble() ?? 0.0,
      currentPositionSeconds:
          (json['current_position_seconds'] as num?)?.toDouble() ?? 0.0,
      playbackRate: (json['playback_rate'] as num?)?.toDouble() ?? 1.0,
      version: (json['version'] as num?)?.toInt() ?? 1,
    );
  }
}

class WatchRoomState extends ChangeNotifier {
  WatchRoomState(this.auth);

  final AuthState auth;

  PlaybackStateModel? playback;
  bool isLoading = false;
  String? errorMessage;

  Future<void> loadPlayback(int roomId) async {
    await _run(() async {
      final data = await auth.api.request(
        method: 'GET',
        path: '/api/rooms/$roomId/playback',
        token: auth.token,
      );
      playback = PlaybackStateModel.fromJson(
        data['playback'] as Map<String, dynamic>,
      );
    });
  }

  Future<void> sendCommand(
    int roomId,
    String command, {
    double? positionSeconds,
    double? playbackRate,
    String? youtubeId,
  }) async {
    await _run(() async {
      final data = await auth.api.request(
        method: 'POST',
        path: '/api/rooms/$roomId/playback/command',
        token: auth.token,
        body: {
          'command': command,
          if (positionSeconds != null) 'position_seconds': positionSeconds,
          if (playbackRate != null) 'playback_rate': playbackRate,
          if (youtubeId != null) 'youtube_id': youtubeId,
          if (playback != null) 'expected_version': playback!.version,
        },
      );
      playback = PlaybackStateModel.fromJson(
        data['playback'] as Map<String, dynamic>,
      );
    });
  }

  Future<void> heartbeat(int roomId) async {
    try {
      final data = await auth.api.request(
        method: 'POST',
        path: '/api/rooms/$roomId/playback/heartbeat',
        token: auth.token,
      );
      if (playback != null) {
        playback = PlaybackStateModel(
          roomId: playback!.roomId,
          videoId: playback!.videoId,
          youtubeId: playback!.youtubeId,
          isPlaying: (data['is_playing'] as bool?) ?? playback!.isPlaying,
          positionSeconds: playback!.positionSeconds,
          currentPositionSeconds:
              (data['current_position_seconds'] as num?)?.toDouble() ??
                  playback!.currentPositionSeconds,
          playbackRate:
              (data['playback_rate'] as num?)?.toDouble() ?? playback!.playbackRate,
          version: (data['version'] as num?)?.toInt() ?? playback!.version,
        );
        notifyListeners();
      }
    } catch (_) {
      // Heartbeat failures are non-fatal.
    }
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
