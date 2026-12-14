"""
Base settings shared by all environments.

All secrets come from environment variables (.env via python-decouple).
Operational settings (quotas, capacity, toggles) come from .env variables;
the Flutter admin dashboard surfaces them from Phase 11.
"""
from pathlib import Path

from decouple import Csv, config

# Base directory: App\ (three levels up from this file: settings/ -> config/ -> App/)
BASE_DIR = Path(__file__).resolve().parent.parent.parent

# ---------- Core security ----------
SECRET_KEY = config('DJANGO_SECRET_KEY', default='insecure-dev-key-change-me-in-prod')
DEBUG = config('DJANGO_DEBUG', default=False, cast=bool)
ALLOWED_HOSTS = config('DJANGO_ALLOWED_HOSTS', default='localhost,127.0.0.1', cast=Csv())
CSRF_TRUSTED_ORIGINS = config(
    'DJANGO_CSRF_TRUSTED_ORIGINS', default='http://localhost:8000', cast=Csv()
)

# ---------- Applications ----------
# Apps are registered phase-by-phase (see docs/development-plan.md).
INSTALLED_APPS = [
    'daphne',  # ASGI server: runserver speaks HTTP + WebSocket (needed from Phase 7)
    'django.contrib.admin',
    'django.contrib.auth',
    'django.contrib.contenttypes',
    'django.contrib.sessions',
    'django.contrib.messages',
    'django.contrib.staticfiles',
    # Third party
    'rest_framework',
    'channels',
    'corsheaders',
    # Watch Party apps (Phase 1 foundation)
    'accounts',
    'audit',
    'dashboard',
    # Phase 4+: friends, notifications, rooms, playback, chat, videos, storage
]

MIDDLEWARE = [
    'corsheaders.middleware.CorsMiddleware',  # must be before CommonMiddleware
    'django.middleware.security.SecurityMiddleware',
    'django.contrib.sessions.middleware.SessionMiddleware',
    'django.middleware.common.CommonMiddleware',
    'django.middleware.csrf.CsrfViewMiddleware',
    'django.contrib.auth.middleware.AuthenticationMiddleware',
    'accounts.middleware.ForcePasswordChangeMiddleware',  # admin-created users must change password
    'accounts.middleware.UpdateLastSeenMiddleware',       # online/offline status
    'django.contrib.messages.middleware.MessageMiddleware',
    'django.middleware.clickjacking.XFrameOptionsMiddleware',
]

ROOT_URLCONF = 'config.urls'
WSGI_APPLICATION = 'config.wsgi.application'
ASGI_APPLICATION = 'config.asgi.application'

TEMPLATES = [
    {
        'BACKEND': 'django.template.backends.django.DjangoTemplates',
        'DIRS': [BASE_DIR / 'templates'],
        'APP_DIRS': True,
        'OPTIONS': {
            'context_processors': [
                'django.template.context_processors.debug',
                'django.template.context_processors.request',
                'django.contrib.auth.context_processors.auth',
                'django.contrib.messages.context_processors.messages',
                'accounts.context_processors.user_profile',
            ],
        },
    },
]

# ---------- Database (MySQL Community Edition) ----------
# PyMySQL/mysqlclient handle the driver; engine is always Django's MySQL backend.
DATABASES = {
    'default': {
        'ENGINE': 'django.db.backends.mysql',
        'NAME': config('DB_NAME', default='watchparty'),
        'USER': config('DB_USER', default='root'),
        'PASSWORD': config('DB_PASSWORD', default=''),
        'HOST': config('DB_HOST', default='127.0.0.1'),
        'PORT': config('DB_PORT', default='3306', cast=int),
        'CONN_MAX_AGE': 60,
        'OPTIONS': {
            'charset': 'utf8mb4',
            'init_command': "SET sql_mode='STRICT_TRANS_TABLES'",
        },
    }
}

# ---------- Redis: cache, Channels layer, Celery broker ----------
REDIS_URL = config('REDIS_URL', default='redis://127.0.0.1:6379/0')

CACHES = {
    'default': {
        'BACKEND': 'django_redis.cache.RedisCache',
        'LOCATION': REDIS_URL,
        'OPTIONS': {'CLIENT_CLASS': 'django_redis.client.DefaultClient'},
        'KEY_PREFIX': 'wp',
    }
}

