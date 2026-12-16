"""Synthetic HTTP integration check. Run ONLY against an empty disposable installation."""
import http.cookiejar
import json
import os
import urllib.error
import urllib.request

base = os.environ.get("CHS_SMOKE_URL", "http://127.0.0.1:8080").rstrip("/")
token = os.environ["CHS_SETUP_TOKEN"]
cookies = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies))


def request(path, body=None, expected=200, setup=False, raw=False):
    headers = {"Accept": "application/json"}
    if body is not None:
        headers["Content-Type"] = "application/json"
        headers["X-CSRFToken"] = next(c.value for c in cookies if c.name == "csrftoken")
    if setup:
        headers["X-Setup-Token"] = token
    req = urllib.request.Request(base + path, headers=headers,
                                 data=None if body is None else json.dumps(body).encode())
    try:
        res = opener.open(req, timeout=10)
    except urllib.error.HTTPError as error:
        res = error
    with res:
        assert res.code == expected, (path, res.code, expected)
        content = res.read()
        return content if raw else json.loads(content)


html = request("/", raw=True).decode()
assert "/static/assets/" in html
asset = html.split('src="/static/assets/')[1].split('"')[0]
assert request("/static/assets/" + asset, raw=True)
assert request("/api/v1/install/status/")["state"] == "available"
request("/api/v1/auth/csrf/")
request("/api/v1/install/check/", {}, setup=True)
payload = {"application_name":"CHS Test","society_name":"Synthetic Society","society_slug":"synthetic",
           "timezone":"Asia/Kolkata","currency":"INR","email":"smoke@example.test",
           "password":"Synthetic-Only!26122026","confirm_password":"Synthetic-Only!26122026"}
request("/api/v1/install/complete/", payload, expected=201, setup=True)
assert request("/api/v1/install/status/")["state"] == "installed"
request("/api/v1/install/complete/", payload, expected=409, setup=True)
request("/api/v1/auth/login/", {"email":payload["email"],"password":payload["password"]})
assert request("/api/v1/me/societies/")[0]["slug"] == "synthetic"
request("/api/v1/auth/logout/", {})
print("Installer HTTP smoke test passed: frontend asset, setup, lock, login, society, logout.")
