const REQUIRED = ["CHS_PUBLIC_HOST", "DJANGO_SECRET_KEY", "POSTGRES_HOST", "POSTGRES_DB", "POSTGRES_USER", "POSTGRES_PASSWORD"];

export function containerEnvironment(env) {
  for (const key of REQUIRED) {
    if (typeof env[key] !== "string" || !env[key].trim()) throw new Error("Incomplete server configuration");
  }
  const host = env.CHS_PUBLIC_HOST.toLowerCase();
  if (!/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(host)) {
    throw new Error("Invalid public host");
  }
  const port = env.POSTGRES_PORT || "5432";
  if (!/^\d{1,5}$/.test(port) || Number(port) < 1 || Number(port) > 65535 ||
      env.DJANGO_SECRET_KEY.length < 50) throw new Error("Invalid server configuration");
  return {
    DJANGO_SETTINGS_MODULE: "config.settings.cloudflare",
    DJANGO_SECRET_KEY: env.DJANGO_SECRET_KEY,
    DJANGO_ALLOWED_HOSTS: host,
    DJANGO_CSRF_TRUSTED_ORIGINS: "https://" + host,
    DJANGO_TRUST_PROXY: "1",
    POSTGRES_HOST: env.POSTGRES_HOST,
    POSTGRES_PORT: port,
    POSTGRES_DB: env.POSTGRES_DB,
    POSTGRES_USER: env.POSTGRES_USER,
    POSTGRES_PASSWORD: env.POSTGRES_PASSWORD,
    CHS_SETUP_TOKEN: setupEnabled(env) ? env.CHS_SETUP_TOKEN : "",
    GUNICORN_WORKERS: "2",
  };
}
export function setupEnabled(env) {
  return typeof env.CHS_SETUP_TOKEN === "string" && env.CHS_SETUP_TOKEN.length >= 32;
}
export function validOrigin(request, env) {
  const url = new URL(request.url);
  return url.protocol === "https:" && url.host === env.CHS_PUBLIC_HOST?.toLowerCase();
}
export function forwardRequest(request, host) {
  const url = new URL(request.url);
  url.protocol = "http:";
  url.host = "container";
  const headers = new Headers(request.headers);
  for (const key of [...headers.keys()]) {
    if (key === "forwarded" || key === "host" || key.startsWith("x-forwarded-")) headers.delete(key);
  }
  headers.set("x-forwarded-host", host);
  headers.set("x-forwarded-proto", "https");
  return new Request(url, {method: request.method, headers, body: request.body, duplex: "half", redirect: "manual"});
}
export function setupMutation(request) {
  const path = new URL(request.url).pathname.replace(/\/+$/, "");
  return ["/api/v1/install/check", "/api/v1/install/complete"].includes(path);
}

export function setupAuthorized(request, env) {
  if (!setupMutation(request) && !request.headers.has("x-setup-token")) return true;
  return setupEnabled(env) && request.headers.get("x-setup-token") === env.CHS_SETUP_TOKEN;
}
