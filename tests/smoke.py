"""Disposable local MySQL only. Never use real credentials or records."""
import html, http.cookiejar, json, re, urllib.error, urllib.parse, urllib.request, struct, zlib, subprocess
base="http://127.0.0.1:8099/"
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args,**kwargs): return None
cookies=http.cookiejar.CookieJar()
opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies),NoRedirect())
def png_fixture(color=b"\x40\x80\xa0"):
    def chunk(kind,data):return struct.pack(">I",len(data))+kind+data+struct.pack(">I",zlib.crc32(kind+data)&0xffffffff)
    w,h=320,240
    return b"\x89PNG\r\n\x1a\n"+chunk(b"IHDR",struct.pack(">IIBBBBB",w,h,8,2,0,0,0))+chunk(b"IDAT",zlib.compress((b"\0"+color*w)*h))+chunk(b"IEND",b"")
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
# Every application screen uses the shared, locally hosted variable font.
assert 'assets/app.css' in initial
font_css=request("assets/app.css")
assert "Bricolage Grotesque" in font_css and "fonts/bricolage-grotesque.woff" in font_css
assert request("assets/fonts/bricolage-grotesque.woff",raw=True)[:4]==b"wOFF"
assert "Sign in" in initial and "Installation token" not in initial
request("visitors.php",expected=303,location="index.php")
request("accounts.php",expected=303,location="index.php")
request("index.php",dict(csrf=csrf(initial),email=email,password="wrong"),401)
dash=login(email,password)
assert "Synthetic Society" in dash and "Property Management" in dash
assert 'class="admin-shell"' in dash and 'id="admin-sidebar"' in dash and 'class="admin-main"' in dash
assert "Maintenance overview" not in dash and "Visitor activity" in dash and "Needs attention" in dash
assert 'data-workspace="society"' in dash and 'href="index.php" aria-current="true">Society Management' in dash
assert 'href="accounts.php">Accounts &amp; Finance' in dash
assert 'href="billing.php"' not in dash and 'href="finance.php"' not in dash
accounts=request("accounts.php")
assert 'data-workspace="accounts"' in accounts and 'href="accounts.php" aria-current="true">Accounts &amp; Finance' in accounts
assert "Maintenance overview" in accounts and "No financial records yet" in accounts
assert 'href="properties.php"' not in accounts and 'href="visitors.php"' not in accounts
assert 'href="parking.php?view=charges"' in accounts
assert 'data-dashboard-metric="flats">0<' in dash
token=csrf(dash);user_roles=request("admin.php");sid=get_id(user_roles,"society_id")
assert "User &amp; Role Management" in user_roles and "Synthetic Society" in user_roles
assert "Platform administration" not in user_roles and "Platform</div>" not in dash
assert 'name="society_id"' in user_roles and '<select class="form-select" id="society_id"' not in user_roles
request("select-society.php",dict(csrf=token,society_id=sid),303)
# Properties, uniqueness, owner/occupancy history and linked visitors.
# Management configures active flats before owner registration.
property_form=request("properties.php")
assert '<option value="flat" selected>Flat</option>' in property_form
assert '<option value="shop">Shop</option>' in property_form
assert '<option value="other">Others</option>' in property_form
assert 'Residents can select active flats' in property_form
assert '<details id="add-flat-owner" open>' in request("flat-owners.php?status=all&new=1")
post("properties","create",wing="A",flat_number="101",unit_type="flat",area_sqft="800",occupancy_declaration="vacant")
post("properties","create",400,wing="A",flat_number="101",unit_type="flat",area_sqft="800")
subprocess.check_call(["php","tests/property-registration-fixture.php","legacy-status"])
props=request("properties.php?status=vacant");assert "<td>A</td><td>101</td>" in props
assert 'aria-label="Society navigation"' not in props
unit=get_id(props)
post("residents","create",name="Test <Owner>",email="owner@example.test",phone="1234567890")
res=request("residents.php");assert "Test &lt;Owner&gt;" in res
assert "Property Management · Occupancy History" in res and 'aria-label="Society navigation"' not in res
assert "Back to Property Management" in res
assert "Occupancy records" not in request("flat-owners.php?status=all")
assert '<a class="nav-link active" href="flat-owners.php?status=all" aria-current="page">Flat owners</a>' in request("flat-owners.php?status=all")
assert '<a class="nav-link active" href="tenant-directory.php" aria-current="page">Tenants</a>' in request("tenant-directory.php")
resident=get_id(res)
post("residents","assign",resident_id=resident,unit_id=unit,relationship="owner",lives_here="0")
post("residents","assign",409,resident_id=resident,unit_id=unit,relationship="owner",lives_here="0")
assert "<td>A</td><td>101</td>" in request("properties.php?status=vacant")
post("properties","status",400,id=unit,record_status="inactive")
res=request("residents.php")
aid=re.search(r'name="action" value="end_assignment"><input type="hidden" name="id" value="(\d+)"',res).group(1)
post("residents","end_assignment",id=aid)
post("residents","assign",resident_id=resident,unit_id=unit,relationship="owner",lives_here="1")
assert "<td>A</td><td>101</td>" in request("properties.php?status=occupied")
assert "Owner occupied" in request("properties.php?status=owner_occupied")
history=request("residents.php?unit="+unit+"#assignments")
assert "Test &lt;Owner&gt;" in history and "Ownership and occupancy history" in history
assert "Assign resident to property" not in history and "Add resident" not in history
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
# Simulate upgrading an installation that still has legacy floor data.
subprocess.check_call(["php","tests/property-floor-migration.php"])
legacy=request("properties.php?status=occupied")
assert "<td>A</td><td>101</td>" in legacy and get_id(legacy)==unit
assert 'name="floor_no"' not in legacy and 'name="floor_filter"' not in legacy
assert "A / 101" in request("residents.php")
assert "A / 101" in request("visitors.php?status=departed")
post("properties","edit",id=unit,wing="B",flat_number="101",unit_type="flat")
subprocess.check_call(["php","tests/property-floor-migration.php","verify",unit])
post("properties","create",400,wing="",flat_number="201",unit_type="flat")
subprocess.check_call(["php","tests/property-registration-fixture.php","A","G01",""])
post("properties","create",wing="A",flat_number="B01",unit_type="shop")
post("properties","edit",400,id=unit,wing="A Wing",flat_number="G01",unit_type="flat")
filtered=request("properties.php?wing_filter=A")
assert "<td>A</td><td>G01</td>" in filtered and "<td>A</td><td>B01</td>" in filtered and "<td>101</td>" not in filtered
assert "<td>B</td><td>101</td>" in request("properties.php?wing_filter=B&status=occupied")
assert "<optgroup label=\"B\">" in request("visitors.php") and "B / 101" in request("residents.php")
assert "A / 101" in request("visitors.php?status=departed")
post("staff","create",name="Security Officer",staff_role="security",shift="Morning")
staff=get_id(request("staff.php"))
post("staff","edit",id=staff,name="Maintenance Officer",staff_role="maintenance",shift="Night")
post("staff","status",id=staff,record_status="inactive")
assert "Maintenance Officer" in request("staff.php?status=inactive")
post("staff","status",id=staff,record_status="active")
# CSRF and tenant isolation.
request("visitors.php",dict(csrf="wrong",society_id=sid,action="check_in",name="Bad",destination="Gate",purpose="guest"),403)
assert "Create society" not in request("admin.php")
request("admin.php",dict(csrf=token,action="create_society",name="Other Society",slug="other",timezone="Asia/Kolkata",currency="INR"),400)
assert "Other Society" not in request("admin.php")
other=subprocess.check_output(["php","tests/society-fixture.php"],text=True).strip()
assert other.isdigit() and "Other Society" not in request("admin.php")
request("admin.php",dict(csrf=token,action="grant_membership",email=email,password="",society_id=other,role="society_admin"),409)
request("select-society.php",dict(csrf=token,society_id=other),303)
assert "Maintenance Officer" not in request("staff.php")
assert "<td>101</td>" not in request("properties.php?wing_filter=B")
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
# A linked security account cannot be promoted from user and role management.
assert "Dedicated security accounts" in request("admin.php",dict(csrf=token,action="grant_membership",email="guard@example.test",password="",society_id=sid,role="society_admin"))
request("admin.php",dict(csrf=token,action="grant_membership",email="manager@example.test",password="Synthetic-Manager!123",society_id=sid,role="manager"),303)
request("admin.php",dict(csrf=token,action="grant_membership",email="resident@example.test",password="Synthetic-Resident!123",society_id=sid,role="resident"),303)
request("logout.php",dict(csrf=token),303)
dash=login("manager@example.test","Synthetic-Manager!123")
assert "Staff Management" in dash and "Resident Management" in dash
assert 'aria-label="Society navigation"' not in request("staff.php")
assert 'class="admin-shell"' in dash and 'href="properties.php"' in dash and 'href="admin.php"' not in dash
assert 'data-dashboard-metric="flats">' in dash
request("residents.php",expected=303,location="flat-owners.php?status=all")
token=csrf(dash)
request("admin.php",expected=403)
request("properties.php")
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
assert 'id="admin-sidebar"' not in dash
assert "visitor-notification-count" in dash.split("</header>")[0]
assert "visitor-card" not in dash and 'id="security-visitor-log"' not in dash
assert 'capture="environment"' in dash and "B / 101" in dash
request("staff.php",expected=403);request("residents.php",expected=403);request(url,expected=403);request("billing.php",expected=403);request("complaints.php",expected=403);request("notices.php",expected=403);request("facilities.php",expected=403);request("parking.php",expected=403);request("finance.php",expected=403);request("accounts.php",expected=403);request("tax.php",expected=403);request("vendors.php",expected=403)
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
request("visitors.php",expected=303,location="index.php")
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
# Flat owner signup, approval, family, vehicle and tenant documents.
subprocess.check_call(["php","tests/owner-test-reset.php"])
def fresh_session():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
def try_signup(email,wing,flat,expected=400,society_code="main-society"):
    body=request("register-owner.php")
    return request("register-owner.php",dict(csrf=csrf(body),name="Registration Check",email=email,phone="1234567890",society_code=society_code,wing=wing,flat_number=flat,password="Synthetic-Owner!123",confirm_password="Synthetic-Owner!123"),expected)
def signup_owner(email,name,wing,flat,document=None,**extra):
    opener_body=request("register-owner.php")
    request("register-owner.php",dict(csrf=csrf(opener_body),name=name,email=email,phone="1234567890",wing=wing,flat_number=flat,password="Synthetic-Owner!123",confirm_password="Synthetic-Owner!123",**extra),303,photo=document,photo_field="tenant_document_0")
    body=request("index.php")
    request("index.php",dict(csrf=csrf(body),email=email,password="Synthetic-Owner!123"),303,location="owner.php")
    request("index.php",expected=303,location="owner.php")
    return request("owner.php")
