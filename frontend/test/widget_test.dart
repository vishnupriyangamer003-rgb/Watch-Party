import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:watch_party/main.dart';
import 'package:watch_party/services/api_client.dart';
import 'package:watch_party/state/auth_state.dart';

void main() {
  AuthState buildMockAuthState() {
    final client = ApiClient(
      baseUrl: 'http://localhost:8000',
      requestFn: ({
        required String method,
        required String path,
        Map<String, dynamic>? body,
        String? token,
      }) async {
        if (method == 'POST' && path == '/api/accounts/quick-enter') {
          return {
            'token': 'mock-quick-token',
            'user': {
              'id': 3,
              'username': 'quick_alex',
              'email': 'quick_alex@guest.watchparty.local',
              'role': 'member',
              'is_online': true,
              'profile': {
                'display_name': body?['name'],
                'bio': null,
                'has_avatar': false,
              },
            },
          };
        }

        if (method == 'POST' && path == '/api/accounts/login') {
          if (body?['password'] != 'SecretPass123!') {
            throw ApiException(401, 'Invalid credentials.');
          }
          return {
            'token': 'mock-token-123',
            'user': {
              'id': 1,
              'username': 'alex_watch',
              'email': body?['email'],
              'role': 'member',
              'is_online': true,
              'profile': {
                'display_name': 'Alex',
                'bio': 'Movie fan',
                'has_avatar': false,
              },
            },
          };
        }

        if (method == 'POST' && path == '/api/accounts/register') {
          return {
            'token': 'mock-reg-token',
            'user': {
              'id': 2,
              'username': body?['username'],
              'email': body?['email'],
              'role': 'member',
              'is_online': true,
              'profile': {
                'display_name': body?['display_name'] ?? body?['username'],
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
              'username': 'alex_watch',
              'email': 'alex@example.com',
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

  testWidgets('landing -> login -> profile update -> logout flow', (WidgetTester tester) async {
    final authState = buildMockAuthState();
    await tester.pumpWidget(WatchPartyApp(authState: authState));

    // Landing screen
    expect(find.text('Watch Party'), findsOneWidget);
    expect(find.text('Sign In'), findsOneWidget);
    expect(find.text('Create Account'), findsOneWidget);

    // Go to Login
    await tester.tap(find.text('Sign In'));
    await tester.pumpAndSettle();

    // Invalid password shows error
    await tester.enterText(find.byKey(const Key('login_email')), 'alex@example.com');
    await tester.enterText(find.byKey(const Key('login_password')), 'wrong');
    await tester.tap(find.byKey(const Key('login_submit')));
    await tester.pumpAndSettle();
    expect(find.text('Invalid credentials.'), findsOneWidget);

    // Valid password logs in -> DashboardShell
    await tester.enterText(find.byKey(const Key('login_password')), 'SecretPass123!');
    await tester.tap(find.byKey(const Key('login_submit')));
    await tester.pumpAndSettle();
    expect(find.text('Welcome, Alex'), findsOneWidget);

    // Switch to Profile tab and update display name
    await tester.tap(find.text('Profile'));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('profile_display_name')), 'Alex Updated');
    await tester.ensureVisible(find.byKey(const Key('profile_save')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('profile_save')));
    await tester.pumpAndSettle();
    expect(find.text('Profile updated.'), findsOneWidget);
    expect(find.text('Alex Updated'), findsWidgets);

    // Switch to Settings tab and sign out
    await tester.tap(find.text('Settings'));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('logout_button')));
    await tester.pumpAndSettle();
    expect(find.text('Welcome Back'), findsOneWidget);
  });

  testWidgets('register flow creates account and opens dashboard', (WidgetTester tester) async {
    final authState = buildMockAuthState();
    await tester.pumpWidget(WatchPartyApp(authState: authState));

    await tester.tap(find.text('Create Account'));
    await tester.pumpAndSettle();

    await tester.enterText(find.byKey(const Key('register_username')), 'new_viewer');
    await tester.enterText(find.byKey(const Key('register_email')), 'new@example.com');
    await tester.enterText(find.byKey(const Key('register_display_name')), 'New Viewer');
    await tester.enterText(find.byKey(const Key('register_password')), 'StrongPass123!');
    await tester.enterText(find.byKey(const Key('register_confirm')), 'StrongPass123!');
    await tester.tap(find.byKey(const Key('register_submit')));
    await tester.pumpAndSettle();

    expect(find.text('Welcome, New Viewer'), findsOneWidget);
  });

  testWidgets('quick enter by name opens dashboard directly', (WidgetTester tester) async {
    final authState = buildMockAuthState();
    await tester.pumpWidget(WatchPartyApp(authState: authState));

    await tester.enterText(find.byKey(const Key('quick_name_input')), 'Quick Alex');
    await tester.tap(find.byKey(const Key('quick_enter_btn')));
    await tester.pumpAndSettle();

    expect(find.text('Welcome, Quick Alex'), findsOneWidget);
  });
}
