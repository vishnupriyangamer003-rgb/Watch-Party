"""ASGI entrypoint: HTTP + WebSocket (Channels)."""
import os

from channels.auth import AuthMiddlewareStack
from channels.routing import ProtocolTypeRouter, URLRouter
from django.core.asgi import get_asgi_application

os.environ.setdefault('DJANGO_SETTINGS_MODULE', 'config.settings.dev')

django_asgi_app = get_asgi_application()

# WebSocket routes are added in Phase 5 (playback) and Phase 6 (chat).
# Example (Phase 5): path('ws/rooms/<str:code>/', consumers.RoomConsumer.as_asgi()),
websocket_urlpatterns = []

application = ProtocolTypeRouter({
    'http': django_asgi_app,
    'websocket': AuthMiddlewareStack(URLRouter(websocket_urlpatterns)),
})
