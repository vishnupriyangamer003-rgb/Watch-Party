"""
Health check endpoints (Phase 2 foundation).

- /health/live/  : liveness only — always 200 if the process runs (no deps).
- /health/       : readiness — verifies MySQL and Redis are reachable.
                   Returns 200 when healthy, 503 with details when not.
"""
import logging

from django.db import connection
from django.http import JsonResponse

logger = logging.getLogger('watchparty.health')


def liveness(_request):
    return JsonResponse({'status': 'ok', 'check': 'live'})


def readiness(request):
    checks = {}
    healthy = True

    # --- MySQL ---
    try:
        with connection.cursor() as cursor:
            cursor.execute('SELECT 1')  # parameterless constant — safe from injection
            cursor.fetchone()
        checks['database'] = 'ok'
    except Exception as exc:  # noqa: BLE001 - report any DB failure as unhealthy
        healthy = False
        checks['database'] = 'failed'
        # Do not leak credentials/SQL details to the client; log server-side only.
        logger.error('Health check: MySQL failed: %s', exc.__class__.__name__)

    # --- Redis ---
    try:
        from django.core.cache import cache
        cache.set('health:probe', '1', timeout=5)
        if cache.get('health:probe') == '1':
            checks['redis'] = 'ok'
        else:
            raise ValueError('cache read mismatch')
    except Exception as exc:  # noqa: BLE001
        healthy = False
        checks['redis'] = 'failed'
        logger.error('Health check: Redis failed: %s', exc.__class__.__name__)

    payload = {'status': 'ok' if healthy else 'unhealthy', 'checks': checks}
    return JsonResponse(payload, status=200 if healthy else 503)
