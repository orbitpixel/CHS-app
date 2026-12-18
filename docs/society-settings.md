# Society settings and branding

Select the society, then sign in with a **society administrator** membership. Open **Society Settings** from the sidebar. Upload a PNG or JPEG logo up to 2 MB and 2048 × 2048 pixels. The preview shows the saved logo. Upload another image to replace it; Remove logo restores the original CHS mark. The logo preserves its aspect ratio and uses the same design system on desktop and mobile.

The selected society's logo replaces the CHS mark in the administrator sidebar, approved owner portal and security header. Before a society is known (sign-in, public registration or no selected society), the original application branding remains. The application name is unchanged.

Platform administrator status alone does not authorize editing a society logo: explicitly assign an active society administrator membership first. Managers, security personnel and flat owners cannot upload or remove a logo. Active members may fetch only logos of their authorized societies, through an authenticated image endpoint; raw image bytes are stored in MySQL, never in a publicly writable directory. File type, dimensions and byte size are checked on the server. No SVG or executable upload is accepted.

The additive schema bootstrap creates chs_society_logos automatically; existing data and roles are preserved. Back up the database before pulling the merged change. Ensure the PHP upload limits and MySQL packet limit permit 2 MB image files.
