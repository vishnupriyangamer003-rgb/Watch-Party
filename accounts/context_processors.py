"""Template context: always expose the current user's profile."""


def user_profile(request):
    ctx = {'site_name': 'Watch Party'}
    user = getattr(request, 'user', None)
    if user and user.is_authenticated:
        # get_or_create guards against rows created before the signal existed
        from .models import UserProfile
        profile, _ = UserProfile.objects.get_or_create(user=user)
        ctx['profile'] = profile
    return ctx