opener=fresh_session();owner_a=opener
assert "Select a registered flat" in try_signup("owner-a@example.test","B","NEW-FLAT")
assert "No active society" in try_signup("owner-a@example.test","B","101",society_code="other")
assert "Check required fields" in try_signup("owner-a@example.test","","101")
assert "This email already belongs to a login" in try_signup("admin@example.test","B","101")
# Failed attempts must not create an account. A common wing alias must still
# create a pending owner for the exact same property, not auto-approve it.
registration_form=request("register-owner.php")
assert "Synthetic Society" in registration_form and "SNCHS" in registration_form
assert 'name="society_code"' not in registration_form
assert all('<select class="form-select" name="'+key+'"' in registration_form for key in ['wing','flat_number'])
catalog=json.loads(html.unescape(re.search(r'data-flats="([^"]+)"',registration_form).group(1)))
assert any(x['wing']=='B' and x['flat_number']=='101' for x in catalog)
assert all(x['flat_number']!='B01' for x in catalog)
assert 'name="floor_no"' not in registration_form and all('floor_no' not in x for x in catalog)
assert "Select a registered flat" in try_signup("unknown-flat@example.test","Z","999")
subprocess.check_call(["php","tests/owner-test-reset.php"])
registration_form=request("register-owner.php")

assert all(x in registration_form for x in ['name="bike_count"','name="family_name_0"','name="tenant_document_0"','name="parking_number_0"','enctype="multipart/form-data"'])
# The public registration uses three accessible Bootstrap accordion panels.
assert 'id="registration-household" data-registration-accordion' in registration_form
for kind in ("family","parking","tenant"):
    assert f'aria-controls="registration-{kind}-panel"' in registration_form
    assert f'id="registration-{kind}-panel" class="accordion-collapse collapse show"' in registration_form
assert registration_form.count('data-registration-expanded="false"')==3
# A partially filled family row must roll back the owner/account and permit retry.
invalid_registration=request("register-owner.php",dict(csrf=csrf(registration_form),name="Owner A",email="owner-a@example.test",phone="1234567890",society_code="main-society",wing="B",flat_number="ROLLBACK",password="Synthetic-Owner!123",confirm_password="Synthetic-Owner!123",family_name_0="Incomplete Family"),400)
assert 'data-registration-expanded="true"><h2 class="accordion-header" id="registration-family-heading"' in invalid_registration
assert 'value="Incomplete Family"' in invalid_registration
registration_pdf=b"%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n"
pending=signup_owner("owner-a@example.test","Owner A","B Wing","101",document=registration_pdf,
    bike_count="2",car_count="1",family_name_0="Signup Family",family_relationship_0="Spouse",
    family_name_1="Signup Child",family_relationship_1="Child",tenant_name_0="Signup Tenant",
    tenant_phone_0="1234567890",tenant_email_0="signup-tenant@example.test",tenant_start_date_0="2020-01-01",
    parking_type_0="car",parking_number_0="SIGNUP-CAR",parking_registration_0="MH12TEST")
assert "verification is pending" in pending
assert 'id="owner-header-nav"' not in pending and 'id="owner-notifications"' not in pending
request("owner.php?view=family",expected=403)
request("billing.php",expected=403)
request("complaints.php",expected=403)
request("notices.php",expected=403);request("facilities.php",expected=403);request("parking.php",expected=403);request("finance.php",expected=403);request("accounts.php",expected=403);request("tax.php",expected=403);request("vendors.php",expected=403)
request("owner.php?view=tenants",dict(csrf=csrf(pending),owner_id="1",action="vehicles",bike_count="1",car_count="2"),403)
request("flat-owners.php",expected=403);request("visitors.php",expected=403);request("owner-approval-alerts.php",expected=403)
# Retrying a pending registration cannot change identity, create a new flat,
# or replace the already submitted application.
opener=fresh_session()
try_signup("owner-a@example.test","B","DUPLICATE-RETRY",expected=303)
assert "No duplicate application was created" in request("index.php")
opener=manager_opener;token=manager_token
assert "ROLLBACK" not in request("properties.php?status=all")
assert "DUPLICATE-RETRY" not in request("properties.php?status=all")
assert "<td>999</td>" not in request("properties.php?status=all")
queue=request("flat-owners.php")
assert 'aria-label="Pending owner approvals: 1"' in queue
assert json.loads(request("owner-approval-alerts.php"))=={"society_id":int(sid),"count":1}
assert "Owner A" in queue and "· SNCHS" in queue
assert 'aria-label="Owner approval status"' in queue and "Pending approval" in queue
assert "Owner A" in request("flat-owners.php?status=all&q=owner-a%40example.test")
assert "Owner A" not in request("flat-owners.php?status=approved&q=owner-a%40example.test")
assert "No owners match" in request("flat-owners.php?status=all&q=nonexistent-owner")
oid=re.search(r'flat-owners.php\?id=(\d+)">View / Review',queue).group(1)
detail=request("flat-owners.php?id="+oid)
assert "Owner A" in detail and "Test &lt;Owner&gt;" in detail
assert all(x in detail for x in ['aria-labelledby="owner-summary-name"','owner-summary-badge--pending','Contact details','Property details','Login details','Same as contact email','Awaiting approval','href="#review-owner-application"','id="review-owner-application"'])
assert 'href="#edit-owner-details"' not in detail
assert all(x in detail for x in ["Signup Family","Signup Child","Signup Tenant","SIGNUP-CAR","Bikes: <strong>2</strong>","Cars: <strong>1</strong>"])
signup_doc=re.search(r'owner-document.php\?id=(\d+)',detail).group(0)
assert request(signup_doc,raw=True)==registration_pdf
assert "SIGNUP-CAR" not in request("parking.php")
opener=owner_a
request(signup_doc,expected=403)
opener=manager_opener
request("flat-owners.php?id="+oid,dict(csrf=token,society_id=sid,id=oid,action="approve"),400)
request("flat-owners.php?id="+oid,dict(csrf=token,society_id=sid,id=oid,action="approve",verified="yes"),303)
assert json.loads(request("owner-approval-alerts.php"))["count"]==0
assert "<td>B</td><td>101</td>" in request("properties.php?status=tenant_occupied")
opener=owner_a
dashboard=request("owner.php")
assert "Dashboard" in dashboard and "Family" in dashboard and "Add family member" not in dashboard
assert 'id="owner-header-nav"' in dashboard and 'id="owner-notifications"' in dashboard
assert 'href="owner.php?view=dashboard" aria-current="page"' in dashboard
assert "You’re all caught up" in dashboard
for route in ["owner.php?view=family","owner.php?view=vehicles","owner.php?view=tenants","billing.php","complaints.php","notices.php","facilities.php","parking.php"]:
    owner_page=request(route)
    assert 'id="owner-header-nav"' in owner_page and 'href="'+route+'" aria-current="page"' in owner_page
    assert "Notifications are temporarily unavailable" not in owner_page
assert "Signup Family" in request("owner.php?view=family")
assert request(signup_doc,raw=True)==registration_pdf
assert "SIGNUP-CAR" in request("parking.php")
assert 'id="admin-sidebar"' not in dashboard
owner_token=csrf(dashboard)
def owner_post(view,action,expected=303,**fields):
    return request("owner.php?view="+view,dict(csrf=owner_token,owner_id=oid,action=action,**fields),expected)
