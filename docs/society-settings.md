# Society settings and branding

On first-time setup, CHS creates the initial society from the configured society name. The application no longer offers a Create Society form or action. Existing societies, their memberships and the ability to select an authorized society are retained.

Open **Society Settings** from the selected society's admin or manager sidebar. Update the society name, government-issued registration number, registered address, city, state, PIN/postal code, official phone and email, and contact person. The society name is updated in the existing society record; other profile fields are stored separately. Only the name is required. The internal application registration identifier is read-only and continues to be used for owner registrations. GST/tax credentials, billing currency, timezone and existing property records are not modified by this profile form.

The logo is uploaded separately. Choose a PNG or JPEG up to 2 MB and 2048 × 2048 pixels. The preview shows the saved logo. Upload another image to replace it; Remove logo restores the original CHS mark. The logo preserves its aspect ratio and is used throughout authorized society workspaces.

Only active society administrators and managers may edit profile details and branding for their selected society. Platform administrator status alone does not authorize these changes. Security staff, residents and flat owners cannot edit settings. All changes require a valid CSRF token and matching society selection; uploads validate MIME type, dimensions and size on the server. Profile data is stored in MySQL with the last editor and update time.

The additive `chs_society_profiles` table is automatically created by the existing schema initializer on upgrade. Existing logos, society IDs, internal identifiers, owners, units and financial records remain unchanged. Back up the database before deploying any schema upgrade.
