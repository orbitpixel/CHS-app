import uuid
from django.conf import settings
from django.db import migrations, models
import django.db.models.deletion


class Migration(migrations.Migration):
    initial = True
    dependencies = [migrations.swappable_dependency(settings.AUTH_USER_MODEL)]
    operations = [
        migrations.CreateModel(
            name="Society",
            fields=[
                ("id", models.UUIDField(default=uuid.uuid4, editable=False, primary_key=True, serialize=False)),
                ("name", models.CharField(max_length=180)),
                ("slug", models.SlugField(unique=True)),
                ("status", models.CharField(choices=[("active","Active"),("suspended","Suspended"),("archived","Archived")], default="active", max_length=12)),
                ("timezone", models.CharField(default="Asia/Kolkata", max_length=64)),
                ("currency", models.CharField(default="INR", max_length=3)),
                ("created_at", models.DateTimeField(auto_now_add=True)),
                ("updated_at", models.DateTimeField(auto_now=True)),
            ],
        ),
        migrations.CreateModel(
            name="Membership",
            fields=[
                ("id", models.UUIDField(default=uuid.uuid4, editable=False, primary_key=True, serialize=False)),
                ("status", models.CharField(choices=[("invited","Invited"),("pending","Pending"),("active","Active"),("inactive","Inactive")], default="pending", max_length=12)),
                ("created_at", models.DateTimeField(auto_now_add=True)),
                ("updated_at", models.DateTimeField(auto_now=True)),
                ("society", models.ForeignKey(on_delete=django.db.models.deletion.PROTECT, related_name="memberships", to="societies.society")),
                ("user", models.ForeignKey(on_delete=django.db.models.deletion.PROTECT, related_name="memberships", to=settings.AUTH_USER_MODEL)),
            ],
            options={"constraints": [models.UniqueConstraint(fields=("society","user"), name="membership_society_user_unique")]},
        ),
        migrations.CreateModel(
            name="MembershipRole",
            fields=[
                ("id", models.BigAutoField(auto_created=True, primary_key=True, serialize=False, verbose_name="ID")),
                ("role", models.CharField(choices=[("society_admin","Society admin"),("treasurer","Treasurer"),("committee","Committee member"),("resident","Resident"),("security","Security staff"),("maintenance","Maintenance staff")], max_length=20)),
                ("membership", models.ForeignKey(on_delete=django.db.models.deletion.CASCADE, related_name="roles", to="societies.membership")),
            ],
            options={"constraints": [models.UniqueConstraint(fields=("membership","role"), name="membership_role_unique")]},
        ),
    ]