owner_post("family","add_family",name="Family <Member>",relationship="Spouse")
assert "Family &lt;Member&gt;" in request("owner.php?view=family")
owner_post("vehicles","vehicles",bike_count="2",car_count="1")
assert 'name="bike_count" type="number" value="2"' in request("owner.php?view=vehicles")
owner_post("vehicles","vehicles",400,bike_count="-1",car_count="2")
owner_post("tenants","add_tenant",name="Example Tenant",phone="1234567890",email="tenant@example.test",start_date="2026-12-01",end_date="")
tenant_page=request("owner.php?view=tenants")
tid=re.search(r'name="action" value="upload_document"><input type="hidden" name="id" value="(\d+)"',tenant_page).group(1)
data=dict(csrf=owner_token,owner_id=oid,action="upload_document",id=tid,document_type="rent_agreement")
request("owner.php?view=tenants",data,400,photo=b"not a document",photo_field="document")
pdf=b"%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n"
request("owner.php?view=tenants",data,303,photo=pdf,photo_field="document")
tenant_page=request("owner.php?view=tenants")
docid=re.search(r'owner-document.php\?id=(\d+)',tenant_page).group(1)
docurl="owner-document.php?id="+docid
assert request(docurl,raw=True)==pdf
opener=manager_opener
detail=request("flat-owners.php?id="+oid)
assert all(value in detail for value in ["Family &lt;Member&gt;",'name="bike_count" type="number" value="2"','name="car_count" type="number" value="1"',"Example Tenant","Rent agreement"])
assert all(x in detail for x in ['owner-summary-badge--approved','href="#edit-owner-details"','id="edit-owner-details"','Parking assignments and charges','Revoke owner access'])
assert 'href="#review-owner-application"' not in detail
assert request(docurl,raw=True)==pdf
request("properties.php",dict(csrf=manager_token,society_id=sid,action="create",wing="C",flat_number="101",unit_type="flat"),303)
opener=fresh_session();owner_b=opener
pending=signup_owner("owner-b@example.test","Owner B","C Wing","101")
request("properties.php",expected=403)
request(docurl,expected=403)
opener=manager_opener
queue=request("flat-owners.php")
assert "Owner B" in queue and "Owner A" not in queue
mixed=request("flat-owners.php?status=all")
assert mixed.index("<td>Owner B</td>")<mixed.index("<td>Owner A</td>")
assert "Owner A" in request("flat-owners.php?status=approved")
oid_b=re.search(r'flat-owners.php\?id=(\d+)">View / Review',queue).group(1)
pending_detail=request("flat-owners.php?id="+oid_b)
new_unit=re.search(r'properties.php\?edit=(\d+)',pending_detail).group(1)
assert "C / 101" in request("visitors.php")
assert json.loads(request("owner-approval-alerts.php"))["count"]==1
# Manager can correct submitted identifiers before approval.
request("properties.php",dict(csrf=manager_token,society_id=sid,action="edit",id=new_unit,wing="C",flat_number="102",unit_type="flat",occupancy_declaration="family"),303)
assert "<td>C</td><td>102</td>" in request("properties.php?status=family_occupied")
assert "C / 102" in request("flat-owners.php?id="+oid_b)
request("flat-owners.php?id="+oid_b,dict(csrf=manager_token,society_id=sid,id=oid_b,action="approve",verified="yes"),303)
assert "C / 102" in request("visitors.php")
opener=owner_b
assert "C / 102" in request("owner.php")
request("properties.php",expected=403)
request(docurl,expected=404)
btoken=csrf(request("owner.php"))
request("owner.php?view=tenants",dict(csrf=btoken,owner_id=oid_b,action="upload_document",id=tid,document_type="rent_agreement"),400,photo=pdf,photo_field="document")
# A different claimant for the same flat must not get a second approved account.
opener=fresh_session()
signup_owner("owner-c@example.test","Owner C","B","101")
opener=manager_opener
oid_c=re.search(r'flat-owners.php\?id=(\d+)">View / Review',request("flat-owners.php")).group(1)
request("flat-owners.php?id="+oid_c,dict(csrf=manager_token,society_id=sid,id=oid_c,action="approve",verified="yes"),400)
request("flat-owners.php?id="+oid_c,dict(csrf=manager_token,society_id=sid,id=oid_c,action="reject"),303)
# Admin sees the same society's documents, but not from another society.
opener=fresh_session();ad=login(email,password);adtoken=csrf(ad)
request("select-society.php",dict(csrf=adtoken,society_id=sid),303)
assert "Example Tenant" in request("flat-owners.php?id="+oid)
assert json.loads(request("owner-approval-alerts.php"))["society_id"]==int(sid)
assert request(docurl,raw=True)==pdf
request("select-society.php",dict(csrf=adtoken,society_id=other),303)
request(docurl,expected=404);request("flat-owners.php?id="+oid,expected=404)
opener=manager_opener
request("flat-owners.php?id="+oid,dict(csrf=manager_token,society_id=sid,id=oid,action="revoke"),303)
opener=owner_a
assert "access has been revoked" in request("owner.php")
request(docurl,expected=403)
request("owner.php?view=family",expected=403)
opener=fresh_session();request(docurl,expected=403)
# Management-created owner records (no login required), tenants and safe linking.
subprocess.check_call(["php","tests/owner-registry-migration.php"])
opener=manager_opener
listing=request("flat-owners.php?status=all")
assert "Owner B" in listing and "owner-b@example.test" in listing
assert request(docurl,raw=True)==pdf
tenant_tabs=request("tenant-directory.php")
assert "Tenant directory" in tenant_tabs
assert '<ul class="nav nav-tabs resident-tabs">' in tenant_tabs
assert '<a class="nav-link active" href="tenant-directory.php" aria-current="page">Tenants</a>' in tenant_tabs
assert 'href="residents.php"' not in tenant_tabs
flat=re.search(r'<option value="(\d+)">A / G01</option>',listing).group(1)
managed=dict(csrf=manager_token,society_id=sid,action="create_owner",name="Managed Owner",phone="1234567890",email="managed@example.test",unit_id=flat,bike_count="1",car_count="2",password="",confirm_password="",verified="yes")
request("flat-owners.php?status=all",dict(managed,family_name_0="Created Family",family_relationship_0="Spouse",tenant_name_0="Created Tenant",tenant_phone_0="1234567890",tenant_start_date_0="2026-12-01",parking_type_0="bike",parking_number_0="MANAGED-BIKE"),303,photo=registration_pdf,photo_field="tenant_document_0")
listing=request("flat-owners.php?status=all")
managed_id=re.search(r'<tr><td>Managed Owner</td>.*?flat-owners.php\?id=(\d+)">View / Review',listing).group(1)
managed_url="flat-owners.php?id="+managed_id
created_detail=request(managed_url)
assert all(x in created_detail for x in ["Not created","Created Family","Created Tenant","MANAGED-BIKE"])
assert "No login created" in created_detail
assert request(re.search(r'owner-document.php\?id=(\d+)',created_detail).group(0),raw=True)==registration_pdf
request("flat-owners.php?status=all",managed,400)
def manager_owner_post(action,expected=303,**fields):
    return request(managed_url,dict(csrf=manager_token,society_id=sid,owner_id=managed_id,action=action,**fields),expected)
manager_owner_post("edit_profile",name="Managed Owner Updated",phone="1234567891",email="managed@example.test")
manager_owner_post("add_family",name="Managed Family",relationship="Child")
manager_owner_post("vehicles",bike_count="3",car_count="1")
tenant_data=dict(csrf=manager_token,society_id=sid,owner_id=managed_id,action="add_tenant",name="Managed Tenant",phone="1234567890",email="",start_date="2026-12-01",end_date="")
request("tenant-directory.php",tenant_data,303,photo=pdf,photo_field="document")
assert "Managed Tenant" in request("tenant-directory.php?q=Managed+Tenant")
detail=request(managed_url)
assert "Managed Owner Updated" in detail and "Managed Family" in detail and 'name="bike_count" type="number" value="3"' in detail
assert 'name="action" value="add_tenant"' not in detail
assert "tenant-directory.php?owner_id="+managed_id+"#add-tenant" in detail
assert '<option value="'+managed_id+'" selected>' in request("tenant-directory.php?owner_id="+managed_id)
managed_tid=re.search(r'name="action" value="upload_document"><input type="hidden" name="id" value="(\d+)"',detail).group(1)
manager_owner_post("edit_tenant",id=managed_tid,name="Managed Tenant Updated",phone="1234567892",email="",start_date="2026-12-01",end_date="2027-12-01")
managed_doc=re.search(r'owner-document.php\?id=(\d+)',request(managed_url)).group(1)
assert request("owner-document.php?id="+managed_doc,raw=True)==pdf
# An existing record without login is linked to the verified applicant; data stays intact.
opener=fresh_session();managed_session=opener
assert "verification is pending" in signup_owner("managed@example.test","Managed Owner Updated","A","G01",document=registration_pdf,family_name_0="Linked Family",family_relationship_0="Child",tenant_name_0="Linked Tenant",tenant_phone_0="1234567890",tenant_start_date_0="2026-12-02",parking_type_0="car",parking_number_0="LINKED-CAR")
opener=manager_opener
pending_id=re.search(r'flat-owners.php\?id=(\d+)">View / Review',request("flat-owners.php")).group(1)
request("flat-owners.php?id="+pending_id,dict(csrf=manager_token,society_id=sid,id=pending_id,action="approve",verified="yes"),400)
request("flat-owners.php?id="+pending_id,dict(csrf=manager_token,society_id=sid,id=pending_id,action="approve",verified="yes",link_existing="yes"),303)
opener=managed_session
assert "Managed Family" in request("owner.php?view=family")
assert "Linked Family" in request("owner.php?view=family")
assert "Linked Tenant" in request("owner.php?view=tenants")
assert "LINKED-CAR" in request("parking.php")
assert 'name="bike_count" type="number" value="3"' in request("owner.php?view=vehicles")
assert "Managed Tenant Updated" in request("owner.php?view=tenants")
assert request("owner-document.php?id="+managed_doc,raw=True)==pdf
request("tenant-directory.php",expected=403)
# Admin can create a login directly; other-society access remains blocked.
opener=fresh_session();ad=login(email,password);adtoken=csrf(ad)
request("select-society.php",dict(csrf=adtoken,society_id=other),303)
request(managed_url,expected=404)
request("tenant-directory.php",dict(tenant_data,csrf=adtoken,society_id=other),404)
request("select-society.php",dict(csrf=adtoken,society_id=sid),303)
assert "Back to Property Management" in request("residents.php")
assert "Occupancy records" not in request("flat-owners.php?status=all")
request("flat-owners.php?status=all",dict(managed,csrf=adtoken,name="Admin Created Owner",email="admin-created-owner@example.test",unit_id=unit,password="Synthetic-Owner!123",confirm_password="Synthetic-Owner!123"),303)
assert "Admin Created Owner" in request("flat-owners.php?status=all")
opener=fresh_session()
body=request("index.php")
request("index.php",dict(csrf=csrf(body),email="admin-created-owner@example.test",password="Synthetic-Owner!123"),303,location="owner.php")
assert "Dashboard" in request("owner.php")
print("Resident owner and tenant management; no-login migration and linking; management credential creation passed.")
print("Flat owner signup, approval, data management, private document download and access isolation passed.")
print("PHP/MySQL smoke passed: login, visitors, staff, property, resident, history, role/tenant isolation, manager provisioning, username and email login, mobile photo capture, private photo access, reset, deactivation, CSRF.")
# Monthly billing: integral money, duplicate issuance, partial receipts, correction and access.
opener=manager_opener
assert "Maintenance Billing &amp; Payments" in request("billing.php")
charge=dict(csrf=manager_token,society_id=sid,action="issue",unit_id=flat,period="2026-12",due_date="2026-12-31",maintenance="1000.25",parking="100",sinking="50",repair="0",other="0",other_label="")
request("billing.php",dict(charge,maintenance="1.001"),400)
request("billing.php",dict(charge,society_id=other),409)
request("billing.php",charge,303)
request("billing.php",charge,303)
register=request("billing.php?month=2026-12")
assert register.count(">INV-")==1 and "INR 1,150.25" in register
bill_id=re.search(r'billing.php\?id=(\d+)',register).group(1)
bill_url="billing.php?id="+bill_id
invoice=request(bill_url)
key=get_id(invoice,"request_key")
received=re.search(r'name="payment_date".*?value="([\d-]+)"',invoice).group(1)
payment=dict(csrf=manager_token,society_id=sid,action="record",request_key=key,amount="500.10",method="upi",reference_no="TEST-UPI-1",payment_date=received)
request(bill_url,dict(payment,amount="1150.26"),400)
request(bill_url,dict(payment,reference_no=""),400)
request(bill_url,payment,303)
request(bill_url,payment,303)
invoice=request(bill_url)
assert invoice.count("Receipt REC-")==1 and "INR 650.15" in invoice
receipt=get_id(invoice,"payment_id")
second_payment=dict(payment,request_key=get_id(invoice,"request_key"),amount="650.15",reference_no="TEST-UPI-2")
request(bill_url,second_payment,303)
assert ">Paid</span>" in request(bill_url)
opener=managed_session
assert 'data-notification-category="bills"' not in request("owner.php")
opener=manager_opener
request(bill_url,dict(payment,request_key="a"*32),400)
request(bill_url,dict(csrf=manager_token,society_id=sid,action="reverse",payment_id=receipt,reason="Duplicate collection"),303)
invoice=request(bill_url)
assert "Reversed" in invoice and "INR 500.10" in invoice
request(bill_url,dict(csrf=manager_token,society_id=sid,action="reverse",payment_id=receipt,reason="Already reversed"),400)
request("billing.php",dict(charge,unit_id="all"),303)
register=request("billing.php?month=2026-12")
assert register.count(">INV-")>1
opener=managed_session
owner_notifications=request("owner.php")
assert "Maintenance bills" in owner_notifications
assert 'href="'+bill_url+'" data-notification-category="bills" data-notification-count="1"' in owner_notifications
assert "INV-"+bill_id in request("billing.php?month=2026-12")
assert "Record payment received" not in request(bill_url)
request(bill_url,payment,403)
opener=owner_b
assert 'href="'+bill_url+'" data-notification-category="bills"' not in request("owner.php")
request(bill_url,expected=404)
opener=owner_a
request(bill_url,expected=403)
opener=fresh_session()
request(bill_url,expected=303,location="index.php")
opener=fresh_session()
dashboard=login(email,password);billing_admin_token=csrf(dashboard)
request("select-society.php",dict(csrf=billing_admin_token,society_id=other),303)
request(bill_url,expected=404)
request("select-society.php",dict(csrf=billing_admin_token,society_id=sid),303)
assert "Receipt REC-" in request(bill_url)
print("Monthly invoices, duplicate prevention, exact partial payments, reversal, owner and society isolation passed.")
# Recurring schedule opt-in, CLI, idempotent runner, financial report and CSV.
import csv, io
assert "Recurring billing settings" in request("billing.php")
subprocess.check_call(["php","tests/property-registration-fixture.php","R","AUTO-1","500"])
current_month=received[:7]
schedule=dict(charge,csrf=billing_admin_token,enabled="0",start_month=current_month,issue_day="1",due_day="28",maintenance="765.43",parking="0",sinking="0",repair="0",other="0",other_label="")
request("billing-settings.php",dict(schedule,due_day="0"),400)
request("billing-settings.php",dict(schedule,society_id=other),409)
request("billing-settings.php",schedule,303)
assert "No enabled billing schedules" in subprocess.check_output(["php","app/generate-bills.php"],text=True)
assert "<td>R / AUTO-1</td>" not in request("billing.php?month="+current_month)
request("billing-settings.php",dict(schedule,enabled="1"),303)
assert "bill(s) issued" in subprocess.check_output(["php","app/generate-bills.php"],text=True)
register=request("billing.php?month="+current_month)
assert "<td>R / AUTO-1</td>" in register and "INR 765.43" in register
assert "already processed" in subprocess.check_output(["php","app/generate-bills.php"],text=True)
assert request("billing.php?month="+current_month).count(">INV-")==register.count(">INV-")
assert "No schedule has processed" not in request("billing-settings.php")
report=request("billing-reports.php?month="+current_month)
assert '<ul class="nav nav-tabs billing-tabs">' in report
assert '<a class="nav-link active" href="billing-reports.php" aria-current="page">Billing reports</a>' in report
assert '<a class="nav-link active" href="billing-settings.php" aria-current="page">Recurring billing settings</a>' in request("billing-settings.php")
billing_tab_page=request("billing.php")
assert '<a class="nav-link active" href="billing.php" aria-current="page">Bills &amp; Payments</a>' in billing_tab_page
assert 'aria-label="Billing tools"' not in billing_tab_page

