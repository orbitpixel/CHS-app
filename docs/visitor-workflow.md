# Visitor workflow

Security signs in using the existing credentials supplied by a manager or administrator. The mobile visitor screen accepts visitor name, phone, property (or a named common-area destination), purpose, and one attached or captured photo. The server continues to watermark the photo with the society-local registration time and stores it in MySQL.

The daily log uses the society time zone, filtered by check-in date. Security cannot access earlier completed visits or their photos, even via a direct photo URL. Administrators and managers can select a visit date or all dates, then search and filter. The on-premises count covers all open visits, including overnight visits.

The Security notification queue refreshes every 30 seconds while the visitor screen is active. Unclosed delivery/service visits are due at 60 minutes; all still-open visits from earlier dates are also shown separately from the daily log so the guard can check them out. The queue does not send OS push notifications when the application is closed. It requires no new database migration or external services. HTTPS is recommended for reliable mobile camera use.

The visitor log shows the account that registered each visit: the linked staff name and username, or the login email for non-staff administrator/manager accounts. This is resolved from the saved check-in user ID, even for inactive staff; changes to staff profile names/usernames are reflected in previous records.

Security has exactly two application screens: Register visitor (default after login) and Today's visitor log. Notifications are accessed through the header on either screen; the header badge counts pending notification items, including overnight checkouts. Direct dashboard requests redirect to visitor registration. Admin and Manager keep the combined visitor management screen.
