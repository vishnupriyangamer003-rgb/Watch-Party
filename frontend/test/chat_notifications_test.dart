import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:watch_party/main.dart';
import 'package:watch_party/screens/room_detail_screen.dart';
import 'package:watch_party/services/api_client.dart';
import 'package:watch_party/state/auth_state.dart';
import 'package:watch_party/state/social_state.dart';
import 'package:watch_party/theme/wp_theme.dart';

void main() {
  testWidgets('room chat send, reaction, delete, and notifications read-all',
      (WidgetTester tester) async {
    final messages = <Map<String, dynamic>>[];
    var unread = 1;
    var notifications = <Map<String, dynamic>>[
      {
        'id': 1,
        'type': 'room_invite',
        'title': 'Movie Night Invite',
        'body': 'Join Room 9',
        'is_read': false,
      },
    ];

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
              'username': 'alice_w',
              'email': 'alice@example.com',
              'role': 'member',
              'is_online': true,
              'profile': {'display_name': 'Alice'},
            },
          };
        }
        if (method == 'GET' && path == '/api/notifications') {
          return {'notifications': notifications, 'unread_count': unread};
        }
        if (method == 'POST' && path == '/api/notifications/read-all') {
          unread = 0;
          notifications = notifications
              .map((n) => {...n, 'is_read': true})
              .toList();
          return {'message': 'ok'};
        }
        if (method == 'GET' && path == '/api/rooms/9') {
          return {
            'room': {
              'id': 9,
              'owner_id': 1,
              'name': 'Chat Room',
              'invite_code': 'CHAT9999',
              'has_password': false,
              'max_members': 10,
              'member_count': 1,
              'status': 'active',
            },
            'my_role': 'owner',
            'members': [],
          };
        }
        if (method == 'GET' && path == '/api/rooms/9/playback') {
          return {
            'playback': {
              'room_id': 9,
              'is_playing': false,
              'position_seconds': 0.0,
              'current_position_seconds': 0.0,
              'playback_rate': 1.0,
              'version': 1,
            },
          };
        }
        if (method == 'GET' && path == '/api/rooms/9/chat') {
          return {'messages': messages};
        }
        if (method == 'POST' && path == '/api/rooms/9/chat') {
          final m = {
            'id': 101,
            'room_id': 9,
            'user': {'id': 1, 'username': 'alice_w', 'display_name': 'Alice'},
            'body': body?['body'],
            'is_deleted': false,
            'reactions': <Map<String, dynamic>>[],
          };
          messages.add(m);
          return {'message': m};
        }
        if (method == 'POST' && path == '/api/rooms/9/chat/101/reactions') {
          messages[0]['reactions'] = [
            {'emoji': '🔥', 'count': 1},
          ];
          return {'action': 'added'};
        }
        if (method == 'DELETE' && path == '/api/rooms/9/chat/101') {
          messages[0]['is_deleted'] = true;
          messages[0]['body'] = null;
          return {'message': 'deleted'};
        }
        return {};
      },
    );

    final authState = AuthState(apiClient: client);
    await authState.login(email: 'alice@example.com', password: 'Secret');

    // 1. Test Notifications via DashboardShell
    await tester.pumpWidget(WatchPartyApp(authState: authState));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('notifications_bell_btn')));
    await tester.pumpAndSettle();
    expect(find.text('Notifications (1 unread)'), findsOneWidget);
    expect(find.text('Movie Night Invite'), findsOneWidget);

    await tester.tap(find.byKey(const Key('mark_all_read_btn')));
    await tester.pumpAndSettle();
    expect(find.text('Notifications (0 unread)'), findsOneWidget);

    // 2. Test Room Chat in RoomDetailScreen
    final socialState = SocialState(authState);
    await tester.pumpWidget(
      MaterialApp(
        theme: WpTheme.dark,
        home: RoomDetailScreen(socialState: socialState, roomId: 9),
      ),
    );
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.byKey(const Key('chat_message_input')),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.enterText(find.byKey(const Key('chat_message_input')), 'Hey team!');
    await tester.ensureVisible(find.byKey(const Key('chat_send_btn')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('chat_send_btn')));
    await tester.pumpAndSettle();
    expect(find.text('Hey team!'), findsWidgets);

    await tester.ensureVisible(find.text('🔥'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('🔥'));
    await tester.pumpAndSettle();
    expect(find.text('🔥 1'), findsOneWidget);

    await tester.tap(find.byIcon(Icons.delete_outline_rounded));
    await tester.pumpAndSettle();
    expect(find.text('Message deleted'), findsOneWidget);

    // 3. Verify video reaction chips are removed & Full Chat page opens
    expect(find.text('❤️'), findsNothing);
    expect(find.text('😂'), findsNothing);
    await tester.ensureVisible(find.byKey(const Key('open_full_chat_btn')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('open_full_chat_btn')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('full_chat_message_input')), findsOneWidget);
  });
}
