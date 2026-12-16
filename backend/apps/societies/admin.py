from django.contrib import admin
from .models import Membership, MembershipRole, Society

class MembershipRoleInline(admin.TabularInline):
    model = MembershipRole
    extra = 0

@admin.register(Membership)
class MembershipAdmin(admin.ModelAdmin):
    list_display = ("user", "society", "status")
    list_filter = ("status", "society")
    inlines = [MembershipRoleInline]

@admin.register(Society)
class SocietyAdmin(admin.ModelAdmin):
    list_display = ("name", "slug", "status")
    list_filter = ("status",)
