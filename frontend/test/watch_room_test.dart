import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:watch_party/screens/room_detail_screen.dart';
import 'package:watch_party/services/api_client.dart';
import 'package:watch_party/state/auth_state.dart';
import 'package:watch_party/state/social_state.dart';
import 'package:watch_party/state/video_state.dart';
import 'package:watch_party/state/watch_room_state.dart';
import 'package:watch_party/theme/wp_theme.dart';

void main() {
  testWidgets(
      'watch room removes youtube/compress clutter and supports admin upload & seek controls',
      (WidgetTester tester) async {
    var playback = <String, dynamic>{
      'room_id': 7,
      'video_id': null,
      'youtube_id': null,
      'is_playing': false,
      'position_seconds': 0.0,
      'current_position_seconds': 0.0,
      'playback_rate': 1.0,
      'version': 1,
    };

    final client = ApiClient(
      baseUrl: 'http://localhost:8000',
      requestFn: ({
        required String method,
        required String path,
        Map<String, dynamic>? body,
        String? token,
      }) async {
        if (method == 'POST' && path == '/api/accounts/login') {
          return {
            'token': 'tok-1',
            'user': {
              'id': 1,
              'username': 'host_u',
              'email': 'host@example.com',
              'role': 'member',
              'is_online': true,
              'profile': {'display_name': 'Host'},
            },
          };
        }
        if (method == 'GET' && path == '/api/rooms/7') {
          return {
            'room': {
              'id': 7,
              'owner_id': 1,
              'name': 'Sync Theater',
              'invite_code': 'SYNC7777',
              'has_password': false,
              'max_members': 10,
              'member_count': 1,
              'status': 'active',
            },
            'my_role': 'owner',
            'members': [
              {
                'user_id': 1,
                'username': 'host_u',
                'display_name': 'Host',
                'role': 'owner',
                'is_online': true,
              },
            ],
          };
        }
        if (method == 'GET' && path == '/api/rooms/7/videos') {
          return {'videos': []};
        }
        if (method == 'GET' && path == '/api/rooms/7/playback') {
          return {'playback': playback};
        }
        if (method == 'POST' && path == '/api/rooms/7/playback/command') {
          final cmd = body?['command'];
          final nextVer = (playback['version'] as int) + 1;
          playback = {
            ...playback,
            'version': nextVer,
            if (cmd == 'change_video') 'video_id': body?['video_id'],
            if (cmd == 'play') 'is_playing': true,
            if (cmd == 'pause') 'is_playing': false,
            if (cmd == 'seek') 'current_position_seconds': body?['position_seconds'],
          };
          return {'playback': playback};
        }
        return {};
      },
    );

    final authState = AuthState(apiClient: client);
    await authState.login(email: 'host@example.com', password: 'Secret');
    final socialState = SocialState(authState);

    await tester.pumpWidget(
      MaterialApp(
        theme: WpTheme.dark,
        home: RoomDetailScreen(socialState: socialState, roomId: 7),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Sync Theater'), findsOneWidget);
    expect(find.text('No video uploaded yet'), findsOneWidget);

    // Unwanted options removed
    expect(find.byKey(const Key('youtube_id_input')), findsNothing);
    expect(find.byKey(const Key('load_youtube_btn')), findsNothing);
    expect(find.byKey(const Key('playback_rate_btn')), findsNothing);
    expect(find.byKey(const Key('init_upload_btn')), findsNothing);

    // Admin upload & seek controls present
    expect(find.byKey(const Key('playback_seek_back_10m_btn')), findsOneWidget);
    expect(find.byKey(const Key('playback_seek_back_30s_btn')), findsOneWidget);
    expect(find.byKey(const Key('playback_seek_fwd_30s_btn')), findsOneWidget);
    expect(find.byKey(const Key('playback_seek_fwd_10m_btn')), findsOneWidget);

    // Play & Seek
    await tester.tap(find.byKey(const Key('playback_toggle_btn')));
    await tester.pumpAndSettle();
    expect(find.text('Pause'), findsOneWidget);

    await tester.tap(find.byKey(const Key('playback_seek_fwd_30s_btn')));
    await tester.pumpAndSettle();
    expect(playback['current_position_seconds'], 30.0);

    await tester.scrollUntilVisible(
      find.byKey(const Key('pick_upload_video_btn')),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.byKey(const Key('pick_upload_video_btn')), findsOneWidget);
    expect(find.byKey(const Key('schedule_timer_btn')), findsOneWidget);
  });

  testWidgets('regular room member cannot see upload or playback controls',
      (WidgetTester tester) async {
    final client = ApiClient(
      baseUrl: 'http://localhost:8000',
      requestFn: ({
        required String method,
        required String path,
        Map<String, dynamic>? body,
        String? token,
      }) async {
        if (method == 'POST' && path == '/api/accounts/login') {
          return {
            'token': 'tok-2',
            'user': {
              'id': 2,
              'username': 'viewer_u',
              'email': 'viewer@example.com',
              'role': 'member',
              'is_online': true,
              'profile': {'display_name': 'Viewer'},
            },
          };
        }
        if (method == 'GET' && path == '/api/rooms/7') {
          return {
            'room': {
              'id': 7,
              'owner_id': 1,
              'name': 'Sync Theater',
              'invite_code': 'SYNC7777',
              'has_password': false,
              'max_members': 10,
              'member_count': 2,
              'status': 'active',
            },
            'my_role': 'member',
            'members': [],
          };
        }
        if (method == 'GET' && path == '/api/rooms/7/videos') {
          return {'videos': []};
        }
        if (method == 'GET' && path == '/api/rooms/7/playback') {
          return {
            'playback': {
              'room_id': 7,
              'video_id': 12,
              'is_playing': true,
              'position_seconds': 5.0,
              'current_position_seconds': 5.0,
              'playback_rate': 1.0,
              'version': 2,
            },
          };
        }
        return {};
      },
    );

    final authState = AuthState(apiClient: client);
    await authState.login(email: 'viewer@example.com', password: 'Secret');
    final socialState = SocialState(authState);

    await tester.pumpWidget(
      MaterialApp(
        theme: WpTheme.dark,
        home: RoomDetailScreen(socialState: socialState, roomId: 7),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Streaming Video #12 (Audio On)'), findsOneWidget);
    expect(find.byKey(const Key('pick_upload_video_btn')), findsNothing);
    expect(find.byKey(const Key('playback_toggle_btn')), findsNothing);
    expect(find.byKey(const Key('playback_seek_fwd_30s_btn')), findsNothing);
  });

  test('VideoState uploads directly to Backblaze B2 presigned URL with 0-100% progress',
      () async {
    var completedCalled = false;
    final progressSteps = <double>[];

    final client = ApiClient(
      baseUrl: 'http://localhost:8000',
      requestFn: ({
        required String method,
        required String path,
        Map<String, dynamic>? body,
        String? token,
      }) async {
        if (method == 'POST' && path == '/api/accounts/login') {
          return {
            'token': 'tok-1',
            'user': {
              'id': 1,
              'username': 'host_u',
              'email': 'host@example.com',
              'role': 'member',
              'is_online': true,
              'profile': {'display_name': 'Host'},
            },
          };
        }
        if (method == 'POST' && path == '/api/rooms/7/videos/upload/init') {
          return {
            'video': {'id': 99, 'title': 'Big Movie'},
            'upload': {
              'id': 5,
              'provider': 'b2',
              'storage_path': 'WatchParty/originals/big.mp4',
              'upload_url': 'https://s3.eu-central-003.backblazeb2.com/signed-put',
            },
          };
        }
        if (method == 'POST' && path == '/api/rooms/7/videos/99/upload/complete') {
          completedCalled = true;
          return {
            'video': {
              'id': 99,
              'title': 'Big Movie',
              'upload_status': 'uploaded',
              'processing_status': 'ready',
            },
          };
        }
        if (method == 'GET' && path == '/api/rooms/7/videos') {
          return {
            'videos': [
              {
                'id': 99,
                'title': 'Big Movie',
                'upload_status': 'uploaded',
                'processing_status': 'ready',
              },
            ],
          };
        }
        return {};
      },
      presignedUploadFn: ({
        required String uploadUrl,
        required String contentType,
        List<int>? bytes,
        String? filePath,
        void Function(int sentBytes, int totalBytes)? onProgress,
      }) async {
        expect(uploadUrl, contains('backblazeb2.com'));
        onProgress?.call(0, 1000);
        onProgress?.call(500, 1000);
        onProgress?.call(1000, 1000);
      },
    );

    final authState = AuthState(apiClient: client);
    await authState.login(email: 'host@example.com', password: 'Secret');
    final videoState = VideoState(authState);
    videoState.addListener(() {
      if (videoState.isUploading) {
        progressSteps.add(videoState.uploadProgress);
      }
    });

    final res = await videoState.uploadVideoFile(
      roomId: 7,
      filename: 'big_movie.mp4',
      bytes: List<int>.filled(1000, 1),
      title: 'Big Movie',
    );

    expect(completedCalled, isTrue);
    expect(res?['video']?['id'], 99);
    expect(progressSteps, containsAllInOrder([0.0, 0.5, 1.0]));
    expect(videoState.videos.length, 1);
    expect(videoState.statusNotice, contains('streaming'));
  });

  test('WatchRoomState heartbeat preserves rotationDegrees and prevents overlap',
      () async {
    var heartbeatCalls = 0;
    final client = ApiClient(
      baseUrl: 'http://localhost:8000',
      requestFn: ({
        required String method,
        required String path,
        Map<String, dynamic>? body,
        String? token,
      }) async {
        if (method == 'POST' && path == '/api/accounts/login') {
          return {
            'token': 'tok-1',
            'user': {
              'id': 1,
              'username': 'host_u',
              'email': 'host@example.com',
              'role': 'member',
              'is_online': true,
              'profile': {'display_name': 'Host'},
            },
          };
        }
        if (method == 'GET' && path == '/api/rooms/7/playback') {
          return {
            'playback': {
              'room_id': 7,
              'video_id': 12,
              'is_playing': true,
              'position_seconds': 10.0,
              'current_position_seconds': 10.0,
              'playback_rate': 1.0,
              'rotation_degrees': 90,
              'version': 2,
            },
          };
        }
        if (method == 'POST' && path == '/api/rooms/7/playback/heartbeat') {
          heartbeatCalls++;
          await Future<void>.delayed(const Duration(milliseconds: 50));
          return {
            'video_id': 12,
            'is_playing': true,
            'current_position_seconds': 12.0,
            'playback_rate': 1.0,
            'version': 2,
          };
        }
        return {};
      },
    );

    final authState = AuthState(apiClient: client);
    await authState.login(email: 'host@example.com', password: 'Secret');
    final watchState = WatchRoomState(authState);
    await watchState.loadPlayback(7);

    // Fire two concurrent heartbeats; second should be skipped while first is in flight
    await Future.wait([
      watchState.heartbeat(7),
      watchState.heartbeat(7),
    ]);

    expect(heartbeatCalls, 1);
    expect(watchState.playback?.rotationDegrees, 90);
    expect(watchState.playback?.currentPositionSeconds, greaterThanOrEqualTo(12.0));
  });

  test('VideoState uploads multipart parts in parallel and completes with ETags',
      () async {
    List<dynamic>? completedParts;
    String? completedUploadId;
    final uploadedPartNumbers = <int>[];

    final client = ApiClient(
      baseUrl: 'http://localhost:8000',
      requestFn: ({
        required String method,
        required String path,
        Map<String, dynamic>? body,
        String? token,
      }) async {
        if (method == 'POST' && path == '/api/accounts/login') {
          return {
            'token': 'tok-1',
            'user': {
              'id': 1,
              'username': 'host_u',
              'email': 'host@example.com',
              'role': 'member',
              'is_online': true,
              'profile': {'display_name': 'Host'},
            },
          };
        }
        if (method == 'POST' && path == '/api/rooms/7/videos/upload/init') {
          return {
            'video': {'id': 101, 'title': '2GB Movie'},
            'upload': {
              'id': 9,
              'provider': 'b2',
              'storage_path': 'WatchParty/originals/2gb.mp4',
              'multipart': {
                'upload_id': 'b2-up-777',
                'part_size_bytes': 400,
                'parts': [
                  {'part_number': 1, 'upload_url': 'https://b2.example/p1'},
                  {'part_number': 2, 'upload_url': 'https://b2.example/p2'},
                  {'part_number': 3, 'upload_url': 'https://b2.example/p3'},
                ],
              },
            },
          };
        }
        if (method == 'POST' && path == '/api/rooms/7/videos/101/upload/complete') {
          completedUploadId = body?['upload_id'] as String?;
          completedParts = body?['parts'] as List<dynamic>?;
          return {
            'video': {
              'id': 101,
              'title': '2GB Movie',
              'upload_status': 'uploaded',
              'processing_status': 'ready',
            },
          };
        }
        if (method == 'GET' && path == '/api/rooms/7/videos') {
          return {
            'videos': [
              {
                'id': 101,
                'title': '2GB Movie',
                'upload_status': 'uploaded',
                'processing_status': 'ready',
              },
            ],
          };
        }
        return {};
      },
      multipartPartUploadFn: ({
        required String uploadUrl,
        required int partNumber,
        required int startByte,
        required int endByte,
        List<int>? bytes,
        String? filePath,
        void Function(int deltaBytes)? onBytesSent,
      }) async {
        uploadedPartNumbers.add(partNumber);
        onBytesSent?.call(endByte - startByte);
        return 'etag-$partNumber';
      },
    );

    final authState = AuthState(apiClient: client);
    await authState.login(email: 'host@example.com', password: 'Secret');
    final videoState = VideoState(authState);

    final res = await videoState.uploadVideoFile(
      roomId: 7,
      filename: '2gb_movie.mp4',
      bytes: List<int>.filled(1000, 7),
      title: '2GB Movie',
    );

    expect(res?['video']?['id'], 101);
    expect(uploadedPartNumbers, unorderedEquals([1, 2, 3]));
    expect(completedUploadId, 'b2-up-777');
    expect(completedParts?.length, 3);
  });
}
