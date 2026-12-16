from rest_framework.exceptions import NotFound, PermissionDenied
from .models import Membership, Society

def active_memberships(user):
    return Membership.objects.filter(user=user, status=Membership.Status.ACTIVE,
                                     society__status=Society.Status.ACTIVE)

def require_membership(user, society_id, allowed_roles=None):
    # Never distinguish missing society from society the caller cannot access.
    membership = active_memberships(user).select_related("society").filter(society_id=society_id).first()
    if membership is None:
        raise NotFound()
    if allowed_roles and not membership.roles.filter(role__in=allowed_roles).exists():
        raise PermissionDenied()
    return membership
