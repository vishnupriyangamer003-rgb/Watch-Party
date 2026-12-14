"""Baseline health-endpoint tests (Phase 1 gate).

These tests need no database and no Redis:
- /health/live/ must always answer 200 while the process runs.
- /health/ must answer 200 (all deps up) or 503 (some dep down) and always
  return the documented {status, checks} structure — never leak internals.
"""
import pytest


def test_liveness_returns_200(client):
    resp = client.get('/health/live/')
    assert resp.status_code == 200
    assert resp.json() == {'status': 'ok', 'check': 'live'}


def test_readiness_returns_documented_structure(client):
    resp = client.get('/health/')
    assert resp.status_code in (200, 503)
    data = resp.json()
    assert set(data.keys()) == {'status', 'checks'}
    assert data['status'] in ('ok', 'unhealthy')
    # Every dependency probe reports ok/failed — never raw error details.
    for key, value in data['checks'].items():
        assert key in ('database', 'redis')
        assert value in ('ok', 'failed')
    # Status and HTTP code must agree.
    if data['status'] == 'ok':
        assert resp.status_code == 200
    else:
        assert resp.status_code == 503
