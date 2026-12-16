from zoneinfo import ZoneInfo, ZoneInfoNotFoundError
from django import forms
from django.contrib.auth import get_user_model
from django.contrib.auth.password_validation import validate_password


class InstallationForm(forms.Form):
    application_name = forms.CharField(max_length=100)
    society_name = forms.CharField(max_length=180)
    society_slug = forms.SlugField(max_length=50)
    timezone = forms.CharField(max_length=64, initial="Asia/Kolkata")
    currency = forms.ChoiceField(choices=[("INR", "INR"), ("USD", "USD"), ("EUR", "EUR"), ("GBP", "GBP")])
    email = forms.EmailField(max_length=254)
    password = forms.CharField(min_length=12, max_length=128, strip=False)
    confirm_password = forms.CharField(max_length=128, strip=False)

    def clean_timezone(self):
        value = self.cleaned_data["timezone"]
        try:
            ZoneInfo(value)
        except (ZoneInfoNotFoundError, ValueError):
            raise forms.ValidationError("Choose a valid IANA time zone.")
        return value

    def clean_email(self):
        return self.cleaned_data["email"].strip().lower()

    def clean(self):
        cleaned = super().clean()
        if "password" in cleaned:
            if cleaned.get("password") != cleaned.get("confirm_password"):
                self.add_error("confirm_password", "Passwords must match.")
            user = get_user_model()(email=cleaned.get("email", ""))
            try:
                validate_password(cleaned["password"], user)
            except forms.ValidationError as error:
                self.add_error("password", error)
        return cleaned
