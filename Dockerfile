FROM node:22-bookworm-slim AS frontend
WORKDIR /build
COPY frontend/package*.json ./
RUN npm ci
COPY frontend/ .
RUN npm run build

FROM python:3.12-slim-bookworm
ENV PYTHONUNBUFFERED=1 PYTHONDONTWRITEBYTECODE=1
WORKDIR /app
COPY backend/requirements.lock .
RUN pip install --no-cache-dir -r requirements.lock
COPY backend/ .
RUN python manage.py collectstatic --noinput --settings=config.settings.dev
COPY --from=frontend /build/dist/ /app/staticfiles/
COPY infra/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh && useradd --system --uid 10001 --create-home chs && chown -R chs:chs /app
USER chs
EXPOSE 8000
ENTRYPOINT ["/entrypoint.sh"]
