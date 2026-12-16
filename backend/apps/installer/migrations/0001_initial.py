from django.db import migrations, models
from django.utils import timezone


def seed_installation(apps, schema_editor):
    alias = schema_editor.connection.alias
    existing = apps.get_model("accounts", "User").objects.using(alias).exists() or apps.get_model("societies", "Society").objects.using(alias).exists()
    apps.get_model("installer", "Installation").objects.using(alias).get_or_create(id=1, defaults={"installed_at": timezone.now() if existing else None})


class Migration(migrations.Migration):
    initial = True
    dependencies = [("accounts", "0001_initial"), ("societies", "0001_initial")]
    operations = [
        migrations.CreateModel(
            name="Installation",
            fields=[
                ("id", models.PositiveSmallIntegerField(default=1, editable=False, primary_key=True, serialize=False)),
                ("application_name", models.CharField(default="CHS App", max_length=100)),
                ("installed_at", models.DateTimeField(editable=False, null=True)),
            ],
            options={"constraints": [models.CheckConstraint(condition=models.Q(id=1), name="installation_singleton")]},
        ),
        migrations.RunPython(seed_installation, migrations.RunPython.noop),
    ]
