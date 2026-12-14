"""
Private file helpers — files are stored OUTSIDE any publicly served directory
and are only reachable through authenticated Django views (never direct URLs).
"""
import uuid
from pathlib import Path

from django.conf import settings
from django.core.exceptions import ValidationError

# What may be uploaded as an avatar (content is re-verified after write)
ALLOWED_IMAGE_EXTENSIONS = {'.png', '.jpg', '.jpeg', '.webp'}
ALLOWED_IMAGE_TYPES = {'image/png', 'image/jpeg', 'image/webp'}
MAX_AVATAR_BYTES = 2 * 1024 * 1024  # 2 MB


def store_private_image(upload, subdir='avatars'):
    """
    Validate and write an uploaded image to PRIVATE_MEDIA_ROOT/<subdir>/.

    Returns the relative path (posix style) to store on the model.
    Raises ValidationError on invalid type/size.
    """
    ext = Path(upload.name).suffix.lower()
    if ext not in ALLOWED_IMAGE_EXTENSIONS:
        raise ValidationError('Only PNG, JPEG or WebP images are allowed.')
    if upload.size > MAX_AVATAR_BYTES:
        raise ValidationError('Image must be 2 MB or smaller.')

    root = Path(settings.PRIVATE_MEDIA_ROOT) / subdir
    root.mkdir(parents=True, exist_ok=True)  # created with default (safe) perms

    relative = f"{subdir}/{uuid.uuid4().hex}{ext}"
    destination = Path(settings.PRIVATE_MEDIA_ROOT) / relative

    # Stream to disk in chunks (never trust the client filename)
    with open(destination, 'wb') as fh:
        for chunk in upload.chunks():
            fh.write(chunk)

    # Verify the file actually starts with a known image signature
    if not _looks_like_image(destination, ext):
        destination.unlink(missing_ok=True)
        raise ValidationError('File content does not match an image format.')

    return relative


def _looks_like_image(path, ext):
    try:
        with open(path, 'rb') as fh:
            head = fh.read(16)
    except OSError:
        return False
    signatures = {
        '.png': b'\x89PNG',
        '.jpg': b'\xff\xd8\xff',
        '.jpeg': b'\xff\xd8\xff',
        '.webp': head[8:16] == b'WEBPVP8'[:8] and head[:4] == b'RIFF',
    }
    return head.startswith(signatures.get(ext, b''))


def delete_private_file(relative_path):
    """Delete a private file; missing file counts as success."""
    if not relative_path:
        return True
    target = (Path(settings.PRIVATE_MEDIA_ROOT) / relative_path).resolve()
    private_root = Path(settings.PRIVATE_MEDIA_ROOT).resolve()
    # Path traversal guard: never delete outside the private root
    if private_root not in target.parents:
        return False
    target.unlink(missing_ok=True)
    return True
