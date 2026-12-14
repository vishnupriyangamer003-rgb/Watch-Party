"""Development settings — local Windows / Ubuntu workstations."""
from decouple import Csv

from .base import *  # noqa: F401,F403
from .base import config

DEBUG = True

# Dev convenience: console backend prints reset emails to the terminal
EMAIL_BACKEND = config(
    'EMAIL_BACKEND',
    default='django.core.mail.backends.console.EmailBackend',
)

# Allow the dev server origins explicitly (never use CORS_ALLOW_ALL_ORIGINS in prod)
CORS_ALLOWED_ORIGINS = config(
    'CORS_ALLOWED_ORIGINS',
    default='http://localhost:8000,http://127.0.0.1:8000,http://localhost:8080',
    cast=Csv(),
)

# Friendly error pages while developing
DEBUG_PROPAGATE_EXCEPTIONS = False
