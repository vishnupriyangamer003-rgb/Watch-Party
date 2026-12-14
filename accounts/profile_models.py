"""Compatibility shim — the canonical model lives in ``accounts.models``.

Kept so any early ``accounts.profile_models`` import keeps working.
"""
from .models import UserProfile  # noqa: F401