CHANNEL_LAYERS = {
    'default': {
        'BACKEND': 'channels_redis.core.RedisChannelLayer',
        'CONFIG': {'hosts': [REDIS_URL]},
    },
}

CELERY_BROKER_URL = config('CELERY_BROKER_URL', default='redis://127.0.0.1:6379/1')
CELERY_RESULT_BACKEND = config('CELERY_BROKER_URL', default='redis://127.0.0.1:6379/1')
CELERY_ACCEPT_CONTENT = ['json']
CELERY_TASK_SERIALIZER = 'json'
CELERY_RESULT_SERIALIZER = 'json'
CELERY_TIMEZONE = config('DJANGO_TIME_ZONE', default='UTC')
# Eager mode is useful for tests; toggled via .env when needed
CELERY_TASK_ALWAYS_EAGER = config('CELERY_TASK_ALWAYS_EAGER', default=False, cast=bool)

# ---------- Auth: email login (open registration; verification off by default) ----------
AUTH_USER_MODEL = 'accounts.User'
AUTHENTICATION_BACKENDS = ['accounts.backends.EmailBackend']

LOGIN_URL = 'login'
LOGIN_REDIRECT_URL = 'home'
LOGOUT_REDIRECT_URL = 'login'

# Django password hashing (PBKDF2) — never Plaintext, never logged
PASSWORD_HASHERS = [
    'django.contrib.auth.hashers.PBKDF2PasswordHasher',
    'django.contrib.auth.hashers.PBKDF2SHA1PasswordHasher',
    'django.contrib.auth.hashers.Argon2PasswordHasher',  # if argon2-cffi installed
    'django.contrib.auth.hashers.BCryptSHA256PasswordHasher',
]

PASSWORD_VALIDATORS = [
    {'NAME': 'django.contrib.auth.password_validation.UserAttributeSimilarityValidator'},
    {'NAME': 'django.contrib.auth.password_validation.MinimumLengthValidator',
     'OPTIONS': {'min_length': 8}},
    {'NAME': 'django.contrib.auth.password_validation.CommonPasswordValidator'},
    {'NAME': 'django.contrib.auth.password_validation.NumericPasswordValidator'},
]

# ---------- Sessions (hardened) ----------
SESSION_COOKIE_AGE = config('SESSION_COOKIE_AGE', default=60 * 60 * 24 * 14, cast=int)
SESSION_COOKIE_HTTPONLY = True
SESSION_COOKIE_SAMESITE = 'Lax'
SESSION_COOKIE_SECURE = config('SESSION_COOKIE_SECURE', default=False, cast=bool)
CSRF_COOKIE_SECURE = config('CSRF_COOKIE_SECURE', default=False, cast=bool)
SESSION_SAVE_EVERY_REQUEST = True  # keeps last_seen/online status fresh

# ---------- CORS (explicit allowlist, never * in production) ----------
CORS_ALLOWED_ORIGINS = config(
    'CORS_ALLOWED_ORIGINS',
    default='http://localhost:8000,http://127.0.0.1:8000',
    cast=Csv(),
)
CORS_ALLOW_CREDENTIALS = True

# ---------- REST framework ----------
REST_FRAMEWORK = {
    'DEFAULT_AUTHENTICATION_CLASSES': [
        'rest_framework.authentication.SessionAuthentication',
    ],
    'DEFAULT_PERMISSION_CLASSES': [
        'rest_framework.permissions.IsAuthenticated',
    ],
    'DEFAULT_PAGINATION_CLASS': 'rest_framework.pagination.PageNumberPagination',
    'PAGE_SIZE': 20,
    # Per-endpoint throttles are added in Phase 11 (security hardening)
}

