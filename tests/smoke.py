"""Disposable local MySQL only. Never use real credentials or records."""
import html, http.cookiejar, re, urllib.error, urllib.parse, urllib.request, struct, zlib, subprocess
base="http://127.0.0.1:8099/"
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None
cookies=http.cookiejar.CookieJar()
opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies),NoRedirect())
def png_fixture():
    def chunk(kind,data):return struct.pack(">I",len(data))+kind+data+struct.pack(">I",zlib.crc32(kind+data)&0xffffffff)
    w,h=320,240
    return b"\x89PNG\r\n\x1a\n"+chunk(b"IHDR",struct.pack(">IIBBBBB",w,h,8,2,0,0,0))+chunk(b"IDAT",zlib.compress((b"\0"+b"\x40\x80\xa0"*w)*h))+chunk(b"IEND",b"")
def request(path,data=None,expected=200,photo=None,raw=False,photo_field="visitor_photo",location=None):
    if photo is None:
        req=urllib.request.Request(base+path,data=None if data is None else urllib.parse.urlencode(data).encode())
    else:
        boundary="CHSTestBoundary987654321"
        parts=[]
        for k,v in data.items():
            parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode())
        parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{photo_field}"; filename="synthetic.png"\r\nContent-Type: image/png\r\n\r\n'.encode()+photo+b"\r\n")
        parts.append(f"--{boundary}--\r\n".encode())
        req=urllib.request.Request(base+path,data=b"".join(parts),headers={"Content-Type":"multipart/form-data; boundary="+boundary})
    try: res=opener.open(req,timeout=15)
    except urllib.error.HTTPError as exc: res=exc
    with res:
        body=res.read(); body=body if raw else body.decode()
        assert res.code==expected,(path,res.code,expected,body[:300])
        if location is not None: assert res.headers.get("Location")==location,(path,res.headers.get("Location"),location)
        return body
def get_id(body,name="id"):
    return html.unescape(re.search(r'name="'+name+r'" value="([^"]+)"',body).group(1))
def csrf(body): return get_id(body,"csrf")
def login(email,password,security=False):
    body=request("index.php")
    request("index.php",dict(csrf=csrf(body),email=email,password=password),303,location="visitors.php" if security else "index.php")
    if security:
        request("index.php",expected=303,location="visitors.php")
        return request("visitors.php")
    return request("index.php")
def post(page,action,expected=303,**fields):
    photo=png_fixture() if page=="visitors" and action=="check_in" else None
    return request(page+".php",dict(csrf=token,society_id=sid,action=action,**fields),expected,photo=photo)
