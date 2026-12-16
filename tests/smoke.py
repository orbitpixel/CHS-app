"""Run only against a fresh disposable database and private local PHP server."""
import html
import http.cookiejar
import re
import urllib.error
import urllib.parse
import urllib.request

base = "http://127.0.0.1:8099/"
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None
cookies = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies), NoRedirect())

def request(path, data=None, expected=200):
    req = urllib.request.Request(base+path, data=None if data is None else urllib.parse.urlencode(data).encode())
    try:
        res = opener.open(req, timeout=15)
    except urllib.error.HTTPError as exc:
        res = exc
    with res:
        body=res.read().decode()
        assert res.code == expected, (path,res.code,expected,body[:500])
        return body

def csrf(body):
    return html.unescape(re.search(r'name="csrf" value="([^"]+)"',body).group(1))

form=request("install.php")
token=csrf(form)
payload={"csrf":token,"setup_token":"ci-only-setup-token-12345678901234567890","application_name":"Synthetic CHS","society_name":"Synthetic Society","society_slug":"synthetic","timezone":"Asia/Kolkata","currency":"INR","email":"admin@example.test","password":"Synthetic-Only!12345","confirm_password":"Synthetic-Only!12345"}
request("install.php",dict(payload,setup_token="wrong"),403)
request("install.php",dict(payload,csrf="wrong"),403)
request("install.php",dict(payload,confirm_password="wrong"))
request("install.php",payload,303)
request("install.php",payload,303)
login=request("index.php")
request("index.php",{"csrf":csrf(login),"email":payload["email"],"password":"wrong"},401)
request("index.php",{"csrf":csrf(login),"email":payload["email"],"password":payload["password"]},303)
dashboard=request("index.php")
assert "Synthetic Society" in dashboard
token=csrf(dashboard)
request("select-society.php",{"csrf":token,"society_id":"9999"},404)
request("admin.php",{"csrf":token,"action":"create_society","name":"Other Society","slug":"other","timezone":"Asia/Kolkata","currency":"INR"},303)
admin=request("admin.php")
assert "Other Society" in admin
assert "Other Society" not in request("index.php")
other_id=re.search(r'<option value="(\d+)">Other Society</option>',admin).group(1)
request("admin.php",{"csrf":token,"action":"grant_membership","email":"resident@example.test","password":"Synthetic-Resident!123","society_id":other_id,"role":"resident"},303)
request("logout.php",{"csrf":token},303)
login=request("index.php")
request("index.php",{"csrf":csrf(login),"email":"resident@example.test","password":"Synthetic-Resident!123"},303)
resident=request("index.php")
assert "Other Society" in resident and "Synthetic Society" not in resident
request("admin.php",expected=403)
request("select-society.php",{"csrf":csrf(resident),"society_id":"1"},404)
request("logout.php",{"csrf":csrf(resident)},303)
assert "Sign in" in request("index.php")
print("MySQL HTTP smoke passed: install, lock, CSRF, login, platform admin, tenant isolation, logout.")
