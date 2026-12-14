"""
Watch Party project package.

- MySQL driver fallback: `mysqlclient` is preferred (Linux); on Windows where it
  often fails to build, PyMySQL is installed as a drop-in MySQLdb replacement.
- Celery app is exposed as `config.celery_app` for the worker/beat commands.
"""
try:
    import mysqlclient  # noqa: F401
except ImportError:  # pragma: no cover - environment dependent
    try:
        import pymysql
        pymysql.install_as_MySQLdb()
    except ImportError:
        pass  # neither installed: Django will raise a clear error on DB use

from .celery import app as celery_app

__all__ = ('celery_app',)
