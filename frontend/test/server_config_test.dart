import 'package:flutter_test/flutter_test.dart';
import 'package:watch_party/services/api_client.dart';
import 'package:watch_party/services/dot_dash_signer.dart';
import 'package:watch_party/state/server_config_state.dart';

void main() {
  test('ServerConfigState switches between Local, Live, and Custom URLs', () async {
    final api = ApiClient(baseUrl: 'http://localhost/Watch-Party/backend%20-%20live/');
    expect(api.baseUrl, 'http://localhost/Watch-Party/backend%20-%20live');

    final config = ServerConfigState(api);
    expect(config.mode, ServerMode.local);
    expect(api.baseUrl, 'http://localhost/Watch-Party/backend%20-%20live');

    await config.setMode(ServerMode.live);
    await config.updateActiveUrl('https://watchparty.example.com/');
    expect(api.baseUrl, 'https://watchparty.example.com');

    await config.setMode(ServerMode.local);
    expect(api.baseUrl, ServerConfigState.defaultLocalUrl);

    await config.setMode(ServerMode.custom);
    await config.updateActiveUrl('http://192.168.1.50/Watch-Party/backend%20-%20live/');
    expect(api.baseUrl, 'http://192.168.1.50/Watch-Party/backend%20-%20live');
  });

  test('DotDashSigner normalizes subpath /api/... identically to root /api/...', () {
    final rootHeaders = DotDashSigner.signHeaders(
      method: 'GET',
      path: '/api/accounts/me',
      secret: 's3cr3t',
      timestampSeconds: 1700000000,
      nonce: 'nonce1234567890ab',
    );
    final subpathHeaders = DotDashSigner.signHeaders(
      method: 'GET',
      path: '/Watch-Party/backend%20-%20live/api/accounts/me',
      secret: 's3cr3t',
      timestampSeconds: 1700000000,
      nonce: 'nonce1234567890ab',
    );

    expect(subpathHeaders['X-Wp-Key'], rootHeaders['X-Wp-Key']);
  });
}
