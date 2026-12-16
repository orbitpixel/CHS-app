from django.contrib import admin
from django.urls import path
from django.http import JsonResponse
from apps.accounts import views as account
from apps.societies import views as societies

# Keep Django registrations but restrict this bootstrap surface to superusers.
admin.site.has_permission = lambda request: request.user.is_active and request.user.is_staff and request.user.is_superuser

urlpatterns = [
    path("admin/", admin.site.urls),
    path("api/v1/health/", lambda request: JsonResponse({"status": "ok"})),
    path("api/v1/auth/csrf/", account.csrf),
    path("api/v1/auth/login/", account.sign_in),
    path("api/v1/auth/logout/", account.sign_out),
    path("api/v1/me/", account.me),
    path("api/v1/me/societies/", societies.my_societies),
    path("api/v1/societies/<uuid:society_id>/", societies.society_detail),
]
