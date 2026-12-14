"""
Custom user model — **email is the login identifier**.

IMPORTANT: this model is referenced by AUTH_USER_MODEL and must exist before
the first migration (created in Phase 2, per docs/development-plan.md).
"""
from django.contrib.auth.models import AbstractUser, BaseUserManager
from django.db import models
from django.utils import timezone


class UserManager(BaseUserManager):
    """Manager where `email` is the required, normalized identifier."""

    use_in_migrations = True

    def _create_user(self, email, password, **extra_fields):
        if not email:
            raise ValueError('An email address is required.')
        email = self.normalize_email(email)
        user = self.model(email=email, **extra_fields)
        user.set_password(password)  # Django secure hashing (PBKDF2)
        user.save(using=self._db)
        return user

    def create_user(self, email, password=None, **extra_fields):
        extra_fields.setdefault('is_staff', False)
        extra_fields.setdefault('is_superuser', False)
        return self._create_user(email, password, **extra_fields)

    def create_superuser(self, email, password=None, **extra_fields):
        extra_fields.setdefault('is_staff', True)
        extra_fields.setdefault('is_superuser', True)
        extra_fields.setdefault('role', User.Role.ADMIN)
        if extra_fields.get('is_staff') is not True:
            raise ValueError('Superuser must have is_staff=True.')
        if extra_fields.get('is_superuser') is not True:
            raise ValueError('Superuser must have is_superuser=True.')
        return self._create_user(email, password, **extra_fields)


class User(AbstractUser):
    """Closed-group user: admin-created only, email login, forced password change."""

    class Role(models.TextChoices):
        ADMIN = 'admin', 'Admin'
        MEMBER = 'member', 'Member'

    # AbstractUser.email is overridden to be unique — it is the login field
    email = models.EmailField('email address', unique=True, db_index=True)

    role = models.CharField(max_length=10, choices=Role.choices, default=Role.MEMBER)
    # Admin-created users are pre-verified (no email loop; verification is OFF by default)
    is_verified = models.BooleanField(default=False)
    # Set when an admin creates an account: user must pick a new password at login
    must_change_password = models.BooleanField(default=False)
    # Online/offline status heartbeat (updated by UpdateLastSeenMiddleware)
    last_seen_at = models.DateTimeField(null=True, blank=True)
    created_at = models.DateTimeField(auto_now_add=True)
    updated_at = models.DateTimeField(auto_now=True)

    USERNAME_FIELD = 'email'
    REQUIRED_FIELDS = ['username']

    objects = UserManager()

    class Meta:
        indexes = [models.Index(fields=['role'])]

    def __str__(self):
        return self.email

    @property
    def is_admin_role(self):
        """Admin panel access (role flag or legacy superuser)."""
        return self.role == self.Role.ADMIN or self.is_superuser

    @property
    def is_online(self):
        """Considered online if seen within the last 5 minutes."""
        if not self.last_seen_at:
            return False
        return (timezone.now() - self.last_seen_at).total_seconds() < 300

    @property
    def display_label(self):
        return self.profile.display_name or self.username or self.email


class UserProfile(models.Model):
    """Display info, avatar (private storage), WhatsApp number, FCM token."""

    user = models.OneToOneField(
        User, on_delete=models.CASCADE, related_name='profile'
    )
    display_name = models.CharField(max_length=100, blank=True)
    bio = models.CharField(max_length=500, blank=True)
    # Private storage key relative to PRIVATE_MEDIA_ROOT (e.g. "avatars/<uuid>.png")
    avatar_path = models.CharField(max_length=500, blank=True)
    phone_whatsapp = models.CharField(
        max_length=20, blank=True,
        help_text='WhatsApp number in international format, e.g. 923001234567',
    )
    fcm_token = models.CharField(max_length=500, blank=True)  # populated in Phase 3
    created_at = models.DateTimeField(auto_now_add=True)
    updated_at = models.DateTimeField(auto_now=True)

    def __str__(self):
        return self.display_name or self.user.email

    @property
    def avatar_url(self):
        if not self.avatar_path:
            return ''
        from django.urls import reverse
        return reverse('avatar', args=[self.user_id])

    @property
    def whatsapp_ready(self):
        return bool(self.phone_whatsapp)
