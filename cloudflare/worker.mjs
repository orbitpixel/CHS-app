import { DurableObject } from "cloudflare:workers";
import { containerEnvironment, forwardRequest, setupAuthorized, validOrigin } from "./config.mjs";

const PORT = 8000;
const IDLE_MS = 120_000;
const unavailable = () => new Response("CHS App is temporarily unavailable. Try again shortly.", {
  status: 503, headers: {"Cache-Control": "no-store", "Retry-After": "10"},
});

export class CHSContainer extends DurableObject {
  starting;
  constructor(ctx, env) {
    super(ctx, env);
    if (ctx.container?.running) {
      void ctx.blockConcurrencyWhile(() => ctx.container.setInactivityTimeout(IDLE_MS));
    }
  }

  async ensureReady() {
    const runtime = this.ctx.container;
    const config = containerEnvironment(this.env);
    if (!runtime.running) {
      runtime.start({image: runtime.images.base, instance: "basic", enableInternet: true, env: config});
    }
    await runtime.setInactivityTimeout(IDLE_MS);
    const port = runtime.getTcpPort(PORT);
    for (let tries = 0; tries < 100; tries++) {
      try {
        const probe = await port.fetch("http://container/api/v1/health/", {
          headers: {"x-forwarded-host": config.DJANGO_ALLOWED_HOSTS, "x-forwarded-proto": "https"},
          redirect: "manual", signal: AbortSignal.timeout(1000),
        });
        await probe.body?.cancel();
        if (probe.ok) return;
      } catch {
        // Cold starts and migration startup can take time; only readiness probes retry.
      }
      await scheduler.wait(250);
    }
    throw new Error("Container not ready");
  }

  async fetch(request) {
    try {
      this.starting ??= this.ensureReady().finally(() => { this.starting = undefined; });
      await this.starting;
      return await this.ctx.container.getTcpPort(PORT)
        .fetch(forwardRequest(request, this.env.CHS_PUBLIC_HOST.toLowerCase()));
    } catch {
      // Do not serialize exceptions or request/secret contents to callers or logs.
      return unavailable();
    }
  }
}

export default {
  async fetch(request, env) {
    try {
      containerEnvironment(env);
    } catch {
      return unavailable();
    }
    if (!validOrigin(request, env)) return new Response("Not found", {status: 404});
    // This edge gate takes effect even while an older container is still warm.
    if (!setupAuthorized(request, env)) {
      return new Response(JSON.stringify({code: "SETUP_DENIED", message: "Setup is disabled."}),
        {status: 403, headers: {"Content-Type": "application/json", "Cache-Control": "no-store"}});
    }
    try {
      const result = await env.CHS_CONTAINER.getByName("chs-singleton").fetch(request);
      if (new URL(request.url).pathname.startsWith("/static/")) return result;
      const response = new Response(result.body, result);
      response.headers.set("Cache-Control", "no-store");
      return response;
    } catch {
      return unavailable();
    }
  },
};
