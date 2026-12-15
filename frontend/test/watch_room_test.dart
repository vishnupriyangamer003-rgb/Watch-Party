import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:watch_party/screens/room_detail_screen.dart';
import 'package:watch_party/services/api_client.dart';
import 'package:watch_party/state/auth_state.dart';
import 'package:watch_party/state/social_state.dart';
import 'package:watch_party/theme/wp_theme.dart';

void main() {
  testWidgets('watch room loads playback, changes youtube video, and toggles play/pause',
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
            if (cmd == 'change_video') 'youtube_id': body?['youtube_id'],
            if (cmd == 'play') 'is_playing': true,
            if (cmd == 'pause') 'is_playing': false,
            if (cmd == 'seek') 'current_position_seconds': body?['position_seconds'],
            if (cmd == 'set_rate') 'playback_rate': body?['playback_rate'],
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
    expect(find.text('No video selected'), findsOneWidget);

    // Load YouTube video
    await tester.enterText(find.byKey(const Key('youtube_id_input')), 'dQw4w9WgXcQ');
    await tester.tap(find.byKey(const Key('load_youtube_btn')));
    await tester.pumpAndSettle();
    expect(find.text('YouTube: dQw4w9WgXcQ'), findsOneWidget);

    // Play
    await tester.tap(find.byKey(const Key('playback_toggle_btn')));
    await tester.pumpAndSettle();
    expect(find.text('Pause'), findsOneWidget);
  });
}
