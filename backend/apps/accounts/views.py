import json
from django.contrib.auth import authenticate, login, logout
from django.http import JsonResponse
from django.views.decorators.csrf import ensure_csrf_cookie, csrf_protect
from django.views.decorators.http import require_GET, require_POST
from rest_framework.decorators import api_view
from rest_framework.response import Response

@require_GET
@ensure_csrf_cookie
def csrf(request):
    return JsonResponse({"detail": "CSRF cookie set"})

@require_POST
@csrf_protect
def sign_in(request):
    try:
        data = json.loads(request.body)
        email, password = data["email"], data["password"]
        if not isinstance(email, str) or not isinstance(password, str):
            raise ValueError
    except (ValueError, TypeError, KeyError, UnicodeDecodeError):
        return JsonResponse({"code": "INVALID_INPUT", "message": "Email and password are required."}, status=400)
    user = authenticate(request, username=email, password=password)
    if not user:
        return JsonResponse({"code": "INVALID_CREDENTIALS", "message": "Invalid email or password."}, status=401)
    login(request, user)
    return JsonResponse({"id": str(user.id), "email": user.email})

@require_POST
@csrf_protect
def sign_out(request):
    logout(request)
    return JsonResponse({"detail": "Signed out"})

@api_view(["GET"])
def me(request):
    return Response({"id": request.user.id, "email": request.user.email,
                     "name": request.user.get_full_name()})