assert "Invoice totals" in report and "R / AUTO-1" in report and "Collections received" in report
data=list(csv.DictReader(io.StringIO(request("billing-reports.php?month="+current_month+"&export=csv"))))
assert any(r["Flat"]=="R / AUTO-1" and r["Billed"]=="765.43" and r["Outstanding"]=="765.43" for r in data)
request("billing-settings.php",dict(schedule,enabled="0"),303)
request("select-society.php",dict(csrf=billing_admin_token,society_id=other),303)
assert "R / AUTO-1" not in request("billing-reports.php?month="+current_month)
assert "No schedule has processed" in request("billing-settings.php")
opener=managed_session
assert 'class="nav nav-tabs billing-tabs"' not in request("billing.php")
request("billing-settings.php",expected=403)
request("billing-reports.php",expected=403)
opener=manager_opener
assert "R / AUTO-1" in request("billing-reports.php?month="+current_month)
print("Recurring billing, disabled-by-default, safe reruns, financial reports, CSV, and society isolation passed.")

# Full-screen role-aware shell and real dashboard data, including society isolation.
opener=manager_opener
dash=request("index.php")
assert 'class="admin-shell"' in dash and "Maintenance overview" not in dash
accounts=request("accounts.php")
assert 'data-workspace="accounts"' in accounts and "Maintenance overview" in accounts
assert "Member receivables" in accounts and "Cash balance" in accounts
assert "Visitor activity" not in accounts and 'href="properties.php"' not in accounts
assert 'data-dashboard-metric="owners">3<' in dash
assert '<meter class="dash-meter"' in dash
for path in ["staff.php","visitors.php","flat-owners.php","tenant-directory.php","billing.php","billing-settings.php","billing-reports.php"]:
    screen=request(path)
    assert 'class="admin-shell"' in screen,path
    assert ('data-workspace="accounts"' if path.startswith("billing") else 'data-workspace="society"') in screen,path
opener=managed_session
assert 'id="admin-sidebar"' not in request("owner.php")
assert 'id="admin-sidebar"' not in request("billing.php")
assert "admin-workspace-switcher" not in request("billing.php")
request("accounts.php",expected=403)
print("Role-aware admin workspace and dashboard data passed.")

# Complaint registration, scoped attachment, assignment, resolution, reopening and feedback.
opener=managed_session
assert "Complaints" in request("owner.php")
form=request("complaints.php")
assert 'id="admin-sidebar"' not in form and "Register complaint" in form
complaint_token=csrf(form)
complaint=dict(csrf=complaint_token,society_id=sid,action="create",request_key=get_id(form,"request_key"),subject="Leaking <pipe>",description="Water leak\nPlease repair",category="plumbing",priority="high")
request("complaints.php",dict(complaint,category="invalid"),400)
request("complaints.php",complaint,400,photo=b"not a document",photo_field="attachment")
request("complaints.php",complaint,303,photo=pdf,photo_field="attachment")
request("complaints.php",complaint,303,photo=pdf,photo_field="attachment")
listing=request("complaints.php")
assert listing.count("Leaking &lt;pipe&gt;")==1
assert 'data-notification-category="complaints" data-notification-count="1"' in listing
cid=re.search(r'complaints.php\?id=(\d+)">CMP-',listing).group(1)
curl="complaints.php?id="+cid
attachment="complaint-attachment.php?id="+cid
assert request(attachment,raw=True)==pdf
request(curl,dict(csrf=complaint_token,society_id=sid,action="close",note="",rating="5"),400)
opener=owner_b
request(curl,expected=404);request(attachment,expected=404)
opener=owner_a
request(curl,expected=403)
opener=fresh_session()
request(attachment,expected=403)
opener=manager_opener
assert "Unresolved complaints" in request("index.php")
request("staff.php",dict(csrf=manager_token,society_id=sid,action="create",name="Complaint Technician",staff_role="maintenance",shift="Day"),303)
detail=request(curl)
assert "Manage complaint" in detail and 'class="admin-shell"' in detail
technician=re.search(r'<option value="(\d+)"\s*>Complaint Technician</option>',detail).group(1)
update=dict(csrf=manager_token,society_id=sid,action="update",staff_id=technician,status="in_progress",priority="high",note="Technician assigned")
request(curl,dict(update,staff_id=staff),400) # security account is not assignable
request(curl,dict(update,csrf="invalid"),403)
request(curl,update,303)
request(curl,dict(update,status="resolved",note=""),400)
request(curl,dict(update,status="resolved",note="Pipe repaired"),303)
assert request(attachment,raw=True)==pdf
opener=managed_session
assert "Pipe repaired" in request(curl) and "Review resolution" in request(curl)
assert 'data-notification-category="complaints"' not in request("owner.php")
request(curl,dict(csrf=complaint_token,society_id=sid,action="reopen",note="",rating=""),400)
request(curl,dict(csrf=complaint_token,society_id=sid,action="reopen",note="Still leaking",rating=""),303)
opener=manager_opener
request(curl,dict(update,status="resolved",note="Valve replaced"),303)
opener=managed_session
request(curl,dict(csrf=complaint_token,society_id=sid,action="close",note="Fixed, thank you",rating="5"),303)
assert "Rating: 5 / 5" in request(curl)
opener=manager_opener
request(curl,update,400)
assert "Fixed, thank you" in request(curl)
opener=fresh_session()
# Reset test-only login throttle before final cross-society admin verification.
subprocess.check_call(["php","tests/owner-test-reset.php"])
ad=login(email,password);ct=csrf(ad)
request("select-society.php",dict(csrf=ct,society_id=other),303)
request(curl,expected=404);request(attachment,expected=404)
request("select-society.php",dict(csrf=ct,society_id=sid),303)
assert "Fixed, thank you" in request(curl)
print("Complaint lifecycle, private file access, maintenance allocation, feedback and role isolation passed.")
# Notice board publishing, time visibility, private attachment and acknowledgements.
import datetime
notice_admin=opener
opener=manager_opener
form=request("notices.php")
assert 'class="admin-shell"' in form and "Create announcement" in form
visible_today=re.search(r'name="starts_on"[^>]*value="([\d-]+)"',form).group(1)
date=datetime.date.fromisoformat(visible_today)
tomorrow=(date+datetime.timedelta(days=1)).isoformat()
yesterday=(date-datetime.timedelta(days=1)).isoformat()
def notice_fields(title,start,expiry="",priority="normal"):
    form=request("notices.php")
    return dict(csrf=manager_token,society_id=sid,action="create",request_key=get_id(form,"request_key"),title=title,body="Meeting notes\nPlease attend <safely>",category="meeting",priority=priority,starts_on=start,expires_on=expiry)
