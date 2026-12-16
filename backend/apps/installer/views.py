import hmac
import json
from django.conf import settings
from django.contrib.auth import get_user_model
from django.db import DatabaseError, connection, transaction
from django.db.migrations.executor import MigrationExecutor
from django.http import JsonResponse
from django.utils import timezone
from django.views.decorators.cache import never_cache
from django.views.decorators.csrf import csrf_protect
from django.views.decorators.http import require_GET, require_POST
from apps.societies.models import Membership, MembershipRole, Society
from .forms import InstallationForm
from .models import Installation


def response(payload, status=200):
    return JsonResponse(payload, status=status)


def token_configured():
    return len(settings.CHS_SETUP_TOKEN) >= 32


def authorized(request):
    supplied = request.headers.get("X-Setup-Token", "")
    return token_configured() and hmac.compare_digest(
        supplied.encode("utf-8"), settings.CHS_SETUP_TOKEN.encode("utf-8")
    )


def is_locked(installation):
    # Existing CLI-created accounts or societies are never taken over by the installer.
    return bool(installation.installed_at or get_user_model().objects.exists() or Society.objects.exists())


def schema_ready():
    executor = MigrationExecutor(connection)
    return not executor.migration_plan(executor.loader.graph.leaf_nodes())


def blocked():
    return response({"code": "SETUP_LOCKED", "message": "Installation is already complete or existing data was found."}, 409)


def unavailable():
    return response({"code": "SETUP_UNAVAILABLE", "message": "Database is unavailable or migrations are incomplete. Contact the server operator."}, 503)


@require_GET
@never_cache
def status(request):
    try:
        installation = Installation.objects.get(pk=1)
        locked = is_locked(installation)
        return response({"state": "installed" if locked else ("available" if token_configured() else "disabled"),
                         "application_name": installation.application_name if locked else "CHS App"})
    except (DatabaseError, Installation.DoesNotExist):
        return response({"state": "unavailable"}, 503)


@require_POST
@csrf_protect
@never_cache
def check(request):
    if not authorized(request):
        return response({"code": "SETUP_DENIED", "message": "Setup authorization failed."}, 403)
    try:
        if is_locked(Installation.objects.get(pk=1)):
            return blocked()
        if not schema_ready():
            return unavailable()
        return response({"database": "ready", "migrations": "ready"})
    except (DatabaseError, Installation.DoesNotExist):
        return unavailable()


@require_POST
@csrf_protect
@never_cache
def install(request):
    if not authorized(request):
        return response({"code": "SETUP_DENIED", "message": "Setup authorization failed."}, 403)
    try:
        data = json.loads(request.body)
        if not isinstance(data, dict):
            raise ValueError
    except (ValueError, UnicodeDecodeError):
        return response({"code": "INVALID_INPUT", "message": "Invalid setup details."}, 400)

    try:
        if not schema_ready():
            return unavailable()
        with transaction.atomic():
            # PostgreSQL serializes competing first-run requests across workers.
            # In SQLite concurrent writers fail/rollback rather than creating a second install.
            installation = Installation.objects.select_for_update().get(pk=1)
            if is_locked(installation):
                return blocked()
            form = InstallationForm(data)
            if not form.is_valid():
                return response({"code": "INVALID_INPUT", "message": "Review the setup details.",
                                 "field_errors": form.errors.get_json_data()}, 400)
            values = form.cleaned_data
            user = get_user_model().objects.create_superuser(values["email"], values["password"])
            society = Society.objects.create(name=values["society_name"], slug=values["society_slug"],
                                             timezone=values["timezone"], currency=values["currency"])
            membership = Membership.objects.create(user=user, society=society, status=Membership.Status.ACTIVE)
            MembershipRole.objects.create(membership=membership, role=MembershipRole.Role.ADMIN)
            installation.application_name = values["application_name"]
            installation.installed_at = timezone.now()
            installation.save(update_fields=["application_name", "installed_at"])
    except (DatabaseError, Installation.DoesNotExist):
        return unavailable()
    return response({"state": "installed", "message": "Installation completed. Sign in to continue."}, 201)
