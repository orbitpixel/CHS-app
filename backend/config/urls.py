from django.contrib import admin
from django.urls import path
from django.http import JsonResponse
from django.conf import settings
from django.http import FileResponse, Http404
from django.views.decorators.http import require_GET
from django.views.decorators.cache import never_cache
from apps.installer import views as installer
from apps.accounts import views as account
from apps.societies import views as societies

# Keep Django registrations but restrict this bootstrap surface to superusers.
admin.site.has_permission = lambda request: request.user.is_active and request.user.is_staff and request.user.is_superuser

@require_GET
@never_cache
def frontend(request):
    if not settings.FRONTEND_INDEX.is_file():
        raise Http404("Frontend build not available. Use the Vite development server.")
    return FileResponse(settings.FRONTEND_INDEX.open("rb"), content_type="text/html")

urlpatterns = [
    path("", frontend),
    path("install/", frontend),
    path("api/v1/install/status/", installer.status),
    path("api/v1/install/check/", installer.check),
    path("api/v1/install/complete/", installer.install),
    path("admin/", admin.site.urls),
    path("api/v1/health/", lambda request: JsonResponse({"status": "ok"})),
    path("api/v1/auth/csrf/", account.csrf),
    path("api/v1/auth/login/", account.sign_in),
    path("api/v1/auth/logout/", account.sign_out),
    path("api/v1/me/", account.me),
    path("api/v1/me/societies/", societies.my_societies),
    path("api/v1/societies/<uuid:society_id>/", societies.society_detail),
]