current=notice_fields("Annual <Meeting>",visible_today,visible_today,"important")
request("notices.php",dict(current,expires_on=yesterday),400)
request("notices.php",current,400,photo=b"invalid attachment",photo_field="attachment")
request("notices.php",current,303,photo=pdf,photo_field="attachment")
request("notices.php",current,303,photo=pdf,photo_field="attachment")
register=request("notices.php")
assert register.count("Annual &lt;Meeting&gt;")==1
nid=re.search(r'notices.php\?id=(\d+)">Annual &lt;Meeting&gt;</a>',register).group(1)
nurl="notices.php?id="+nid
nattachment="notice-attachment.php?id="+nid
assert request(nattachment,raw=True)==pdf
opener=managed_session
assert "Notice board" in request("owner.php")
assert "Annual &lt;Meeting&gt;" not in request("notices.php")
assert 'data-notification-category="notices"' not in request("owner.php")
request(nurl,expected=404);request(nattachment,expected=404)
opener=manager_opener
request(nurl,dict(csrf=manager_token,society_id=sid,action="publish"),303)
assert "Published" in request(nurl)
future=notice_fields("Future scheduled notice",tomorrow,priority="urgent")
request("notices.php",future,303,photo=pdf,photo_field="attachment")
futureid=re.search(r'notices.php\?id=(\d+)">Future scheduled notice</a>',request("notices.php")).group(1)
futureurl="notices.php?id="+futureid
request(futureurl,dict(csrf=manager_token,society_id=sid,action="publish"),303)
assert "Scheduled" in request(futureurl)
expired=notice_fields("Expired draft",yesterday,yesterday)
request("notices.php",expired,303)
expiredid=re.search(r'notices.php\?id=(\d+)">Expired draft</a>',request("notices.php")).group(1)
request("notices.php?id="+expiredid,dict(csrf=manager_token,society_id=sid,action="publish"),400)
opener=managed_session
notices=request("notices.php")
assert "Annual &lt;Meeting&gt;" in notices and "Future scheduled notice" not in notices and "Expired draft" not in notices
assert 'id="admin-sidebar"' not in notices
assert 'href="'+nurl+'" data-notification-category="notices" data-notification-count="1"' in notices
assert 'href="'+futureurl+'" data-notification-category="notices"' not in notices
assert "Please attend &lt;safely&gt;" in request(nurl)
request(futureurl,expected=404);request("notice-attachment.php?id="+futureid,expected=404)
assert request(nattachment,raw=True)==pdf
ntoken=csrf(request(nurl))
request(nurl,dict(csrf=ntoken,society_id=sid,action="publish"),403)
request(nurl,dict(csrf=ntoken,society_id=sid,action="mark_read"),303)
request(nurl,dict(csrf=ntoken,society_id=sid,action="mark_read"),303)
assert "Acknowledged" in request(nurl)
assert 'data-notification-category="notices"' not in request("owner.php")
opener=owner_b
assert "Annual &lt;Meeting&gt;" in request("notices.php")
assert 'href="'+nurl+'" data-notification-category="notices" data-notification-count="1"' in request("owner.php")
assert "Acknowledge notice" in request(nurl)
opener=owner_a
request(nurl,expected=403)
opener=manager_opener
assert "1 owner acknowledgement(s)." in request(nurl)
assert "Active announcements" in request("index.php")
request(nurl,dict(csrf=manager_token,society_id=other,action="archive"),409)
request(nurl,dict(csrf=manager_token,society_id=sid,action="archive"),303)
opener=managed_session
request(nurl,expected=404);request(nattachment,expected=404)
opener=manager_opener
request(nurl,dict(csrf=manager_token,society_id=sid,action="restore"),303)
request(nurl,dict(current,action="save",title="Revised announcement",remove_attachment="yes"),303)
request(nattachment,expected=404)
request(nurl,dict(csrf=manager_token,society_id=sid,action="publish"),303)
assert "0 owner acknowledgement(s)." in request(nurl)
opener=managed_session
assert "Revised announcement" in request(nurl) and "Acknowledge notice" in request(nurl)
opener=notice_admin
request("select-society.php",dict(csrf=ct,society_id=other),303)
request(nurl,expected=404)
assert "Revised announcement" not in request("notices.php")
request("select-society.php",dict(csrf=ct,society_id=sid),303)
assert "Revised announcement" in request(nurl)
opener=fresh_session()
request("notices.php",expected=303,location="index.php");request(nattachment,expected=403)
print("Notice drafts, publication, schedule, inclusive expiry, attachments, acknowledgement, archive and scope passed.")
subprocess.check_call(["php","tests/notice-expiry.php",nid])
opener=managed_session
request(nurl,expected=404)
opener=manager_opener
assert "Expired" in request(nurl)
print("Published notice expiry checked.")

# Absolute four-hour sessions, separate storage, cookie lifetime and safe expiry.
import time
def session_cookie(browser):
    jar=next(h.cookiejar for h in browser.handlers if isinstance(h,urllib.request.HTTPCookieProcessor))
    return next(c for c in jar if c.name=="chs_session")
def age_session(browser,seconds):
    subprocess.check_call(["php","tests/session-age.php",session_cookie(browser).value,str(seconds)])
def remaining(body):
    return int(re.search(r'data-session-remaining="(\d+)"',body).group(1))
opener=manager_opener
age_session(opener,14300)
before=request("index.php")
assert 0<remaining(before)<=100
cookie=session_cookie(opener)
assert 0<remaining(request("staff.php"))<=remaining(before)
assert session_cookie(opener).expires==cookie.expires
age_session(opener,14400)
request("staff.php",expected=303,location="index.php")
assert "Your four-hour session has ended" in request("index.php")
request("staff.php",expected=303,location="index.php")
# A fresh login issues a persistent cookie and restores a full deadline.
opener=fresh_session()
fresh=login("manager@example.test","Synthetic-Manager!123")
assert 14390<=remaining(fresh)<=14400
assert 14390<=session_cookie(opener).expires-int(time.time())<=14400
new_token=csrf(fresh)
age_session(opener,14400)
request("staff.php",dict(csrf=new_token,society_id=sid,action="create",name="Must not save",staff_role="maintenance"),303,location="index.php")
assert "Changes were not saved" in request("index.php")
fresh=login("manager@example.test","Synthetic-Manager!123")
assert "Must not save" not in request("staff.php")
# Existing authenticated owner and security sessions follow the same absolute deadline.
opener=managed_session
age_session(opener,14300)
assert 0<remaining(request("owner.php"))<=100
age_session(opener,14400)
request("owner.php",expected=303,location="index.php")
request(attachment,expected=403)
opener=fresh_session()
security_page=login("guard@example.test","Synthetic-Guard!789",security=True)
assert 14390<=remaining(security_page)<=14400
age_session(opener,14400)
request("visitor-alerts.php",expected=403)
request("visitors.php",expected=303,location="index.php")
assert "Your four-hour session has ended" in request("index.php")
print("Fixed four-hour sessions, cookie lifetime, no sliding extension, safe expiry and role checks passed.")

# Facility booking: management setup, exclusive reservation, owner isolation,
# approval history, rejection/cancellation, and society-scoped access.
opener=fresh_session()
manager=login("manager@example.test","Synthetic-Manager!123")
facility_manager=opener
ft=csrf(request("facilities.php"))
fields=dict(csrf=ft,society_id=sid,action="save_facility",name="Synthetic Community Hall",category="hall",description="Test hall",capacity="20",opens_at="08:00",closes_at="20:00",active="1")
request("facilities.php",dict(fields,closes_at="07:00"),400)
request("facilities.php",fields,303)
fpage=request("facilities.php")
fid=re.search(r'facilities.php\?edit=(\d+)',fpage).group(1)
assert "Synthetic Community Hall" in fpage and "Facility booking requests" in request("index.php")
opener=fresh_session()
request("index.php",dict(csrf=csrf(request("index.php")),email="managed@example.test",password="Synthetic-Owner!123"),303,location="owner.php")
facility_owner=opener
availability="facilities.php?facility_id="+fid+"&date="+tomorrow
fpage=request(availability)
assert "Available" in fpage and "Request booking" in fpage and "Add facility" not in fpage
first=dict(csrf=csrf(fpage),society_id=sid,action="request",facility_id=fid,booking_date=tomorrow,starts_at="10:00",ends_at="11:00",attendees="5",purpose="Synthetic private celebration",request_key=get_id(fpage,"request_key"))
request(availability,dict(first,attendees="21"),400)
request(availability,dict(first,starts_at="07:00"),400)
request(availability,dict(first,starts_at="10:15"),400)
request(availability,first,303)
request(availability,first,303)
booking_list=request("facilities.php")
ids=re.findall(r'facilities.php\?booking=(\d+)">',booking_list)
assert len(ids)==1
burl="facilities.php?booking="+ids[0]
assert 'href="'+burl+'" data-notification-category="bookings" data-notification-count="1"' in booking_list
assert "Pending approval" in request(burl)
request(burl,dict(csrf=first["csrf"],society_id=sid,action="approve",note=""),403)
opener=owner_b
request(burl,expected=404)
fpage=request(availability)
assert "Reserved" in fpage and "Synthetic private celebration" not in fpage and "Managed Owner Updated" not in fpage
second=dict(first,csrf=csrf(fpage),request_key=get_id(fpage,"request_key"),purpose="Second owner booking",starts_at="10:30",ends_at="11:30")
assert "overlaps" in request(availability,second,400)
request(availability,dict(second,starts_at="11:00",ends_at="12:00"),303)
second_id=re.search(r'facilities.php\?booking=(\d+)',request("facilities.php")).group(1)
second_url="facilities.php?booking="+second_id
opener=facility_manager
assert "Managed Owner Updated" in request(burl)
request("facilities.php?edit="+fid,dict(fields,active="0"),400)
request(burl,dict(csrf=ft,society_id=other,action="approve",note=""),409)
request(burl,dict(csrf=ft,society_id=sid,action="approve",note="Approved for test"),303)
assert "Approved for test" in request(burl)
request(second_url,dict(csrf=ft,society_id=sid,action="reject",note=""),400)
request(second_url,dict(csrf=ft,society_id=sid,action="reject",note="Not needed"),303)
assert "Rejected" in request(second_url)
opener=facility_owner
request(burl,dict(csrf=first["csrf"],society_id=sid,action="cancel",note="Plans changed"),303)
assert "Cancelled" in request(burl)
fpage=request(availability)
assert "10:00 – 10:30" in fpage and "Reserved" not in fpage
request(availability,dict(first,request_key=get_id(fpage,"request_key")),303)
opener=notice_admin
request("select-society.php",dict(csrf=ct,society_id=other),303)
request(burl,expected=404)
request(availability,expected=404)
assert "Synthetic Community Hall" not in request("facilities.php")
request("select-society.php",dict(csrf=ct,society_id=sid),303)
assert "Cancelled" in request(burl)
opener=fresh_session()
request("facilities.php",expected=303,location="index.php")
print("Facility configuration, booking, overlap protection, idempotency, approval, rejection, cancellation and isolation passed.")

# Parking inventory, owner claims, owner/tenant allocation, recurring charges,
# payment history, release and private society/owner scope.
opener=facility_manager
p=request("parking.php");pt=csrf(p)
assert "Open car parking" in p and "Common bike parking" in p
assert "Parking requests" in request("index.php")
def parking_post(action,expected=303,**fields):
    return request("parking.php",dict(csrf=pt,society_id=sid,action=action,**fields),expected)
