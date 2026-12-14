"""
Middleware:

1. ForcePasswordChangeMiddleware — admin-created users (must_change_password)
   are redirected to the password-change screen until they set a new password.
2. UpdateLastSeenMiddleware — throttled heartbeat that powers online/offline
   status (writes last_seen_at at most once per minute per user).
"""
from django.conf import settings
from django.contrib.auth.views import redirect_to_login
from django.db import connection
from django.urls import reverse
from django.utils import timezone


class ForcePasswordChangeMiddleware:
    """Redirect users with must_change_password=True to change their password."""

    def __init__(self, get_response):
        self.get_response = get_response

    def __call__(self, request):
        user = getattr(request, 'user', None)
        if (
            user
            and user.is_authenticated
            and user.must_change_password
            and not self._is_exempt(request.path_info)
        ):
            return redirect_to_login(
                reverse('password_change'), login_url=reverse('password_change')
            )
        return self.get_response(request)

    @staticmethod
    def _is_exempt(path):
        exempt_prefixes = (
            settings.STATIC_URL,
            reverse('password_change'),
            reverse('password_change_done'),
            reverse('logout'),
            reverse('login'),
        )
        return any(path.startswith(p) for p in exempt_prefixes)


class UpdateLastSeenMiddleware:
    """Keep last_seen_at fresh for authenticated users (throttled to 60s)."""

    THROTTLE_SECONDS = 60

    def __init__(self, get_response):
        self.get_response = get_response

    def __call__(self, request):
        user = getattr(request, 'user', None)
        if user and user.is_authenticated:
            now = timezone.now()
            last = user.last_seen_at
            if last is None or (now - last).total_seconds() >= self.THROTTLE_SECONDS:
                # Only touch the column we need; guard against DB hiccups so a
                # failed heartbeat never breaks a page load.
                try:
                    type(user).objects.filter(pk=user.pk).update(last_seen_at=now)
                    user.last_seen_at = now
                except Exception:  # noqa: BLE001 - heartbeat must never 500
                    connection.rollback_if_needed() if hasattr(
                        connection, 'rollback_if_needed'
                    ) else None
        return self.get_response(request)
