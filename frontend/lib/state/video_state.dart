import 'package:flutter/foundation.dart';

import '../services/api_client.dart';
import 'auth_state.dart';

class VideoItem {
  VideoItem({
    required this.id,
    required this.title,
    required this.uploadStatus,
    required this.processingStatus,
    this.originalFilename,
    this.originalSizeBytes,
  });

  final int id;
  final String title;
  final String uploadStatus;
  final String processingStatus;
  final String? originalFilename;
  final int? originalSizeBytes;

  factory VideoItem.fromJson(Map<String, dynamic> json) {
    return VideoItem(
      id: (json['id'] as num).toInt(),
      title: json['title'] as String,
      uploadStatus: (json['upload_status'] as String?) ?? 'none',
      processingStatus: (json['processing_status'] as String?) ?? 'none',
      originalFilename: json['original_filename'] as String?,
      originalSizeBytes: (json['original_size_bytes'] as num?)?.toInt(),
    );
  }
}

class VideoState extends ChangeNotifier {
  VideoState(this.auth);

  final AuthState auth;

  List<VideoItem> videos = [];
  bool isLoading = false;
  bool isUploading = false;
  String? errorMessage;
  String? statusNotice;

  Future<void> loadVideos(int roomId) async {
    await _run(() async {
      final data = await auth.api.request(
        method: 'GET',
        path: '/api/rooms/$roomId/videos',
        token: auth.token,
      );
      videos = (data['videos'] as List<dynamic>? ?? [])
          .map((e) => VideoItem.fromJson(e as Map<String, dynamic>))
          .toList();
    });
  }

  Future<Map<String, dynamic>?> uploadVideoFile({
    required int roomId,
    required String filename,
    List<int>? bytes,
    String? filePath,
    String? title,
    bool autoPlay = true,
    DateTime? scheduledStartAt,
  }) async {
    isUploading = true;
    errorMessage = null;
    statusNotice = null;
    notifyListeners();

    Map<String, dynamic>? result;
    try {
      result = await auth.api.uploadMultipart(
        path: '/api/rooms/$roomId/videos/upload',
        fieldName: 'video',
        filename: filename,
        bytes: bytes,
        filePath: filePath,
        token: auth.token,
        fields: {
          if (title != null && title.trim().isNotEmpty) 'title': title.trim(),
          'auto_play': autoPlay ? '1' : '0',
          if (scheduledStartAt != null)
            'scheduled_start_at': scheduledStartAt.toUtc().toIso8601String(),
        },
      );
      statusNotice = scheduledStartAt != null
          ? 'Video uploaded & scheduled!'
          : 'Video uploaded & streaming to room!';
      await loadVideos(roomId);
      return result;
    } on ApiException catch (e) {
      errorMessage = e.message;
      return null;
    } catch (e) {
      errorMessage = 'Upload error: $e';
      return null;
    } finally {
      isUploading = false;
      notifyListeners();
    }
  }

  Future<bool> initUpload({
    required int roomId,
    required String title,
    required String filename,
    required String mimeType,
    required int sizeBytes,
  }) async {
    final ok = await _run(() async {
      await auth.api.request(
        method: 'POST',
        path: '/api/rooms/$roomId/videos/upload/init',
        token: auth.token,
        body: {
          'title': title,
          'filename': filename,
          'mime_type': mimeType,
          'size_bytes': sizeBytes,
        },
      );
    });
    if (ok) {
      await loadVideos(roomId);
    }
    return ok;
  }

  Future<bool> triggerCompression(int roomId, int videoId, {bool retry = false}) async {
    final ok = await _run(() async {
      await auth.api.request(
        method: 'POST',
        path: retry
            ? '/api/rooms/$roomId/videos/$videoId/compress/retry'
            : '/api/rooms/$roomId/videos/$videoId/compress',
        token: auth.token,
      );
    });
    if (ok) {
      await loadVideos(roomId);
    }
    return ok;
  }

  Future<bool> deleteVideo(int roomId, int videoId) async {
    statusNotice = null;
    final ok = await _run(() async {
      await auth.api.request(
        method: 'DELETE',
        path: '/api/rooms/$roomId/videos/$videoId',
        token: auth.token,
      );
      statusNotice = 'Deletion pending verification.';
    });
    if (ok) {
      await loadVideos(roomId);
    }
    return ok;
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
