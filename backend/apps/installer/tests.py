from django.contrib.auth import get_user_model
from django.test import Client, TestCase, override_settings
from apps.societies.models import Membership, Society
from .models import Installation

TOKEN = "test-token-only-9f8c0fbc70faf79e631f"


@override_settings(CHS_SETUP_TOKEN=TOKEN)
class InstallerTests(TestCase):
    def setUp(self):
        self.client = Client(enforce_csrf_checks=True)
        self.client.get("/api/v1/auth/csrf/")
        self.csrf = self.client.cookies["csrftoken"].value
        self.payload = {"application_name":"CHS App","society_name":"Example Society","society_slug":"example",
                        "timezone":"Asia/Kolkata","currency":"INR","email":"admin@example.test",
                        "password":"A-strong-setup!1234","confirm_password":"A-strong-setup!1234"}

    def post(self, endpoint="complete", token=TOKEN, payload=None, csrf=True):
        headers = {"HTTP_X_SETUP_TOKEN":token}
        if csrf:
            headers["HTTP_X_CSRFTOKEN"] = self.csrf
        return self.client.post(f"/api/v1/install/{endpoint}/", self.payload if payload is None else payload,
                                content_type="application/json", **headers)

    def test_status_ready(self):
        self.assertEqual(self.client.get("/api/v1/install/status/").json()["state"], "available")
        self.assertEqual(self.post("check").status_code, 200)

    def test_missing_or_wrong_token(self):
        for token in ["", "wrong"]:
            self.assertEqual(self.post(token=token).status_code, 403)
        self.assertFalse(get_user_model().objects.exists())

    def test_csrf_required(self):
        self.assertEqual(self.post(csrf=False).status_code, 403)

    @override_settings(CHS_SETUP_TOKEN="")
    def test_disabled_by_default(self):
        self.assertEqual(self.client.get("/api/v1/install/status/").json()["state"], "disabled")
        self.assertEqual(self.post().status_code, 403)

    def test_invalid_form_atomic(self):
        payload = dict(self.payload, confirm_password="mismatch")
        self.assertEqual(self.post(payload=payload).status_code, 400)
        self.assertFalse(get_user_model().objects.exists())
        self.assertFalse(Society.objects.exists())
        self.assertIsNone(Installation.objects.get(pk=1).installed_at)

    def test_install_and_lock(self):
        self.assertEqual(self.post().status_code, 201)
        user = get_user_model().objects.get()
        self.assertTrue(user.is_superuser)
        self.assertTrue(user.check_password(self.payload["password"]))
        membership = Membership.objects.get(user=user)
        self.assertEqual(membership.roles.get().role, "society_admin")
        self.assertEqual(self.client.get("/api/v1/install/status/").json()["state"], "installed")
        self.assertEqual(self.post().status_code, 409)
        self.assertEqual(self.post("check").status_code, 409)
        self.assertEqual(get_user_model().objects.count(), 1)

    def test_existing_account_never_taken_over(self):
        get_user_model().objects.create_user("existing@example.test", "secret-password")
        self.assertEqual(self.client.get("/api/v1/install/status/").json()["state"], "installed")
        self.assertEqual(self.post().status_code, 409)
        self.assertEqual(get_user_model().objects.count(), 1)

    def test_existing_society_never_taken_over(self):
        Society.objects.create(name="Existing", slug="existing")
        self.assertEqual(self.post().status_code, 409)
