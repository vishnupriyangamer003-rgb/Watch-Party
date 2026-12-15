import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:watch_party/main.dart';
import 'package:watch_party/services/api_client.dart';
import 'package:watch_party/state/auth_state.dart';

void main() {
  testWidgets('admin dashboard shows overview, closes room, and displays audit logs',
      (WidgetTester tester) async {
    var roomStatus = 'active';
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
    expect(find.text('Public Test Room (active) · 3 members'), findsOneWidget);

    await tester.tap(find.text('Close'));
    await tester.pumpAndSettle();
    expect(find.text('Public Test Room (closed) · 3 members'), findsOneWidget);
    expect(find.text('room.admin_closed · room#11 by root_admin'), findsOneWidget);
  });
}