parking_post("add_spaces",vehicle_type="car",parking_number="C-",count="2",start_number="1")
parking_post("add_spaces",vehicle_type="bike",parking_number="B-",count="3",start_number="1")
parking_post("add_spaces",400,vehicle_type="car",parking_number="C-",count="2",start_number="1")
p=request("parking.php")
car=re.search(r'<option value="(\d+)">C-1 · Open car parking</option>',p).group(1)
bike=re.search(r'<option value="(\d+)">B-1 · Common bike parking</option>',p).group(1)
pmonth=re.search(r'name="first_month"[^>]*value="(\d{4}-\d{2})"',p).group(1)
assert 'data-workspace="society"' in p and "Generate parking charges" not in p
pcharges=request("parking.php?view=charges")
assert 'data-workspace="accounts"' in pcharges and "Generate parking charges" in pcharges
assert "Add parking inventory" not in pcharges and "Assign parking</h2>" not in pcharges
pday=re.search(r'name="due_date"[^>]*value="(\d{4}-\d{2}-\d{2})"',pcharges).group(1)
opener=facility_owner
p=request("owner.php?view=vehicles")
assert "Open My Parking" in p and 'action="parking.php"' not in p
p=request("parking.php")
claim=dict(csrf=csrf(p),society_id=sid,action="claim",vehicle_type="car",parking_number="c-1",vehicle_registration="MH12 XX 1234")
request("parking.php",claim,303)
request("parking.php",claim,400)
assert "C-1" in request("parking.php") and "Pending" in request("parking.php")
request("parking.php",dict(claim,action="add_spaces"),403)
opener=owner_b
assert "MH12 XX 1234" not in request("parking.php")
opener=facility_manager
p=request("parking.php")
claimid=re.search(r'name="claim_id" value="(\d+)"',p).group(1)
common=dict(owner_id=managed_id,tenant_id="",billing_cycle="monthly",rate="250",first_month=pmonth,vehicle_registration="",claim_id=claimid)
parking_post("assign",400,space_id=bike,**common)
parking_post("assign",space_id=car,**common)
parking_post("assign",400,space_id=car,**dict(common,claim_id=""))
parking_post("toggle_space",400,space_id=car,active="0")
annual=dict(common,billing_cycle="yearly",rate="1200",tenant_id=managed_tid,claim_id="",vehicle_registration="MH12 BIKE")
parking_post("assign",400,space_id=bike,**dict(annual,owner_id=oid_b))
parking_post("assign",space_id=bike,**annual)
p=request("parking.php")
assert "Managed Tenant Updated" in p and "MH12 XX 1234" in p
parking_post("generate",month=pmonth,due_date=pday)
parking_post("generate",month=pmonth,due_date=pday)
p=request("parking.php?view=charges")
cids=re.findall(r'parking.php\?charge=(\d+)',p)
assert len(cids)==2
chargepages=[request("parking.php?charge="+x) for x in cids]
ci=next(i for i,q in enumerate(chargepages) if "C-1" in q)
cpage=chargepages[ci];curl="parking.php?charge="+cids[ci]
assert 'data-workspace="accounts"' in cpage
assert "250.00" in cpage
assert "1,200.00" in chargepages[1-ci]
pmt=dict(csrf=csrf(cpage),society_id=sid,action="record",amount="100",method="cash",reference_no="",payment_date=pday,request_key=get_id(cpage,"request_key"))
request(curl,dict(pmt,amount="251"),400)
request(curl,pmt,303);request(curl,pmt,303)
assert "150.00" in request(curl)
opener=owner_b
request(curl,expected=404)
opener=facility_owner
assert "250.00" in request(curl) and "150.00" in request(curl)
assert 'data-notification-category="parking" data-notification-count="2"' in request("owner.php")
assert "Managed Tenant Updated" in request("parking.php")
request(curl,dict(pmt,csrf=csrf(request(curl))),403)
opener=facility_manager
cpage=request(curl)
pid=get_id(cpage,"payment_id")
request(curl,dict(csrf=pt,society_id=sid,action="reverse",payment_id=pid,reason="Correction"),303)
assert "Reversed: Correction" in request(curl)
p=request("parking.php")
aid=re.search(r'name="assignment_id" value="(\d+)"',p).group(1)
parking_post("release",assignment_id=aid,reason="Parking returned")
assert "Released" in request("parking.php") and "250.00" in request(curl)
opener=notice_admin
request("select-society.php",dict(csrf=ct,society_id=other),303)
request(curl,expected=404)
request("parking.php?owner_id="+managed_id,expected=404)
assert "C-1" not in request("parking.php")
assert "C-1" not in request("parking.php?view=charges")
assert "C-1" not in request("accounts.php")
request("select-society.php",dict(csrf=ct,society_id=sid),303)
assert "C-1" in request(curl)
opener=fresh_session()
request("parking.php",expected=303,location="index.php")
print("Parking inventory, owner claims, tenant allocation, monthly/yearly billing, duplicate protection, payment reversal and role isolation passed.")

# Financial ledger derives invoices/payments without duplication, and supports
# documented vouchers, attachments, balanced reports, CSV and access isolation.
import csv, io
from decimal import Decimal
opener=facility_manager
finance=request("finance.php")
assert "Financial Reports & Accounting" in finance and "Member receivables" in finance
assert '<ul class="nav nav-tabs finance-tabs">' in finance
assert 'aria-current="page">Overview</a>' in finance
past_report=request("finance.php?year=2000&view=journal")
assert '<a class="nav-link active" href="finance.php?year=2000&amp;view=journal" aria-current="page">General journal</a>' in past_report
assert past_report.count('class="nav-link')==9
assert 'href="finance.php?year=2000&amp;view=balance">Balance sheet</a>' in past_report
assert 'name="year" class="form-select"' in past_report and "Download CSV" in past_report
voucher_tabs=request("finance.php?year=2000&view=vouchers")
assert 'aria-current="page">Vouchers</a>' in voucher_tabs and 'aria-label="Create voucher"' in voucher_tabs

year=int(pday[:4])-(int(pday[5:7])<4)
def report(view,extra=""):
    return list(csv.DictReader(io.StringIO(request(f"finance.php?year={year}&view={view}&export=csv"+extra))))
base_journal=report("journal")
assert any(r["Reference"].startswith("INV-") for r in base_journal)
assert any(r["Reference"]=="PK-"+cids[ci] for r in base_journal)
assert any(r["Reference"].startswith("RC-P-") and r["Reference"].endswith("-R") for r in base_journal)
def account_total(rows):
    return sum(Decimal(r["Amount"]) for r in rows)
def create_voucher(kind,account,fund,amount,description,party="",attachment=None,expected=303):
    url="finance-voucher.php?kind="+kind
    form=request(url)
    data=dict(csrf=csrf(form),society_id=sid,action="create",kind=kind,account=account,fund=fund,amount=amount,entry_date=pday,party=party,description=description,reference_no="fixture-ref",request_key=get_id(form,"request_key"))
    request(url,data,expected,photo=attachment,photo_field="attachment")
    return url,data
url,expense=create_voucher("expense","electricity","bank","125.50","Electricity fixture","=SUM(1+1)",attachment=pdf)
request(url,expense,303,photo=pdf,photo_field="attachment")
request(url,dict(expense,amount="-1"),400)
request(url,dict(expense,society_id=other),409)
create_voucher("income","facility","cash","500","Event receipt fixture","Fixture payer")
create_voucher("transfer","","cash","200","Cash deposit fixture")
create_voucher("opening","bank","","1000","Verified bank opening")
create_voucher("opening","bank","","1000","Duplicate opening",expected=400)
create_voucher("income","maintenance","cash","100","Duplicate collection","Fixture payer",expected=400)
vouchers=report("vouchers")
assert len(vouchers)==4
expense_row=next(r for r in vouchers if r["Description"]=="Electricity fixture")
assert expense_row["Party"]=="'=SUM(1+1)"
vid=expense_row["Voucher"][2:]
vurl="finance-voucher.php?id="+vid
aurl="finance-attachment.php?id="+vid
assert "Electricity fixture" in request(vurl)
assert request(aurl,raw=True)==pdf
journal=report("journal")
assert len(journal)==len(base_journal)+4
assert any(r["Debit account"]=="Electricity" and r["Credit account"]=="Bank" and r["Amount"]=="125.50" for r in journal)
assert any(r["Debit account"]=="Bank" and r["Credit account"]=="Cash" and r["Amount"]=="200.00" for r in journal)
for row in report("trial"):
    if row["Account"]=="Total": assert Decimal(row["Debit balance"])==Decimal(row["Credit balance"])
for row in report("balance"):
    if row["Section"]=="Difference": assert Decimal(row["Amount"])==0
assert any(r["Reference"]=="V-"+vid for r in report("bank"))
assert any(r["Reference"].startswith("V-") and r["Received"]=="500.00" for r in report("cash"))
assert any(r["Invoice"]=="PK-"+cids[ci] and r["Outstanding"]=="250.00" for r in report("members"))
assert any(r["Account"]=="Electricity" and r["Amount"]=="125.50" for r in report("income"))
request("finance.php?year=9999",expected=400)
opener=facility_owner
request("finance.php",expected=403);request("accounts.php",expected=403);request("tax.php",expected=403);request("vendors.php",expected=403);request(vurl,expected=403);request(aurl,expected=403)
opener=facility_manager
reverse=dict(csrf=csrf(request(vurl)),society_id=sid,action="reverse",reason="Correction of expense")
request(vurl,reverse,303)
request(vurl,reverse,400)
assert "Reversed" in request(vurl)
assert any(r["Reference"]=="V-"+vid+"-R" and r["Credit account"]=="Electricity" for r in report("journal"))
assert any(r["Account"]=="Electricity" and r["Amount"]=="0.00" for r in report("income"))
opener=notice_admin
request("select-society.php",dict(csrf=ct,society_id=other),303)
request(vurl,expected=404);request(aurl,expected=404)
assert "Electricity fixture" not in request("finance.php?view=vouchers")
request("select-society.php",dict(csrf=ct,society_id=sid),303)
assert "Electricity fixture" in request(vurl)
opener=fresh_session()
request("finance.php",expected=303,location="index.php");request(aurl,expected=403)
print("Financial posting, vouchers, attachments, reports, balance equations, CSV safety, reversal and role isolation passed.")

