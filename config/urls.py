"""Root URL configuration."""
from django.contrib import admin
from django.urls import include, path

from . import health

urlpatterns = [
    # Health checks (Phase 2): readiness (DB+Redis) and liveness
    path('health/', health.readiness, name='health'),
    path('health/live/', health.liveness, name='health_live'),

    # Emergency fallback only — the primary operations surface is the
    # glassmorphism web admin panel (dashboard app, Phase 10).
    path('django-admin/', admin.site.urls),

    # Authentication, password flows, profile — ENABLED IN PHASE 3
    # (accounts.urls / accounts.home_urls do not exist yet; uncomment in Phase 3)
    # path('auth/', include('accounts.urls')),
    # path('', include('accounts.home_urls')),
]