email="admin@example.test";password="Synthetic-Only!12345"
initial=request("index.php")
assert "Sign in" in initial and "Installation token" not in initial
request("visitors.php",expected=403)
request("index.php",dict(csrf=csrf(initial),email=email,password="wrong"),401)
dash=login(email,password)
assert "Synthetic Society" in dash and "Property Management" in dash
token=csrf(dash);sid=get_id(dash,"society_id")
request("select-society.php",dict(csrf=token,society_id=sid),303)
# Properties, uniqueness, owner/occupancy history and linked visitors.
post("properties","create",wing="A",floor_no="1",flat_number="101",unit_type="flat",area_sqft="800")
post("properties","create",409,wing="a",floor_no="2",flat_number="101",unit_type="flat")
props=request("properties.php?status=vacant");assert "<td>A</td><td>Floor 1</td><td>101</td>" in props
unit=get_id(props)
post("residents","create",name="Test <Owner>",email="owner@example.test",phone="1234567890")
res=request("residents.php");assert "Test &lt;Owner&gt;" in res
resident=get_id(res)
post("residents","assign",resident_id=resident,unit_id=unit,relationship="owner",lives_here="0")
post("residents","assign",409,resident_id=resident,unit_id=unit,relationship="owner",lives_here="0")
assert "<td>A</td><td>Floor 1</td><td>101</td>" in request("properties.php?status=vacant")
post("properties","status",400,id=unit,record_status="inactive")
res=request("residents.php")
aid=re.search(r'name="action" value="end_assignment"><input type="hidden" name="id" value="(\d+)"',res).group(1)
post("residents","end_assignment",id=aid)
post("residents","assign",resident_id=resident,unit_id=unit,relationship="owner",lives_here="1")
assert "<td>A</td><td>Floor 1</td><td>101</td>" in request("properties.php?status=occupied")
request("visitors.php",dict(csrf=token,society_id=sid,action="check_in",name="No Photo",phone="1234567890",unit_id=unit,purpose="guest"),400)
request("visitors.php",dict(csrf=token,society_id=sid,action="check_in",name="Invalid Photo",phone="1234567890",unit_id=unit,purpose="guest"),400,photo=b"not an image")
post("visitors","check_in",name="Linked Visitor",phone="1234567890",unit_id=unit,purpose="guest")
vis=request("visitors.php?status=inside");assert "Linked Visitor" in vis and "A / 101" in vis
assert "<td>admin@example.test</td>" in vis and "Checked in by" in vis
vid=get_id(vis)
photo_url="visitor-photo.php?id="+vid
assert request(photo_url,raw=True).startswith(b"\xff\xd8")
assert "No Photo" not in vis and "Invalid Photo" not in vis
assert 'id="visitor-photo-dialog"' in vis and 'aria-controls="visitor-photo-dialog"' in vis and 'aria-label="Close photo"' in vis
post("visitors","check_out",id=vid)
post("visitors","check_out",409,id=vid)
# Simulate upgrading a pre-floor installation after linked resident and visitor records exist.
subprocess.check_call(["php","tests/property-floor-migration.php"])
legacy=request("properties.php?floor_filter=unset&status=occupied")
assert "<td>A</td><td>Not set</td><td>101</td>" in legacy and get_id(legacy)==unit
assert "A / 101" in request("residents.php")
assert "A / 101" in request("visitors.php?status=departed")
post("properties","edit",id=unit,wing="B",floor_no="1",flat_number="101",unit_type="flat")
post("properties","create",400,wing="A",flat_number="201",unit_type="flat")
post("properties","create",400,wing="",floor_no="2",flat_number="201",unit_type="flat")
post("properties","create",400,wing="A",floor_no="1.5",flat_number="201",unit_type="flat")
post("properties","create",wing="A",floor_no="0",flat_number="G01",unit_type="flat")
post("properties","create",wing="A",floor_no="-1",flat_number="B01",unit_type="shop")
post("properties","create",wing="C",floor_no="1",flat_number="101",unit_type="flat")
assert "<td>A</td><td>Ground floor</td><td>G01</td>" in request("properties.php?wing_filter=A&floor_filter=0")
filtered=request("properties.php?wing_filter=A&floor_filter=-1")
assert "<td>A</td><td>Basement 1</td><td>B01</td>" in filtered and "<td>G01</td>" not in filtered
assert "<td>B</td><td>Floor 1</td><td>101</td>" in request("properties.php?wing_filter=B&floor_filter=1&status=occupied")
assert "<optgroup label=\"B\">" in request("visitors.php") and "B / 101 (Floor 1)" in request("residents.php")
assert "A / 101" in request("visitors.php?status=departed")
post("staff","create",name="Security Officer",staff_role="security",shift="Morning")
staff=get_id(request("staff.php"))
post("staff","edit",id=staff,name="Maintenance Officer",staff_role="maintenance",shift="Night")
post("staff","status",id=staff,record_status="inactive")
assert "Maintenance Officer" in request("staff.php?status=inactive")
post("staff","status",id=staff,record_status="active")
# CSRF and tenant isolation.
request("visitors.php",dict(csrf="wrong",society_id=sid,action="check_in",name="Bad",destination="Gate",purpose="guest"),403)
request("admin.php",dict(csrf=token,action="create_society",name="Other Society",slug="other",timezone="Asia/Kolkata",currency="INR"),303)
other=re.search(r'<option value="(\d+)">Other Society</option>',request("admin.php")).group(1)
request("admin.php",dict(csrf=token,action="grant_membership",email=email,password="",society_id=other,role="society_admin"),303)
request("select-society.php",dict(csrf=token,society_id=other),303)
assert "Maintenance Officer" not in request("staff.php")
assert "<td>101</td>" not in request("properties.php?wing_filter=B&floor_filter=1")
request("properties.php?edit="+unit,expected=404)
request("visitors.php",dict(csrf=token,society_id=other,action="check_in",unit_id=unit,name="Foreign",phone="1234567890",purpose="guest"),400,photo=png_fixture())
request(photo_url,expected=404)
request("visitors.php",dict(csrf=token,society_id=sid,action="check_in",destination="Gate",name="Stale",purpose="guest"),409)
request("select-society.php",dict(csrf=token,society_id=sid),303)
# An administrator can create credentials against an existing security staff record.
post("staff","edit",id=staff,name="Security Officer",staff_role="security",shift="Morning")
assert "Create login" in request("staff.php")
url="staff-credentials.php?id="+staff
request(url,dict(csrf=token,society_id=sid,id=staff,action="create_login",username="guard01",email="guard@example.test",password="Synthetic-Guard!123",confirm_password="wrong"),400)
request(url,dict(csrf=token,society_id=sid,id=staff,action="create_login",username="guard01",email="guard@example.test",password="Synthetic-Guard!123",confirm_password="Synthetic-Guard!123"),303)
assert "guard@example.test" in request("staff.php") and "guard01" in request("staff.php")
request(url,dict(csrf=token,society_id=sid,id=staff,action="set_username",username="Security01"),303)
assert "security01" in request("staff.php")
# A linked security account cannot be promoted from platform administration.
assert "Dedicated security accounts" in request("admin.php",dict(csrf=token,action="grant_membership",email="guard@example.test",password="",society_id=other,role="society_admin"))
request("admin.php",dict(csrf=token,action="grant_membership",email="manager@example.test",password="Synthetic-Manager!123",society_id=sid,role="manager"),303)
request("admin.php",dict(csrf=token,action="grant_membership",email="resident@example.test",password="Synthetic-Resident!123",society_id=sid,role="resident"),303)
request("logout.php",dict(csrf=token),303)
dash=login("manager@example.test","Synthetic-Manager!123")
assert "Staff Management" in dash and "Resident Management" not in dash
token=csrf(dash)
request("admin.php",expected=403)
request("properties.php",expected=403)
request("select-society.php",dict(csrf=token,society_id=other),404)
post("staff","create",name="Second Security",staff_role="security",shift="Night")
second=re.search(r'staff-credentials.php\?id=(\d+)">Create login',request("staff.php")).group(1)
second_url="staff-credentials.php?id="+second
request(second_url,dict(csrf=token,society_id=sid,id=second,action="create_login",username="guard02",email="guard@example.test",password="Synthetic-Guard!123",confirm_password="Synthetic-Guard!123"),400)
request(second_url,dict(csrf=token,society_id=sid,id=second,action="create_login",username="SECURITY01",email="guard2@example.test",password="Synthetic-Guard!456",confirm_password="Synthetic-Guard!456"),400)
request(second_url,dict(csrf=token,society_id=sid,id=second,action="create_login",username="guard02",email="guard2@example.test",password="Synthetic-Guard!456",confirm_password="Synthetic-Guard!456"),303)
# Keep the manager's session open while exercising credential revocation.
manager_opener=opener;manager_token=token
opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
dash=login("SECURITY01","Synthetic-Guard!123",security=True)
assert "Register visitor" in dash and "Today’s visitor log" in dash
assert "Staff Management" not in dash and "Dashboard" not in dash and "Your societies" not in dash
assert "visitor-notification-count" in dash.split("</header>")[0]
assert "visitor-card" not in dash and 'id="security-visitor-log"' not in dash
assert 'capture="environment"' in dash and "B / 101" in dash
request("staff.php",expected=403);request("residents.php",expected=403);request(url,expected=403)
mobile=request("visitors.php?view=log")
assert 'class="security-mobile"' in mobile and "visitor-card" in mobile
assert 'capture="environment"' not in mobile and 'id="visitor_photo"' not in mobile
assert 'name="view" value="log"' in mobile and "visitor-notification-count" in mobile.split("</header>")[0]
assert request(photo_url,raw=True).startswith(b"\xff\xd8")
assert 'id="visitor-photo-dialog"' in mobile and 'aria-label="Close photo"' in mobile
token=csrf(mobile)
post("visitors","check_in",400,name="Missing Phone",unit_id=unit,purpose="guest")
request("visitors.php",dict(csrf=token,society_id=sid,action="check_in",name="Mobile Check-in",phone="1234567890",unit_id=unit,purpose="guest"),303,photo=png_fixture(),photo_field="visitor_camera")
mobile_card=re.search(r'<article class="visitor-card">.*?Mobile Check-in.*?</article>',request("visitors.php?view=log&q=Mobile+Check-in"),re.S).group(0)
assert "Checked in by: <strong>Security Officer (security01)</strong>" in mobile_card
guard_opener=opener
old_date=subprocess.check_output(["php","tests/visitor-workflow.php","seed",vid],text=True).strip()
assert "Linked Visitor" not in request("visitors.php?view=log&date=all")
assert "Linked Visitor" not in request("visitors.php?view=log&date="+old_date)
request(photo_url,expected=404)
alerts=request("visitor-alerts.php")
assert "Overdue Delivery" in alerts and "Overdue Service" in alerts and "Overnight Guest" in alerts
assert "Fresh Delivery" not in alerts and "Departed Service" not in alerts
for page in ("visitors.php","visitors.php?view=log"):
    header=request(page).split("</header>")[0]
    assert "Overdue Delivery" in header and re.search(r'id="visitor-notification-count"[^>]*>3</span>',header)