# GST opt-in, immutable bill tax snapshots, input credit and withholding, tax ledger.
opener=facility_manager
taxpage=request("tax.php")
assert "Disabled" in taxpage
tt=csrf(taxpage)
settings=dict(csrf=tt,society_id=sid,action="settings",enabled="1",gstin="27ABCDE1234F1Z5",legal_name="Synthetic RWA",address="Synthetic address",state_code="27",sac="999598",maintenance_gate="threshold",threshold="7500",confirmed="yes",rate_maintenance="18",rate_bill_parking="0",rate_sinking="0",rate_repair="0",rate_other="0",rate_parking="18")
request("tax.php",dict(settings,confirmed=""),400)
request("tax.php",dict(settings,state_code="29"),400)
request("tax.php",settings,303)
assert "Enabled" in request("tax.php")
# Use a distinct billing period to avoid overwriting existing bills.
txperiod="2028-01"
basebill=dict(charge,csrf=csrf(request("billing.php")),period=txperiod,due_date="2028-01-31",maintenance="9000",parking="0",sinking="0",repair="0",other="0")
request("billing.php",basebill,303)
request("billing.php",basebill,303)
txregister=request("billing.php?month="+txperiod)
tid=re.search(r'billing.php\?id=(\d+)',txregister).group(1)
txurl="billing.php?id="+tid
txinvoice=request(txurl)
assert all(x in txinvoice for x in ["27ABCDE1234F1Z5","CGST","SGST","810.00","10,620.00"])
assert "27ABCDE1234F1Z5" not in request(bill_url)
# Taxed parking charge at current month's configured rate.
pp=request("parking.php")
b2=re.search(r'<option value="(\d+)">B-2 · Common bike parking</option>',pp).group(1)
parking_post("assign",space_id=b2,**dict(common,claim_id="",rate="100",owner_id=managed_id))
parking_post("generate",month=pmonth,due_date=pday)
txcsv=list(csv.DictReader(io.StringIO(request("tax.php?month="+pmonth+"&export=csv"))))
assert any(row["Reference"]=="INV-"+tid and row["CGST"]=="810.00" for row in txcsv)
assert any(row["Type"]=="Output" and row["Base / gross INR"]=="100.00" and row["SGST"]=="9.00" for row in txcsv)
# Expense gross 1180, eligible ITC 180, TDS 100: net bank 1080, expense 1000.
expurl="finance-voucher.php?kind=expense"
fp=request(expurl)
taxexpense=dict(csrf=csrf(fp),society_id=sid,action="create",kind="expense",account="repairs",fund="bank",amount="1180",entry_date=pday,party="Synthetic vendor",description="GST repair fixture",reference_no="INV-TAX",request_key=get_id(fp,"request_key"),cgst="90",sgst="90",igst="0",itc_cgst="90",itc_sgst="90",itc_igst="0",tds="100",supplier_gstin="27ABCDE1234F1Z5",tax_reference="GST-TEST",tds_section="Test section",tax_confirmed="yes")
request(expurl,dict(taxexpense,itc_cgst="91"),400)
request(expurl,taxexpense,303)
txvoucher=next(r for r in report("vouchers") if r["Description"]=="GST repair fixture")
assert "1,080.00" in request("finance-voucher.php?id="+txvoucher["Voucher"][2:])
journal=report("journal")
assert any(r["Reference"]=="INV-"+tid and r["Credit account"]=="Output CGST payable" and r["Amount"]=="810.00" for r in journal)
assert any(r["Reference"]==txvoucher["Voucher"] and r["Credit account"]=="TDS payable" and r["Amount"]=="100.00" for r in journal)
assert any(r["Reference"]==txvoucher["Voucher"] and r["Debit account"]=="Eligible input CGST" and r["Amount"]=="90.00" for r in journal)
tp=request("tax.php")
move=dict(csrf=csrf(tp),society_id=sid,action="movement",kind="remittance",tax_head="tds",amount="100",entry_date=pday,reference_no="Challan fixture",request_key=get_id(tp,"request_key"),confirmed="yes")
request("tax.php",move,303);request("tax.php",move,303)
assert any(r["Debit account"]=="TDS payable" and r["Credit account"]=="Bank" and r["Amount"]=="100.00" for r in report("journal"))
assert len([r for r in report("journal") if "Challan fixture" in r["Narration"]])==1
for row in report("trial"):
    if row["Account"]=="Total": assert Decimal(row["Debit balance"])==Decimal(row["Credit balance"])
for row in report("balance"):
    if row["Section"]=="Difference": assert Decimal(row["Amount"])==0
request("tax.php",dict(settings,enabled="0"),303)
assert "Disabled" in request("tax.php") and "10,620.00" in request(txurl)
opener=facility_owner
request("tax.php",expected=403);request("vendors.php",expected=403)
assert "810.00" in request(txurl)
opener=notice_admin
request("select-society.php",dict(csrf=ct,society_id=other),303)
assert "Synthetic RWA" not in request("tax.php")
request("select-society.php",dict(csrf=ct,society_id=sid),303)
assert "Synthetic RWA" in request("tax.php")
print("GST opt-in, preserved invoice snapshots, parking tax, input GST/TDS, remittance, accounting and society isolation passed.")

# Vendor profile, AMC, unpaid invoice, GST/TDS, partial payment and reversals.
opener=facility_manager
vp=request("vendors.php")
vt=csrf(vp)
vfields=dict(csrf=vt,society_id=sid,action="save",name="Synthetic Lift Co",category="lift",contact_name="Synthetic Contact",phone="1234567890",email="lift@example.test",address="Synthetic address",gstin="27ABCDE1234F1Z5",pan="ABCDE1234F",active="1")
request("vendors.php",dict(vfields,pan="ZZZZZ9999Z"),400)
request("vendors.php",vfields,303)
request("vendors.php",vfields,400)
vendor_list=request("vendors.php")
vid=re.search(r'vendors.php\?id=(\d+)',vendor_list).group(1)
vurl="vendors.php?id="+vid
assert "Synthetic Lift Co" in request(vurl)
assert "ABCDE1234F" in request(vurl)
enddate=(datetime.date.fromisoformat(pday)+datetime.timedelta(days=10)).isoformat()
contract=dict(csrf=csrf(request(vurl)),society_id=sid,action="contract",kind="amc",title="Lift AMC fixture",reference_no="AMC-TEST",starts_on=pday,ends_on=enddate,value="15000",notes="Periodic service",request_key=get_id(request(vurl),"request_key"))
request(vurl,dict(contract,ends_on="2000-01-01"),400)
request(vurl,contract,303,photo=pdf,photo_field="attachment")
request(vurl,contract,303,photo=pdf,photo_field="attachment")
page=request(vurl)
assert "Expires soon" in page and "Lift AMC fixture" in request("vendors.php")
assert "Expiring vendor contracts" not in request("index.php")
assert "Expiring vendor contracts" in request("accounts.php")
cid=get_id(page,"contract_id")
doc="vendor-document.php?type=contract&id="+cid
assert request(doc,raw=True)==pdf
# Input credit is explicitly enabled and reviewed for the synthetic fixture only.
request("tax.php",settings,303)
newurl="vendor-invoice.php?vendor_id="+vid
fp=request(newurl)
inv=dict(csrf=csrf(fp),society_id=sid,action="create",invoice_no="LIFT-001",invoice_date=pday,due_date=enddate,expense_account="lift",description="Lift maintenance invoice",base_amount="1000",contract_id=cid,request_key=get_id(fp,"request_key"),cgst="90",sgst="90",igst="0",itc_cgst="90",itc_sgst="90",itc_igst="0",tds="100",supplier_gstin="27ABCDE1234F1Z5",tds_section="Test section",tax_confirmed="yes")
request(newurl,dict(inv,itc_cgst="91"),400)
request(newurl,inv,303,photo=pdf,photo_field="attachment")
request(newurl,inv,303,photo=pdf,photo_field="attachment")
request(newurl,dict(inv,request_key=get_id(request(newurl),"request_key")),400)
page=request(vurl)
ids=re.findall(r'vendor-invoice.php\?id=(\d+)',page)
assert len(ids)==1
iid=ids[0];iurl="vendor-invoice.php?id="+iid
ip=request(iurl)
assert "1,180.00" in ip and "1,080.00" in ip and "Unpaid" in ip
idoc="vendor-document.php?type=invoice&id="+iid
assert request(idoc,raw=True)==pdf
journal=report("journal")
assert any(r["Reference"]=="VI-"+iid and r["Credit account"]=="Vendor payables" for r in journal)
assert any(r["Reference"]=="VI-"+iid and r["Debit account"]=="Eligible input CGST" for r in journal)
assert any(r["Reference"]=="VI-"+iid and r["Credit account"]=="TDS payable" for r in journal)
assert any(r["Account"]=="Vendor payables" and r["Credit balance"]=="1080.00" for r in report("trial"))
taxcsv=list(csv.DictReader(io.StringIO(request("tax.php?month="+pmonth+"&export=csv"))))
assert any(r["Reference"]=="VI-"+iid and r["TDS"]=="100.00" for r in taxcsv)
vpmt=dict(csrf=csrf(ip),society_id=sid,action="pay",amount="500",method="bank_transfer",reference_no="TEST-BANK",payment_date=pday,request_key=get_id(ip,"request_key"))
request(iurl,dict(vpmt,amount="1081"),400)
request(iurl,vpmt,303);request(iurl,vpmt,303)
assert "580.00" in request(iurl) and "Part paid" in request(iurl)
assert any(r["Account"]=="Vendor payables" and r["Credit balance"]=="580.00" for r in report("trial"))
request(iurl,dict(csrf=vt,society_id=sid,action="reverse_invoice",reason="Should not reverse paid invoice"),400)
opener=facility_owner
request("vendors.php",expected=403);request(vurl,expected=403);request(iurl,expected=403);request(doc,expected=403);request(idoc,expected=403)
opener=facility_manager
pp=request(iurl)
vpid=get_id(pp,"payment_id")
request(iurl,dict(csrf=vt,society_id=sid,action="reverse_payment",payment_id=vpid,reason="Correction"),303)
assert "1,080.00" in request(iurl)
assert any(r["Reference"].startswith("VP-") and r["Reference"].endswith("-R") for r in report("journal"))
request(iurl,dict(csrf=vt,society_id=sid,action="reverse_invoice",reason="Duplicate supplier document"),303)
assert "Reversed" in request(iurl)
assert any(r["Reference"]=="VI-"+iid+"-R" for r in report("journal"))
for row in report("trial"):
    if row["Account"]=="Total": assert Decimal(row["Debit balance"])==Decimal(row["Credit balance"])
for row in report("balance"):
    if row["Section"]=="Difference": assert Decimal(row["Amount"])==0
request(vurl,dict(csrf=vt,society_id=sid,action="terminate",contract_id=cid,reason="Contract replaced"),303)
assert "Terminated" in request(vurl)
request("tax.php",dict(settings,enabled="0"),303)
opener=notice_admin
request("select-society.php",dict(csrf=ct,society_id=other),303)
request(vurl,expected=404);request(iurl,expected=404);request(doc,expected=404);request(idoc,expected=404)
assert "Synthetic Lift Co" not in request("vendors.php")
request("select-society.php",dict(csrf=ct,society_id=sid),303)
assert "Synthetic Lift Co" in request(vurl)
opener=fresh_session()
request("vendors.php",expected=303,location="index.php");request(idoc,expected=403)
print("Vendor profile, AMC expiry, private documents, payables, payments, GST/TDS, reversals and isolation passed.")

