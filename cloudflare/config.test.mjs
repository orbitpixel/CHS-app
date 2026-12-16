import { test } from "node:test";
import assert from "node:assert/strict";
import { containerEnvironment, forwardRequest, setupEnabled, setupMutation, setupAuthorized, validOrigin } from "./config.mjs";

const env = {CHS_PUBLIC_HOST:"chs.example.test", DJANGO_SECRET_KEY:"x".repeat(60),
  POSTGRES_HOST:"db.example.test", POSTGRES_DB:"chs", POSTGRES_USER:"chs", POSTGRES_PASSWORD:"placeholder",
  CHS_SETUP_TOKEN:"z".repeat(40), UNRELATED_SECRET:"do-not-pass"};

test("passes only server allowlist and uses HTTPS settings", () => {
  const result = containerEnvironment(env);
  assert.equal(result.DJANGO_SETTINGS_MODULE, "config.settings.cloudflare");
  assert.equal(result.DJANGO_CSRF_TRUSTED_ORIGINS,"https://chs.example.test");
  assert.equal(result.POSTGRES_PORT,"5432");
  assert.equal(result.CHS_SETUP_TOKEN,env.CHS_SETUP_TOKEN);
  assert.ok(!("UNRELATED_SECRET" in result));
});
test("fails closed for missing values, weak secret, malformed host and bad port", () => {
  for (const changes of [{POSTGRES_PASSWORD:""},{DJANGO_SECRET_KEY:"weak"},{CHS_PUBLIC_HOST:"https://chs.example.test"},{CHS_PUBLIC_HOST:"*"},{POSTGRES_PORT:"65536"}]) {
    assert.throws(()=>containerEnvironment({...env,...changes}));
  }
});
test("only canonical HTTPS requests accepted", () => {
  assert.ok(validOrigin(new Request("https://chs.example.test/install/"),env));
  assert.ok(!validOrigin(new Request("http://chs.example.test/install/"),env));
  assert.ok(!validOrigin(new Request("https://other.example.test/"),env));
});
test("proxy replaces spoofed headers and preserves auth, CSRF, origin and body", async () => {
  const source = new Request("https://chs.example.test/api/v1/auth/login/?next=1", {method:"POST",body:"{}",headers:{
    "x-forwarded-host":"evil.example.test","x-forwarded-proto":"http","forwarded":"proto=http",
    "cookie":"sessionid=test","x-csrftoken":"csrf","origin":"https://chs.example.test","content-type":"application/json"}});
  const forwarded = forwardRequest(source,env.CHS_PUBLIC_HOST);
  assert.equal(forwarded.url,"http://container/api/v1/auth/login/?next=1");
  assert.equal(forwarded.headers.get("x-forwarded-host"),env.CHS_PUBLIC_HOST);
  assert.equal(forwarded.headers.get("x-forwarded-proto"),"https");
  assert.equal(forwarded.headers.get("forwarded"),null);
  assert.equal(forwarded.headers.get("cookie"),"sessionid=test");
  assert.equal(forwarded.headers.get("x-csrftoken"),"csrf");
  assert.equal(forwarded.headers.get("origin"),"https://chs.example.test");
  assert.equal(await forwarded.text(),"{}");
});
test("setup gate defaults disabled and recognizes both endpoints", () => {
  assert.ok(!setupEnabled({...env, CHS_SETUP_TOKEN:"disabled"}));
  assert.equal(containerEnvironment({...env, CHS_SETUP_TOKEN:"disabled"}).CHS_SETUP_TOKEN,"");
  assert.ok(setupMutation(new Request("https://chs.example.test/api/v1/install/complete/")));
  assert.ok(setupMutation(new Request("https://chs.example.test/api/v1/install/check")));
  assert.ok(!setupMutation(new Request("https://chs.example.test/api/v1/install/status/")));
});

test("edge denies stale setup tokens even for encoded paths", () => {
  const route = "https://chs.example.test/api/v1/install/complete/";
  const req = new Request(route,{headers:{"X-Setup-Token":env.CHS_SETUP_TOKEN}});
  assert.ok(setupAuthorized(req,env));
  assert.ok(!setupAuthorized(req,{...env,CHS_SETUP_TOKEN:"disabled"}));
  assert.ok(!setupAuthorized(req,{...env,CHS_SETUP_TOKEN:"n".repeat(40)}));
  assert.ok(!setupAuthorized(new Request(route),env));
  assert.ok(!setupAuthorized(new Request(route.replace("complete","%63omplete"),{headers:{"X-Setup-Token":env.CHS_SETUP_TOKEN}}),{...env,CHS_SETUP_TOKEN:"disabled"}));
});