# ---------- Email (password reset etc.) ----------
EMAIL_BACKEND = config(
    'EMAIL_BACKEND',
    default='django.core.mail.backends.console.EmailBackend',
)
EMAIL_HOST = config('EMAIL_HOST', default='smtp.example.com')
EMAIL_PORT = config('EMAIL_PORT', default=587, cast=int)
EMAIL_HOST_USER = config('EMAIL_HOST_USER', default='')
EMAIL_HOST_PASSWORD = config('EMAIL_HOST_PASSWORD', default='')
EMAIL_USE_TLS = config('EMAIL_USE_TLS', default=True, cast=bool)
DEFAULT_FROM_EMAIL = config('DEFAULT_FROM_EMAIL', default='noreply@watchparty.local')
# Open registration: this toggle gates email verification during self-signup
# (OFF by default per project decision; enable in production if desired).
EMAIL_VERIFICATION_ENABLED = config('EMAIL_VERIFICATION_ENABLED', default=False, cast=bool)

# ---------- Storage & uploads ----------
PRIVATE_MEDIA_ROOT = Path(config('STORAGE_LOCAL_ROOT', default='private_media'))
if not PRIVATE_MEDIA_ROOT.is_absolute():
    PRIVATE_MEDIA_ROOT = BASE_DIR / PRIVATE_MEDIA_ROOT

STORAGE_BACKEND = config('STORAGE_BACKEND', default='local')  # local | terabox (Phase 5)
STORAGE_USER_QUOTA_BYTES = config('STORAGE_USER_QUOTA_BYTES', default=2 * 1024 ** 3, cast=int)
MAX_UPLOAD_SIZE_BYTES = config('MAX_UPLOAD_SIZE_BYTES', default=1024 ** 3, cast=int)

# Non-file request bodies are capped at 10 MB (DoS guard); file uploads are
# streamed to disk and are NOT affected by this value — actual video size is
# enforced at upload-init by MAX_UPLOAD_SIZE_BYTES + per-user quota (Phase 5).
DATA_UPLOAD_MAX_MEMORY_SIZE = 10 * 1024 ** 2
FILE_UPLOAD_MAX_MEMORY_SIZE = 5 * 1024 ** 2  # stream larger files to disk

# ---------- Video compression defaults (used from Phase 6) ----------
VIDEO_MAX_HEIGHT = config('VIDEO_MAX_HEIGHT', default=720, cast=int)
VIDEO_CRF = config('VIDEO_CRF', default=24, cast=int)
VIDEO_PRESET = config('VIDEO_PRESET', default='medium')

# ---------- Rooms (used from Phase 4) ----------
ROOM_DEFAULT_MAX_MEMBERS = config('ROOM_DEFAULT_MAX_MEMBERS', default=10, cast=int)

# ---------- Notifications / WhatsApp ----------
FCM_ENABLED = config('FCM_ENABLED', default=False, cast=bool)
FCM_CREDENTIALS_PATH = config('FCM_CREDENTIALS_PATH', default='')
WHATSAPP_SENDER_MODE = config('WHATSAPP_SENDER_MODE', default='deep_link')

# ---------- Accounts ----------
FORCE_PASSWORD_CHANGE_ON_ADMIN_CREATE = config(
    'FORCE_PASSWORD_CHANGE_ON_ADMIN_CREATE', default=True, cast=bool
)

# ---------- Internationalization / time ----------
LANGUAGE_CODE = 'en-us'
TIME_ZONE = config('DJANGO_TIME_ZONE', default='UTC')
USE_I18N = True
USE_TZ = True

# ---------- Static files ----------
STATIC_URL = '/static/'
STATICFILES_DIRS = [BASE_DIR / 'static']
STATIC_ROOT = BASE_DIR / 'staticfiles'

DEFAULT_AUTO_FIELD = 'django.db.models.BigAutoField'  # matches BIGINT PKs in ER doc

# ---------- Logging (no secrets ever logged) ----------
LOGGING = {
    'version': 1,
    'disable_existing_loggers': False,
    'formatters': {
        'verbose': {'format': '{levelname} {asctime} {module} {message}', 'style': '{'},
    },
    'handlers': {
        'console': {'class': 'logging.StreamHandler', 'formatter': 'verbose'},
    },
    'root': {'handlers': ['console'], 'level': 'INFO'},
    'loggers': {
        'django': {'level': 'INFO', 'propagate': True},
        'watchparty': {'level': 'DEBUG' if DEBUG else 'INFO', 'propagate': True},
    },
}
