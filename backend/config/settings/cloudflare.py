"""HTTPS-only Cloudflare Container runtime, behind the trusted CHS Worker."""
from .production import *

# The Worker rewrites and controls both headers; the container is not a public origin.
USE_X_FORWARDED_HOST = True
SECURE_PROXY_SSL_HEADER = ("HTTP_X_FORWARDED_PROTO", "https")
DATABASES["default"]["OPTIONS"] = {
    "sslmode": "verify-full",
    "sslrootcert": "/etc/ssl/certs/ca-certificates.crt",
    "connect_timeout": 10,
}
