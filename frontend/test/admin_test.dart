import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:watch_party/main.dart';
import 'package:watch_party/services/api_client.dart';
import 'package:watch_party/state/auth_state.dart';

void main() {
  testWidgets('admin dashboard shows overview, closes room, and displays audit logs',
      (WidgetTester tester) async {
    var roomStatus = 'active';
    var teraboxEnabled = false;
    var googleDriveEnabled = false;
    final logs = <Map<String, dynamic>>[];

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
            'token': 'admin-tok',
            'user': {
              'id': 1,
              'username': 'root_admin',
              'email': 'admin@example.com',
              'role': 'admin',
              'is_online': true,
              'profile': {'display_name': 'Root Admin'},
            },
          };
        }
        if (method == 'GET' && path == '/api/notifications') {
          return {'notifications': [], 'unread_count': 0};
        }
        if (method == 'GET' && path == '/api/admin/overview') {
          return {
            'users': {'total': 5, 'active': 5, 'online': 2},
            'rooms': {
              'total': 1,
              'active': roomStatus == 'active' ? 1 : 0,
              'closed': roomStatus == 'closed' ? 1 : 0,
            },
            'storage': {'backend': 'terabox', 'status': 'awaiting_phase_2_gate'},
          };
        }
        if (method == 'GET' && path == '/api/admin/users') {
          return {'users': []};
        }
        if (method == 'GET' && path == '/api/admin/rooms') {
          return {
            'rooms': [
              {
                'id': 11,
                'name': 'Public Test Room',
                'invite_code': 'PUB111',
                'status': roomStatus,
                'member_count': 3,
              },
            ],
          };
        }
        if (method == 'POST' && path == '/api/admin/rooms/11/close') {
          roomStatus = 'closed';
          logs.add({
            'id': 1,
            'action': 'room.admin_closed',
            'target_type': 'room',
            'target_id': 11,
            'actor': {'id': 1, 'username': 'root_admin'},
          });
          return {'message': 'Room closed by admin.'};
        }
        if (method == 'GET' && path == '/api/admin/audit-logs') {
          return {'audit_logs': logs};
        }
        if (method == 'GET' && path == '/api/admin/storage-providers') {
          return {
            'storage_providers': [
              {
                'id': 1,
                'provider': 'terabox',
                'is_enabled': teraboxEnabled,
                'is_primary': teraboxEnabled,
                'has_credentials': false,
              },
              {
                'id': 2,
                'provider': 'google_drive',
                'is_enabled': googleDriveEnabled,
                'is_primary': !teraboxEnabled && googleDriveEnabled,
                'has_credentials': false,
              },
            ],
          };
        }
        if (method == 'PATCH' && path == '/api/admin/storage-providers/terabox') {
          teraboxEnabled = body?['is_enabled'] as bool? ?? teraboxEnabled;
          return {'storage_provider': {'provider': 'terabox', 'is_enabled': teraboxEnabled}};
        }
        if (method == 'PATCH' && path == '/api/admin/storage-providers/google_drive') {
          googleDriveEnabled = body?['is_enabled'] as bool? ?? googleDriveEnabled;
          return {
            'storage_provider': {'provider': 'google_drive', 'is_enabled': googleDriveEnabled},
          };
        }
        return {};
      },
    );

    final authState = AuthState(apiClient: client);
    await authState.login(email: 'admin@example.com', password: 'Secret');

    await tester.pumpWidget(WatchPartyApp(authState: authState));
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('admin_dashboard_btn')), findsOneWidget);
    await tester.tap(find.byKey(const Key('admin_dashboard_btn')));
    await tester.pumpAndSettle();

    expect(find.text('Admin Dashboard'), findsOneWidget);
    expect(find.text('awaiting_phase_2_gate'), findsOneWidget);

    // Toggle both TeraBox and Google Drive switches
    expect(find.text('TeraBox'), findsOneWidget);
    expect(find.text('Google Drive'), findsOneWidget);
    await tester.tap(find.byKey(const Key('switch_terabox')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('switch_google_drive')));
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.text('Public Test Room (active) · 3 members'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('Public Test Room (active) · 3 members'), findsOneWidget);

    await tester.tap(find.text('Close'));
    await tester.pumpAndSettle();
    expect(find.text('Public Test Room (closed) · 3 members'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('room.admin_closed · room#11 by root_admin'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('room.admin_closed · room#11 by root_admin'), findsOneWidget);
  });
}
