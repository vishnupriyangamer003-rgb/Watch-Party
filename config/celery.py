"""Celery application for Watch Party background jobs.

Queues:
- ``compress`` : FFmpeg video compression (concurrency = 1, by design)
- ``default``  : notifications, deletion retries, cleanup, reminders
"""
import os

from celery import Celery

os.environ.setdefault('DJANGO_SETTINGS_MODULE', 'config.settings.dev')

app = Celery('watchparty')
app.config_from_object('django.conf:settings', namespace='CELERY')
app.autodiscover_tasks()

# Sensible defaults; overridable via .env in later phases.
app.conf.task_default_queue = 'default'
app.conf.broker_connection_retry_on_startup = True
