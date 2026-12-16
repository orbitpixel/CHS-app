from django.contrib.auth import get_user_model
from django.test import TestCase, Client
from django.urls import reverse
from .models import Society, Membership, MembershipRole
from .permissions import require_membership
from rest_framework.exceptions import PermissionDenied

class IsolationTests(TestCase):
    def setUp(self):
        self.user = get_user_model().objects.create_user("resident@example.test", "test-only-pass-123")
        self.a = Society.objects.create(name="A", slug="a")
        self.b = Society.objects.create(name="B", slug="b")
        self.member = Membership.objects.create(user=self.user, society=self.a, status="active")
        MembershipRole.objects.create(membership=self.member, role="resident")
        self.client.force_login(self.user)

    def test_list_only_active_membership(self):
        Membership.objects.create(user=self.user, society=self.b, status="pending")
        result = self.client.get("/api/v1/me/societies/")
        self.assertEqual(result.status_code, 200)
        self.assertEqual([s["id"] for s in result.json()], [str(self.a.id)])

    def test_cross_tenant_not_found(self):
        self.assertEqual(self.client.get(f"/api/v1/societies/{self.b.id}/").status_code, 404)
        self.assertEqual(self.client.get(f"/api/v1/societies/{self.a.id}/").status_code, 200)

    def test_role_denial(self):
        with self.assertRaises(PermissionDenied):
            require_membership(self.user, self.a.id, ["society_admin"])

    def test_suspended_society_hidden(self):
        self.a.status = "suspended"
        self.a.save()
        self.assertEqual(self.client.get(f"/api/v1/societies/{self.a.id}/").status_code, 404)

    def test_unauthenticated_access_denied(self):
        self.client.logout()
        self.assertIn(self.client.get("/api/v1/me/societies/").status_code, [401, 403])

    def test_login_csrf_and_logout(self):
        client = Client(enforce_csrf_checks=True)
        payload = {"email": self.user.email, "password": "test-only-pass-123"}
        self.assertEqual(client.post("/api/v1/auth/login/", payload, content_type="application/json").status_code, 403)
        client.get("/api/v1/auth/csrf/")
        token = client.cookies["csrftoken"].value
        self.assertEqual(client.post("/api/v1/auth/login/", payload, content_type="application/json", HTTP_X_CSRFTOKEN=token).status_code, 200)
        self.assertEqual(client.get("/api/v1/me/").status_code, 200)
        self.assertEqual(client.post("/api/v1/auth/logout/").status_code, 403)
        token = client.cookies["csrftoken"].value
        self.assertEqual(client.post("/api/v1/auth/logout/", HTTP_X_CSRFTOKEN=token).status_code, 200)