overdue_id=re.search(r'name="action" value="check_out"><input type="hidden" name="id" value="(\d+)"',alerts).group(1)
post("visitors","check_out",id=overdue_id)
assert "Overdue Delivery" not in request("visitor-alerts.php")
opener=manager_opener;token=manager_token
manager_log=request("visitors.php?date="+old_date)
assert "Linked Visitor" in manager_log and "Register visitor" in manager_log and "security-notifications" not in manager_log
assert "Linked Visitor" in request("visitors.php?date=all")
assert "<td>Security Officer (security01)</td>" in request("visitors.php?date=all&q=Mobile+Check-in")
assert request(photo_url,raw=True).startswith(b"\xff\xd8")
request("visitor-alerts.php",expected=403)
subprocess.check_call(["php","tests/visitor-workflow.php","restore",vid])
post("staff","status",id=staff,record_status="inactive")
assert "<td>Security Officer (security01)</td>" in request("visitors.php?date=all&q=Mobile+Check-in")
opener=guard_opener
request("visitors.php",expected=403)
request(photo_url,expected=403)
request("visitor-alerts.php",expected=403)
request("index.php",dict(csrf=csrf(request("index.php")),email="security01",password="Synthetic-Guard!123"),401)
opener=manager_opener
post("staff","status",id=staff,record_status="active")
request(url,dict(csrf=token,society_id=sid,id=staff,action="reset_password",password="Synthetic-Guard!789",confirm_password="Synthetic-Guard!789"),303)
opener=guard_opener
request("index.php",dict(csrf=csrf(request("index.php")),email="guard@example.test",password="Synthetic-Guard!123"),401)
dash=login("guard@example.test","Synthetic-Guard!789",security=True)
request("visitors.php")
request("logout.php",dict(csrf=csrf(dash)),303)
dash=login("resident@example.test","Synthetic-Resident!123")
request("admin.php",expected=403);request("visitors.php",expected=403);request("properties.php",expected=403)
request("logout.php",dict(csrf=csrf(dash)),303)
assert "Sign in" in request("index.php")
print("PHP/MySQL smoke passed: login, visitors, staff, property, resident, history, role/tenant isolation, manager provisioning, username and email login, mobile photo capture, private photo access, reset, deactivation, CSRF.")
