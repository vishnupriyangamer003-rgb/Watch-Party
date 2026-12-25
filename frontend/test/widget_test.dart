import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:watch_party/main.dart';
import 'package:watch_party/services/api_client.dart';
import 'package:watch_party/state/auth_state.dart';

void main() {
  AuthState buildMockAuthState() {
    final users = <String, Map<String, dynamic>>{
      'alex': {
        'id': 1,
        'username': 'alex',
        'pin': '1234',
        'display_name': 'Alex',
      },
    };
    var nextId = 2;

    final client = ApiClient(
      baseUrl: 'http://localhost:8000',
      requestFn: ({
        required String method,
        required String path,
        Map<String, dynamic>? body,
        String? token,
      }) async {
        if (method == 'POST' && path == '/api/accounts/quick-enter') {
          final username = (body?['username'] as String? ?? '').trim();
          final pin = (body?['pin'] as String? ?? '').trim();
          final key = username.toLowerCase();

          final existing = users[key];
          if (existing != null) {
            if (existing['pin'] != pin) {
              throw ApiException(
                409,
                'This username already exists, but the PIN is wrong.',
                data: {
                  'code': 'pin_mismatch',
                  'suggested_username': '${username}_2',
                },
              );
            }
            return {
              'token': 'mock-token-${existing['id']}',
              'is_new': false,
              'user': {
                'id': existing['id'],
                'username': existing['username'],
                'email': '$key@pin.watchparty.local',
                'role': 'member',
                'is_online': true,
                'profile': {
                  'display_name': existing['display_name'],
                  'bio': null,
                  'has_avatar': false,
                },
              },
            };
          }

          final created = {
            'id': nextId++,
            'username': username,
            'pin': pin,
            'display_name': username,
          };
          users[key] = created;
          return {
            'token': 'mock-token-${created['id']}',
            'is_new': true,
            'user': {
              'id': created['id'],
              'username': username,
              'email': '$key@pin.watchparty.local',
              'role': 'member',
              'is_online': true,
              'profile': {
                'display_name': username,
                'bio': null,
                'has_avatar': false,
              },
            },
          };
        }

        if (method == 'PATCH' && path == '/api/accounts/me') {
          return {
            'user': {
              'id': 1,
              'username': 'alex',
              'email': 'alex@pin.watchparty.local',
              'role': 'member',
              'is_online': true,
              'profile': {
                'display_name': body?['display_name'],
                'bio': body?['bio'],
                'has_avatar': false,
              },
            },
          };
        }

        return {};
      },
    );

    return AuthState(apiClient: client);
  }

  testWidgets('new username + 4-digit PIN creates account, updates profile, and logs out',
      (WidgetTester tester) async {
    final authState = buildMockAuthState();
    await tester.pumpWidget(WatchPartyApp(authState: authState));

    // Only Username + 4-Digit PIN entry (no Sign In / Create Account buttons)
    expect(find.text('Watch Party'), findsOneWidget);
    expect(find.text('Sign In'), findsNothing);
    expect(find.text('Create Account'), findsNothing);

    await tester.enterText(find.byKey(const Key('quick_name_input')), 'new_viewer');
    await tester.enterText(find.byKey(const Key('quick_pin_input')), '5678');
    await tester.tap(find.byKey(const Key('quick_enter_btn')));
    await tester.pumpAndSettle();

    expect(find.text('Welcome, new_viewer'), findsOneWidget);

    // Update profile
    await tester.tap(find.text('Profile'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('profile_display_name')), 'New Viewer');
    await tester.ensureVisible(find.byKey(const Key('profile_save')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('profile_save')));
    await tester.pumpAndSettle();
    expect(find.text('Profile updated.'), findsOneWidget);

    // Logout returns to PIN landing screen
    await tester.tap(find.text('Settings'));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('logout_button')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('quick_pin_input')), findsOneWidget);
  });

  testWidgets('existing username + matching PIN opens account directly',
      (WidgetTester tester) async {
    final authState = buildMockAuthState();
    await tester.pumpWidget(WatchPartyApp(authState: authState));

    await tester.enterText(find.byKey(const Key('quick_name_input')), 'Alex');
    await tester.enterText(find.byKey(const Key('quick_pin_input')), '1234');
    await tester.tap(find.byKey(const Key('quick_enter_btn')));
    await tester.pumpAndSettle();

    expect(find.text('Welcome, Alex'), findsOneWidget);
  });

  testWidgets('existing username + wrong PIN prompts Existing vs New User confirmation',
      (WidgetTester tester) async {
    final authState = buildMockAuthState();
    await tester.pumpWidget(WatchPartyApp(authState: authState));

    await tester.enterText(find.byKey(const Key('quick_name_input')), 'alex');
    await tester.enterText(find.byKey(const Key('quick_pin_input')), '9999');
    await tester.tap(find.byKey(const Key('quick_enter_btn')));
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('pin_mismatch_dialog')), findsOneWidget);

    // Choose Existing User -> clears PIN and shows wrong PIN message
    await tester.tap(find.byKey(const Key('mismatch_existing_btn')));
    await tester.pumpAndSettle();
    expect(find.text('PIN is wrong. Please enter your 4-digit PIN.'), findsOneWidget);

    // Retry with wrong PIN again, then choose New User -> pre-fills suggested username
    await tester.enterText(find.byKey(const Key('quick_pin_input')), '9999');
    await tester.tap(find.byKey(const Key('quick_enter_btn')));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('mismatch_new_user_btn')));
    await tester.pumpAndSettle();

    await tester.tap(find.byKey(const Key('quick_enter_btn')));
    await tester.pumpAndSettle();
    expect(find.text('Welcome, alex_2'), findsOneWidget);
  });
}
