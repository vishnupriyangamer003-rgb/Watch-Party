"""Production settings — Ubuntu + Nginx + HTTPS (see docs/deployment-ubuntu.md)."""
from .base import *  # noqa: F401,F403

DEBUG = False

# Refuse to boot with an insecure secret key
from .base import SECRET_KEY  # noqa: E402

assert SECRET_KEY != 'insecure-dev-key-change-me-in-prod', (
    'Set DJANGO_SECRET_KEY in .env before running with production settings.'
)
assert 'django.contrib.staticfiles' in INSTALLED_APPS  # noqa: F405

# ---------- HTTPS / secure cookies ----------
SECURE_SSL_REDIRECT = True
SESSION_COOKIE_SECURE = True
CSRF_COOKIE_SECURE = True
SECURE_HSTS_SECONDS = 60 * 60 * 24 * 30  # 30 days; raise after verifying HTTPS works
SECURE_HSTS_INCLUDE_SUBDOMAINS = True
SECURE_HSTS_PRELOAD = False
SECURE_CONTENT_TYPE_NOSNIFF = True
SECURE_REFERRER_POLICY = 'same-origin'
X_FRAME_OPTIONS = 'DENY'  # clickjacking (YouTube iframe is embedded in-page, not framed)

# Behind Nginx: X-Forwarded-Proto is set by the proxy (see deployment guide)
SECURE_PROXY_SSL_HEADER = ('HTTP_X_FORWARDED_PROTO', 'https')

# Real SMTP comes from .env in production
EMAIL_BACKEND = 'django.core.mail.backends.smtp.EmailBackend'
