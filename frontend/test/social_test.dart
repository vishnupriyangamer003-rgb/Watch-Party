import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:watch_party/main.dart';
import 'package:watch_party/services/api_client.dart';
import 'package:watch_party/state/auth_state.dart';

void main() {
  testWidgets('rooms create, invitations, and friends flow', (WidgetTester tester) async {
    final rooms = <Map<String, dynamic>>[];
    final friends = <Map<String, dynamic>>[];
    var incomingRequests = <Map<String, dynamic>>[
      {
        'id': 10,
        'status': 'pending',
        'sender': {
          'id': 2,
          'username': 'bob_w',
          'email': 'bob@example.com',
          'role': 'member',
          'is_online': true,
          'profile': {'display_name': 'Bob'},
        },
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
        if (method == 'GET' && path == '/api/rooms') {
          return {'rooms': rooms};
        }
        if (method == 'GET' && path == '/api/rooms/invitations/mine') {
          return {'invitations': []};
        }
        if (method == 'POST' && path == '/api/rooms') {
          final r = {
            'id': 5,
            'owner_id': 1,
            'name': body?['name'],
            'invite_code': 'MOVIE123',
            'has_password': false,
            'max_members': 10,
            'member_count': 1,
            'status': 'active',
          };
          rooms.add(r);
          return {'room': r};
        }
        if (method == 'GET' && path == '/api/rooms/5') {
          return {
            'room': rooms.first,
            'my_role': 'owner',
            'members': [
              {
                'user_id': 1,
                'username': 'alice_w',
                'display_name': 'Alice',
                'role': 'owner',
                'is_online': true,
              },
            ],
          };
        }
        if (method == 'GET' && path == '/api/friends') {
          return {'friends': friends};
        }
        if (method == 'GET' && path == '/api/friends/requests') {
          return {'incoming': incomingRequests, 'outgoing': []};
        }
        if (method == 'POST' && path == '/api/friends/requests/10/accept') {
          friends.add(incomingRequests.first['sender'] as Map<String, dynamic>);
          incomingRequests = [];
          return {'message': 'Accepted'};
        }
        if (method == 'GET' && path.startsWith('/api/users/search')) {
          return {
            'users': [
              {
                'id': 3,
                'username': 'charlie_w',
                'email': 'charlie@example.com',
                'role': 'member',
                'is_online': false,
                'profile': {'display_name': 'Charlie'},
              },
            ],
          };
        }
        return {};
      },
    );

    final authState = AuthState(apiClient: client);
    await authState.login(email: 'alice@example.com', password: 'Secret');

    await tester.pumpWidget(WatchPartyApp(authState: authState));
    await tester.pumpAndSettle();

    // Go to Rooms tab, create room, and open it
    await tester.tap(find.text('Rooms'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('create_room_name')), 'Anime Night');
    await tester.tap(find.byKey(const Key('create_room_btn')));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.text('Anime Night'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.drag(find.byType(ListView), const Offset(0, -150));
    await tester.pumpAndSettle();
    expect(find.text('Anime Night'), findsOneWidget);

    await tester.tap(find.text('Anime Night'));
    await tester.pumpAndSettle();
    expect(find.text('MOVIE123'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('Members (1)'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('Members (1)'), findsOneWidget);

    // Back to Dashboard -> Friends tab -> accept request -> search user
    await tester.tap(find.byIcon(Icons.arrow_back_rounded));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Friends'));
    await tester.pumpAndSettle();
    expect(find.text('@bob_w'), findsOneWidget);

    await tester.tap(find.text('Accept'));
    await tester.pumpAndSettle();
    expect(find.text('Friends (1)'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('friend_search_input')), 'charlie');
    await tester.tap(find.byKey(const Key('friend_search_btn')));
    await tester.pumpAndSettle();
    expect(find.text('Charlie (@charlie_w)'), findsOneWidget);
  });
}
