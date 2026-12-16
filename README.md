# CHS App

Cooperative Housing Society Application — multi-tenant SaaS foundation.

## Phase 1 (initial increment)
React + TypeScript + Tailwind frontend, Django REST Framework backend, PostgreSQL configuration, email login, CSRF-protected sessions, society membership and role models, membership-scoped API, initial migrations and CI. Includes a first-run CMS installation wizard and Docker self-hosting package. No payment, billing, resident or other operational modules are implemented yet.

## CMS-style installation
Cloudflare Containers is an optional deployment target; see [Cloudflare deployment](docs/cloudflare.md). Docker Compose remains supported.
Use the [self-hosted installation guide](docs/installation.md) for Docker Compose, private browser setup, the first society and administrator, and installation locking.

## Local setup
Requirements: Python 3.12+, Node 22+, npm, PostgreSQL 16+ (or use SQLite for local smoke tests only).

```sh
cd backend
python -m venv .venv
source .venv/bin/activate
pip install -r requirements.lock
python manage.py migrate
python manage.py createsuperuser
python manage.py runserver
```

Development settings default to SQLite when POSTGRES_DB is unset. For PostgreSQL, create a database/user and export POSTGRES_DB, POSTGRES_USER, POSTGRES_PASSWORD, POSTGRES_HOST and POSTGRES_PORT. The root .env.example is the Docker template, not a development settings file. Never commit credentials. Django does not automatically load .env. For browser first-run setup instead of createsuperuser, set CHS_SETUP_TOKEN to a private random value of at least 32 characters, apply migrations and start the app.

In another terminal:
```sh
cd frontend
npm ci
npm run dev
```
Open http://localhost:5173. Vite proxies /api to Django at 127.0.0.1:8000. In /admin/ on Django, use a local superuser to create a society and active membership and assign roles. Only active members can read that society through the API. Admin is a trusted platform bootstrap tool; restrict it in production.

## Checks
```sh
cd backend
python manage.py check
python manage.py makemigrations --check --dry-run
python manage.py test
# in frontend:
npm run build
```

## Environments
Development settings are the local default. For staging/production use config.settings.production with mandatory secret, allowed hosts and PostgreSQL credentials, HTTPS and same-origin routing for /api and frontend assets. Do not expose Django's development server publicly. Deployment, MFA, throttling and monitoring are not configured by this initial increment.

See docs/architecture.md for boundaries, routes and next steps. Do not use real resident or payment information until security and privacy review.
