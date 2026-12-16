from rest_framework.decorators import api_view
from rest_framework.response import Response
from .permissions import active_memberships, require_membership

def membership_payload(membership):
    society = membership.society
    return {"id": society.id, "name": society.name, "slug": society.slug,
            "timezone": society.timezone, "currency": society.currency,
            "roles": [item.role for item in membership.roles.all()]}

@api_view(["GET"])
def my_societies(request):
    memberships = active_memberships(request.user).select_related("society").prefetch_related("roles").order_by("society__name")
    return Response([membership_payload(m) for m in memberships])

@api_view(["GET"])
def society_detail(request, society_id):
    return Response(membership_payload(require_membership(request.user, society_id)))