# Asset inventory: add/edit, status and warranty filters, contract links and isolation.
opener=facility_manager
ap=request("asset-register.php")
assert "Asset Management" in ap and "Add asset" in ap
at=csrf(request("asset-register.php?new=1"))
anew="asset-register.php?new=1"
asset_fields=dict(csrf=at,society_id=sid,action="save",asset_code="LIFT-A-001",name="Synthetic Wing A Lift",category="lift",location="Wing A",manufacturer="Synthetic Manufacturer",model_no="X100",serial_no="TEST-100",purchased_on=pday,warranty_until=enddate,status="operational",vendor_id="",contract_id=cid,notes="Synthetic service instructions")
request(anew,dict(asset_fields,csrf="wrong"),403)
request(anew,dict(asset_fields,society_id=other),409)
request(anew,dict(asset_fields,warranty_until="1900-01-01"),400)
request(anew,dict(asset_fields,contract_id="99999999"),400)
request(anew,asset_fields,303)
request(anew,asset_fields,400)
alist=request("asset-register.php?q=LIFT-A-001")
assert "Synthetic Wing A Lift" in alist and "Synthetic Lift Co" in alist
aid=re.search(r'asset-register.php\?id=(\d+)',alist).group(1)
aurl="asset-register.php?id="+aid
assert "Synthetic Manufacturer" in request(aurl)
assert "Synthetic Wing A Lift" in request("asset-register.php?warranty=soon")
assert "Synthetic Wing A Lift" not in request("asset-register.php?status=retired")
request(aurl,dict(asset_fields,status="under_repair"),303)
assert "Synthetic Wing A Lift" in request("asset-register.php?status=under_repair")
assert "Assets needing attention" in request("index.php")
request(aurl,dict(asset_fields,status="retired"),303)
assert "Synthetic Wing A Lift" in request("asset-register.php?status=retired")
assert "Synthetic Wing A Lift" not in request("asset-register.php?warranty=soon")
opener=facility_owner
request("asset-register.php",expected=403)
request(aurl,expected=403)
opener=notice_admin
request("select-society.php",dict(csrf=ct,society_id=other),303)
request(aurl,expected=404)
assert "Synthetic Wing A Lift" not in request("asset-register.php")
request(anew,dict(asset_fields,csrf=ct,society_id=other),400)
request("select-society.php",dict(csrf=ct,society_id=sid),303)
assert "Synthetic Wing A Lift" in request(aurl)
opener=fresh_session()
request("asset-register.php",expected=303,location="index.php")
print("Asset register, warranty, vendor links, filters and society isolation passed.")

# Society profile and branding are private per society and editable by admin or manager.
# Recreate missing profile table on a database with existing records.
subprocess.check_call(["php","tests/society-fixture.php","legacy-profile"])
opener=notice_admin
settings_url="society-settings.php"
logo_url="society-logo.php?id="+sid
logo_page=request(settings_url)
assert "Society Settings" in logo_page and "Default SNCHS branding" in logo_page
assert "Government registration number" in logo_page and "Short name" in logo_page
profile_fields=dict(csrf=csrf(logo_page),society_id=sid,action="save_profile",name="Configured Test Society",registration_number="PUNE/CHS/TEST-001",address="Test Street\nTest Building",city="Pune",state="Maharashtra",postal_code="411001",phone="+91 98765 43210",email="society@example.test",contact_person="Test Secretary")
request(settings_url,dict(profile_fields,csrf="wrong"),403)
request(settings_url,dict(profile_fields,society_id=other),409)
request(settings_url,dict(profile_fields,email="invalid"),400)
request(settings_url,dict(profile_fields,phone="abcde"),400)
request(settings_url,dict(profile_fields,name=""),400)
assert "Configured Test Society" not in request("index.php")
request(settings_url,profile_fields,303)
profile_page=request(settings_url)
assert all(x in profile_page for x in ["Configured Test Society","PUNE/CHS/TEST-001","Test Street","Test Building","Maharashtra","411001","+91 98765 43210","society@example.test","Test Secretary","SNCHS"])
assert "Configured Test Society" in request("index.php") and "SNCHS" in request("flat-owners.php")
assert "society-brand-logo" not in request("index.php")
request(logo_url,expected=404)
logo_fields=dict(csrf=csrf(logo_page),society_id=sid,action="upload")
logo=png_fixture()
request(settings_url,dict(logo_fields,csrf="wrong"),403,photo=logo,photo_field="logo")
request(settings_url,dict(logo_fields,society_id=other),409,photo=logo,photo_field="logo")
request(settings_url,logo_fields,400,photo=pdf,photo_field="logo")
request(settings_url,logo_fields,400)
request(settings_url,logo_fields,303,photo=logo,photo_field="logo")
assert request(logo_url,raw=True)==logo
assert "Current logo" in request(settings_url)
assert 'class="society-brand-logo" src="'+logo_url+'"' in request("index.php")
replacement=png_fixture(b"\x10\x20\x30")
request(settings_url,logo_fields,303,photo=replacement,photo_field="logo")
assert request(logo_url,raw=True)==replacement
opener=facility_manager
manager_settings=request(settings_url)
assert "PUNE/CHS/TEST-001" in manager_settings and "Society Settings" in request("index.php")
manager_profile=dict(profile_fields,csrf=csrf(manager_settings),phone="+91 99999 88888")
request(settings_url,manager_profile,303)
assert "+91 99999 88888" in request(settings_url)
request(settings_url,dict(logo_fields,csrf=csrf(request("index.php"))),303,photo=replacement,photo_field="logo")
assert request(logo_url,raw=True)==replacement
request("society-logo.php?id="+other,expected=403)
opener=facility_owner
request(settings_url,expected=403)
request(settings_url,dict(profile_fields,csrf=csrf(request("owner.php"))),403)
assert 'class="society-brand-logo" src="'+logo_url+'"' in request("owner.php")
assert 'class="society-brand-logo" src="'+logo_url+'"' in request("billing.php")
assert request(logo_url,raw=True)==replacement
opener=fresh_session()
guard=login("guard@example.test","Synthetic-Guard!789",security=True)
assert 'class="society-brand-logo" src="'+logo_url+'"' in guard
assert "Society Settings" not in guard
request(settings_url,expected=403)
assert request(logo_url,raw=True)==replacement
opener=notice_admin
request("select-society.php",dict(csrf=ct,society_id=other),303)
other_settings=request(settings_url)
assert "Default SNCHS branding" in other_settings and "PUNE/CHS/TEST-001" not in other_settings and "Other Society" in other_settings
assert 'class="society-brand-logo" src="'+logo_url+'"' not in request("index.php")
request(settings_url,dict(logo_fields,action="remove"),409)
request("select-society.php",dict(csrf=ct,society_id=sid),303)
assert "+91 99999 88888" in request(settings_url)
request(settings_url,dict(logo_fields,action="remove"),303)
assert "Default SNCHS branding" in request(settings_url)
request(logo_url,expected=404)
opener=fresh_session()
request(logo_url,expected=403)
request(settings_url,expected=303,location="index.php")
print("Society profile settings, logo management, removed creation route, role permissions and society isolation passed.")

# Management can enter a new flat when registering a verified owner on their behalf.
opener=facility_manager
new_managed=dict(csrf=csrf(request("flat-owners.php")),society_id=sid,action="create_owner",name="On behalf owner",phone="1234567890",email="",unit_id="",wing="D Wing",flat_number="301",bike_count="0",car_count="0",password="",confirm_password="",verified="yes")
request("flat-owners.php",dict(new_managed,verified=""),400)
request("flat-owners.php",new_managed,303)
assert "D / 301" in request("visitors.php")
request("flat-owners.php",dict(new_managed,name="Duplicate",wing="D"),400)
print("Owner-supplied property registration, manager correction and on-behalf creation passed.")


# Bulk property CSV import: validation, preview, atomic save, role isolation and stale duplicate.
opener=facility_manager
bulk=request("property-import.php")
bulk_token=csrf(bulk)
assert 'Import CSV' in request("properties.php")
header="wing,flat_number,unit_type,area_sqft,occupancy_declaration"
assert request("property-import.php?template=1").strip()==header
bulk_fields=dict(csrf=bulk_token,society_id=sid,action="preview")
def bulk_preview(content,expected=200):
    return request("property-import.php",bulk_fields,expected,photo=content.encode("utf-8"),photo_field="csv_file")
valid=header+"\nX,CSV-101,flat,700,unknown\nX,CSV-G01,flat,,vacant\n"
assert "Invalid wing" in bulk_preview(header+"\n,CSV-BAD,flat,,\n",400)
assert "Duplicate wing and flat number" in bulk_preview(header+"\nX,CSV-DUP,flat,,\nX Wing,CSV-DUP,flat,,\n",400)
assert "No properties were imported" in bulk_preview(header+"\nX,CSV-ATOMIC,flat,,\nX,CSV-BAD,flat,-10,\n",400)
assert "<td>CSV-ATOMIC</td>" not in request("properties.php?q=CSV-ATOMIC")
preview=bulk_preview("\ufeff"+valid)
assert "Review 2 properties" in preview and "CSV-101" in preview and "CSV-G01" in preview
assert "<td>CSV-101</td>" not in request("properties.php?q=CSV-101")
import_token=get_id(preview,"import_token")
commit_fields=dict(csrf=bulk_token,society_id=sid,action="import",import_token=import_token)
request("property-import.php",dict(commit_fields,csrf="bad"),403)
request("property-import.php",commit_fields,303,location="properties.php")
assert "2 properties imported successfully" in request("properties.php")
assert "floor_no" not in bulk and "floor_no" not in preview
assert "<td>CSV-101</td>" in request("properties.php?q=CSV-101") and "<td>CSV-G01</td>" in request("properties.php?q=CSV-G01&status=vacant")
request("property-import.php",commit_fields,400)
assert "already exist" in bulk_preview(valid,400)
# New duplicates appearing after preview roll back every row, including earlier inserts.
preview=bulk_preview(header+"\nX,CSV-ROLLBACK,flat,,\nX,CSV-RACE,flat,,\n")
request("properties.php",dict(csrf=bulk_token,society_id=sid,action="create",wing="X",flat_number="CSV-RACE",unit_type="flat"),303)
request("property-import.php",dict(commit_fields,import_token=get_id(preview,"import_token")),400)
assert "<td>CSV-ROLLBACK</td>" not in request("properties.php?q=CSV-ROLLBACK")
opener=facility_owner
request("property-import.php",expected=403)
opener=notice_admin
request("property-import.php")
print("Bulk property CSV template, preview, validation, atomic import and access checks passed.")
