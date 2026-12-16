from django.db import models


class Installation(models.Model):
    """A single, persistent install lock seeded by migration."""
    id = models.PositiveSmallIntegerField(primary_key=True, default=1, editable=False)
    application_name = models.CharField(max_length=100, default="CHS App")
    installed_at = models.DateTimeField(null=True, editable=False)

    class Meta:
        constraints = [models.CheckConstraint(condition=models.Q(id=1), name="installation_singleton")]
