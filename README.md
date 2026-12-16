# CHS App

Cooperative Housing Society Application — multi-tenant SaaS foundation.

## Phase 1 (initial increment)
React + TypeScript + Tailwind frontend, Django REST Framework backend, PostgreSQL configuration, email login, CSRF-protected sessions, society membership and role models, membership-scoped API, initial migrations and CI. No payment, billing, resident or other operational modules are implemented yet.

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

Development settings default to SQLite when POSTGRES_DB is unset. To use PostgreSQL, create a database/user and copy the root .env.example to .env, fill a unique local password and export the variables in your shell before starting Django. Never commit that file. Django does not automatically load .env.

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
