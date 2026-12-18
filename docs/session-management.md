# Four-hour sessions
All CHS logins have an absolute four-hour lifetime measured from successful authentication, not from the last activity. The browser receives a four-hour HTTP-only, SameSite=Strict session cookie (Secure over HTTPS). Normal page use does not extend the deadline. On server-side expiry, credentials, selected society and CSRF token are cleared and the session ID is rotated. An expired protected page or stale form redirects to sign-in; stale forms are not replayed and no changes are saved. Private file and API endpoints still reject anonymous or unauthorized access with 403.

An authenticated page uses a client-side countdown to return to sign-in near the deadline, even when idle. Browser suspension can delay client navigation; the server always enforces the four-hour limit on requests.

CHS stores session files in `config/.sessions/`, created automatically by PHP and excluded from Git. This directory inherits the private config directory's access restrictions and must be writable by the PHP server user. In production, point the web root at `public/`. Set appropriate directory permissions; do not expose or share session files. GC is configured for four hours in this dedicated directory, independent of other PHP apps that may use a shorter default. Existing sessions created before this change may require a one-time new login.

Manual logout still destroys the session. Security credential revocation and role authorization continue to apply immediately.
