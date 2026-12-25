import 'dart:async';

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
    this.rotationDegrees = 0,
    this.videoId,
    this.youtubeId,
    this.scheduledVideoId,
    this.scheduledStartAt,
  });

  final int roomId;
  final int? videoId;
  final String? youtubeId;
  final bool isPlaying;
  final double positionSeconds;
  final double currentPositionSeconds;
  final double playbackRate;
  final int rotationDegrees;
  final int version;
  final int? scheduledVideoId;
  final DateTime? scheduledStartAt;

  factory PlaybackStateModel.fromJson(Map<String, dynamic> json) {
    final schedRaw = json['scheduled_start_at'] as String?;
    return PlaybackStateModel(
      roomId: (json['room_id'] as num).toInt(),
      videoId: (json['video_id'] as num?)?.toInt(),
      youtubeId: json['youtube_id'] as String?,
      isPlaying: (json['is_playing'] as bool?) ?? false,
      positionSeconds: (json['position_seconds'] as num?)?.toDouble() ?? 0.0,
      currentPositionSeconds:
          (json['current_position_seconds'] as num?)?.toDouble() ?? 0.0,
      playbackRate: (json['playback_rate'] as num?)?.toDouble() ?? 1.0,
      rotationDegrees: (json['rotation_degrees'] as num?)?.toInt() ?? 0,
      version: (json['version'] as num?)?.toInt() ?? 1,
      scheduledVideoId: (json['scheduled_video_id'] as num?)?.toInt(),
      scheduledStartAt: schedRaw != null ? DateTime.tryParse(schedRaw) : null,
    );
  }
}

class WatchRoomState extends ChangeNotifier {
  WatchRoomState(this.auth);

  final AuthState auth;

  PlaybackStateModel? playback;
  bool isLoading = false;
  bool _isHeartbeatInFlight = false;
  bool _pollingActive = false;
  String? errorMessage;
  Timer? _syncTimer;

  void startSyncPolling(int roomId) {
    _pollingActive = true;
    _scheduleNextHeartbeat(roomId);
  }

  void _scheduleNextHeartbeat(int roomId) {
    _syncTimer?.cancel();
    if (!_pollingActive) return;
    final isPlaying = playback?.isPlaying ?? false;
    final delay = Duration(seconds: isPlaying ? 2 : 5);
    _syncTimer = Timer(delay, () async {
      await heartbeat(roomId);
      _scheduleNextHeartbeat(roomId);
    });
  }

  void stopSyncPolling() {
    _pollingActive = false;
    _syncTimer?.cancel();
    _syncTimer = null;
  }

  void applyPlaybackJson(Map<String, dynamic> json) {
    playback = PlaybackStateModel.fromJson(json);
    notifyListeners();
  }

  @override
  void dispose() {
    stopSyncPolling();
    super.dispose();
  }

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
    int? rotationDegrees,
    int? videoId,
    bool? autoPlay,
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
          if (rotationDegrees != null) 'rotation_degrees': rotationDegrees,
          if (videoId != null) 'video_id': videoId,
          if (autoPlay != null) 'auto_play': autoPlay,
          if (playback != null) 'expected_version': playback!.version,
        },
      );
      playback = PlaybackStateModel.fromJson(
        data['playback'] as Map<String, dynamic>,
      );
    });
  }

  Future<void> heartbeat(int roomId) async {
    if (_isHeartbeatInFlight) return;
    _isHeartbeatInFlight = true;
    final sw = Stopwatch()..start();
    try {
      final data = await auth.api.request(
        method: 'POST',
        path: '/api/rooms/$roomId/playback/heartbeat',
        token: auth.token,
      );
      sw.stop();
      if (playback != null) {
        final schedRaw = data['scheduled_start_at'] as String?;
        final isPlaying = (data['is_playing'] as bool?) ?? playback!.isPlaying;
        final rate = (data['playback_rate'] as num?)?.toDouble() ?? playback!.playbackRate;
        final rawPos = (data['current_position_seconds'] as num?)?.toDouble() ??
            playback!.currentPositionSeconds;
        final latencyComp = isPlaying ? (sw.elapsedMilliseconds / 2000.0) * rate : 0.0;
        playback = PlaybackStateModel(
          roomId: playback!.roomId,
          videoId: data.containsKey('video_id')
              ? (data['video_id'] as num?)?.toInt()
              : playback!.videoId,
          youtubeId: playback!.youtubeId,
          isPlaying: isPlaying,
          positionSeconds: playback!.positionSeconds,
          currentPositionSeconds: rawPos + latencyComp,
          playbackRate: rate,
          rotationDegrees:
              (data['rotation_degrees'] as num?)?.toInt() ?? playback!.rotationDegrees,
          version: (data['version'] as num?)?.toInt() ?? playback!.version,
          scheduledVideoId: (data['scheduled_video_id'] as num?)?.toInt(),
          scheduledStartAt: schedRaw != null ? DateTime.tryParse(schedRaw) : null,
        );
        notifyListeners();
      }
    } catch (_) {
      // Heartbeat failures are non-fatal.
    } finally {
      _isHeartbeatInFlight = false;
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
