"""Private loopback-only Docker installation; use production settings for HTTPS."""
from .production import *

# Compose binds port to 127.0.0.1. Do not expose this HTTP mode externally.
SECURE_SSL_REDIRECT = False
SESSION_COOKIE_SECURE = False
CSRF_COOKIE_SECURE = False
SECURE_HSTS_SECONDS = 0
