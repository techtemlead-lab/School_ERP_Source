# Local-only security, provisioning and real-school upload regression checks.
from pathlib import Path
import secrets,json,re,time,subprocess,http.cookiejar,urllib.request,urllib.error,urllib.parse,io,zipfile
root=Path(__file__).resolve().parents[1]
compose=['docker','compose','--env-file','deployment/.env.local','-f','deployment/compose.local.yml']
env=dict(l.split('=',1) for l in (root/'deployment/.env.local').read_text().splitlines() if '=' in l)
def php(code,service='main'):
 guard="<?php if(getenv('APP_ENV')!=='local')exit(91);"
 r=subprocess.run(compose+['exec','-T',service,'php'],input=(guard+code).encode(),capture_output=True,cwd=root,timeout=120)
 assert r.returncode==0,r.stderr.decode(errors='replace')[-1000:]
 return r.stdout
class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*a,**k):return None
class Browser:
 def __init__(self,port=8087,host='schoolmng.localhost'):
  self.port,self.host=port,host;self.op=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),NoRedirect())
 def get(self,path,data=None,headers=None):
  hdr={'Host':self.host+':'+str(self.port)};hdr.update(headers or {})
  if isinstance(data,dict):data=urllib.parse.urlencode(data).encode()
  req=urllib.request.Request('http://127.0.0.1:'+str(self.port)+path,data=data,headers=hdr)
  for attempt in range(31):
   try:r=self.op.open(req,timeout=120)
   except urllib.error.HTTPError as e:r=e
   raw=r.read()
   if r.code!=503 or b'All demo sessions are busy' not in raw or attempt==30:
    return r.code,raw,r.headers
   # Additional academic tests consume more than the initial five pools.
   # Wait only for the real worker's pre-allocation busy response.
   time.sleep(2)
def token(raw):return re.search(rb'name="csrf_token"[^>]*value="([^"]+)"',raw)[1].decode()
def captcha(raw):return ''.join(x.decode() for x in re.findall(rb'<text[^>]*>([0-9])</text>',raw))
def login(browser,username,password):
 s,raw,h=browser.get('/master/login.php')
 assert browser.get('/master/login.php',{'csrf_token':token(raw),'login':'1','username':username,'password':password})[0]==302
def after_replacement(browser,path):
 for attempt in range(30):
  status,raw,headers=browser.get(path)
  if status not in [502,503]:return status
  time.sleep(1)
 return status

def check(ok,text):
 assert ok,text
 print('PASS',text)
uids=[];tenant_id=None;code='citest'+secrets.token_hex(5);school_password=secrets.token_hex(16)
try:
 for role in ['viewer','admin']:
  name='regression_'+secrets.token_hex(6);pw=secrets.token_hex(16)
  code_php="require 'config/master_db.php';require 'master/_access.php';ensureUserMenuPermissionsTable($pdo_master);$pdo_master->prepare('INSERT INTO master_users(name,username,password,role,is_active) VALUES(?,?,?,?,1)')->execute(['Temporary regression user',"+json.dumps(name)+",password_hash("+json.dumps(pw)+",PASSWORD_DEFAULT),"+json.dumps(role)+"]);$id=(int)$pdo_master->lastInsertId();"
  if role=='admin':code_php+="foreach(['create_tenant','client_list','deploy','settings','trash','domain_tracker'] as $m)$pdo_master->prepare('INSERT INTO user_menu_permissions(user_id,menu_key,can_view,can_add,can_edit) VALUES(?,?,1,0,0)')->execute([$id,$m]);"
  uid=int(php(code_php+"echo $id;"));uids.append(uid)
  b=Browser();login(b,name,pw);s,raw,h=b.get('/master/change_password.php');csrf=token(raw)
  for path in ['/master/create_tenant.php','/master/deploy.php','/master/settings.php']:
   check(b.get(path)[0]==403,role+' cannot access '+path)
  for path in ['/master/toggle_status.php','/master/delete_tenant.php','/master/purge_tenant.php','/master/domain_save.php']:
   check(b.get(path,{'csrf_token':csrf,'tenant_id':'0','id':'0','new_status':'Suspended'})[0]==403,role+' direct write is denied '+path)
 owner=Browser();login(owner,'owner',env['LOCAL_ADMIN_PASSWORD'])
 s,raw,h=owner.get('/master/create_tenant.php');check(s==200,'authorized school setup form')
 status,raw,h=owner.get('/master/create_tenant.php',{'csrf_token':token(raw),'school_name':'CI Fictional School','school_code':code,'plan':'Trial','db_mode':'auto','super_admin_username':'ci_school_owner','super_admin_password':school_password,'contact_name':'CI Test','contact_phone':'','contact_email':'office@example.invalid'})
 check(status==200 and b'School setup queued' in raw,'automatic provisioning queued')
 check((code+'.schoolmng.localhost').encode() in raw and b'.www.' not in raw,'created school address omits www prefix')
 check(php("putenv('ERP_PRIMARY_HOST=www.schoolmng.com');$_ENV['ERP_PRIMARY_HOST']='www.schoolmng.com';require 'config/runtime.php';echo erp_base_domain();")==b'schoolmng.com','erp_base_domain strips www prefix')
 tenant=None
 for i in range(30):
  value=php("require 'config/master_db.php';$q=$pdo_master->prepare('SELECT * FROM tenants WHERE school_code=?');$q->execute(["+json.dumps(code)+"]);echo json_encode($q->fetch());")
  tenant=json.loads(value)
  if tenant:break
  time.sleep(2)
 check(bool(tenant),'CLI worker provisions a container-compatible school account');tenant_id=tenant['id']
 connect="$p=new PDO('mysql:host=db;dbname="+tenant['db_name']+";charset=utf8mb4',"+json.dumps(tenant['db_user'])+","+json.dumps(tenant['db_pass'])+",[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);"
 result=php("require 'config/provisioning.php';"+connect+"try{erp_install_empty_school($p,[]);echo 'UNSAFE';}catch(RuntimeException $e){echo 'SAFE';}")
 check(result==b'SAFE','existing school cannot be initialized again')
 school=Browser(host=code+'.schoolmng.localhost')
 s,raw,h=school.get('/admin/')
 fields={'csrf_token':token(raw),'login':'1','username':'ci_school_owner','password':school_password,'verification_code':captcha(raw),'branch_id':'1'}
 check(school.get('/admin/',fields)[0]==302,'new real school administrator login')
 # branch_sql_and() returns [sql, params]; concatenating it into SQL put a literal "Array" in the query
 s,raw,h=school.get('/admin/index.php?page=device_settings')
 check(s==200 and 'পেজটি লোড করতে সমস্যা হয়েছে।'.encode() not in raw and b'Live Punch' in raw,'device settings page renders live punch logs')
 sa_s,sa_raw,_=school.get('/admin/index.php?page=student_admission')
 check(sa_s==200 and 'পেজটি লোড করতে সমস্যা হয়েছে।'.encode() not in sa_raw and b'id="studentForm"' in sa_raw,'student admission page renders cleanly on fresh provisioned school')
 # Simulate legacy restored dump state (zero-date dob, NULL blood_group on VARCHAR(5), ENUM status, missing optional columns)
 legacy_stu_id=int(php(connect+"""
  $p->exec("SET SESSION sql_mode=''");
  $p->exec("ALTER TABLE students MODIFY COLUMN status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active', MODIFY COLUMN blood_group VARCHAR(5) NULL");
  $p->exec("INSERT INTO students (student_id, roll_no, name_en, dob, gender, blood_group, religion, present_address, permanent_address, father_name, mother_name, guardian_name, guardian_phone, status, branch_id) VALUES ('2601999', '99', 'Legacy Dump Student', '0000-00-00', 'Male', NULL, 'Islam', 'Rangpur', 'Rangpur', 'Legacy Father', 'Legacy Mother', 'Legacy Father', '01700000099', 'Active', 1)");
  echo (int)$p->lastInsertId();
 """))
 sa_s,sa_raw,_=school.get('/admin/index.php?page=student_admission')
 check(sa_s==200 and 'পেজটি লোড করতে সমস্যা হয়েছে।'.encode() not in sa_raw and b'id="studentForm"' in sa_raw,'student admission add page self-heals legacy zero-date and NULL blood_group schema')
 sa_s,sa_raw,_=school.get('/admin/index.php?page=student_admission&view=edit&id='+str(legacy_stu_id))
 check(sa_s==200 and 'পেজটি লোড করতে সমস্যা হয়েছে।'.encode() not in sa_raw and b'Legacy Dump Student' in sa_raw,'student admission edit page renders legacy student cleanly')
 sa_s,sa_raw,_=school.get('/admin/index.php?page=student_admission&view=view&id='+str(legacy_stu_id))
 check(sa_s==200 and 'পেজটি লোড করতে সমস্যা হয়েছে।'.encode() not in sa_raw and b'Legacy Dump Student' in sa_raw,'student admission view profile renders legacy student cleanly')
 # Verify New vs Old (Migrated) student Session Fee vs Admission Fee resolution and Current Student List filter
 sf_fixture=json.loads(php(connect+"""
  require_once 'admin/finance_due_report_common.php'; dr_ensure_tables($p);
  require_once 'config/student_schema_helpers.php'; erp_student_admission_schema_ensure($p);
  $p->exec("INSERT INTO academic_sessions (session_name, is_current_session) VALUES ('2026-SF', 0)");
  $ses26 = (int)$p->lastInsertId();
  $p->exec("INSERT INTO academic_sessions (session_name, is_current_session) VALUES ('2027-SF', 1)");
  $ses27 = (int)$p->lastInsertId();
  $p->exec("INSERT INTO academic_classes (class_name, rank, status) VALUES ('Nursery-SF', 2, 'Active')");
  $clsNur = (int)$p->lastInsertId();
  $p->exec("INSERT INTO academic_classes (class_name, rank, status) VALUES ('KG-SF', 3, 'Active')");
  $clsKg = (int)$p->lastInsertId();
  $p->exec("INSERT INTO finance_account_heads (ac_type, ac_category, parent_id, ac_code, ac_head, period_type, has_child, status) VALUES ('Academic', 'Receipts', 0, 'SF001', 'Admission fee', 'Yearly', 'No', 'Active')");
  $hidAdm = (int)$p->lastInsertId();
  $p->exec("INSERT INTO finance_account_heads (ac_type, ac_category, parent_id, ac_code, ac_head, period_type, has_child, status) VALUES ('Academic', 'Receipts', 0, 'SF003', 'Session fee', 'Yearly', 'No', 'Active')");
  $hidSes = (int)$p->lastInsertId();
  $p->exec("INSERT INTO finance_admission_fee_settings (session_id, class_id, applicability, status) VALUES ($ses27, $clsKg, 'New', 'Active')");
  $setId = (int)$p->lastInsertId();
  $p->exec("INSERT INTO finance_admission_fee_items (setting_id, ac_head_id, amount) VALUES ($setId, $hidAdm, 8500.00), ($setId, $hidSes, 3500.00)");
  $p->exec("INSERT INTO students (student_id, session_id, class_id, roll_no, name_en, dob, gender, blood_group, religion, present_address, permanent_address, father_name, mother_name, guardian_name, guardian_phone, status, is_current, branch_id) VALUES ('2602022', $ses26, $clsNur, '17', 'Md. Abdullah Al Mouin', '2020-01-01', 'Male', 'Unknown', 'Islam', 'Rangpur', 'Rangpur', 'Md. Fozley Rabbi', 'Mst. Mitu Akter', 'Md. Fozley Rabbi', '01793710972', 'Inactive', 0, 1)");
  $oldPrevId = (int)$p->lastInsertId();
  $p->exec("INSERT INTO students (student_id, session_id, class_id, roll_no, name_en, dob, gender, blood_group, religion, present_address, permanent_address, father_name, mother_name, guardian_name, guardian_phone, status, is_current, promoted_from_id, branch_id) VALUES ('2602022', $ses27, $clsKg, '17', 'Md. Abdullah Al Mouin', '2020-01-01', 'Male', 'Unknown', 'Islam', 'Rangpur', 'Rangpur', 'Md. Fozley Rabbi', 'Mst. Mitu Akter', 'Md. Fozley Rabbi', '01793710972', 'Active', 1, $oldPrevId, 1)");
  $oldCurId = (int)$p->lastInsertId();
  $p->exec("INSERT INTO students (student_id, session_id, class_id, roll_no, name_en, dob, gender, blood_group, religion, present_address, permanent_address, father_name, mother_name, guardian_name, guardian_phone, status, is_current, promoted_from_id, branch_id) VALUES ('2703001', $ses27, $clsKg, '1', 'Brand New KG Student', '2021-01-01', 'Female', 'Unknown', 'Islam', 'Rangpur', 'Rangpur', 'New Father', 'New Mother', 'New Father', '01700000101', 'Active', 1, NULL, 1)");
  $newCurId = (int)$p->lastInsertId();
  echo json_encode(['ses27'=>$ses27, 'clsKg'=>$clsKg, 'oldId'=>$oldCurId, 'newId'=>$newCurId]);
 """))
 _,old_prev,_=school.get(f"/admin/ajax/fees_dues_preview_ajax.php?all=1&student_id={sf_fixture['oldId']}&session_id={sf_fixture['ses27']}")
 old_json=json.loads(old_prev)
 check(old_json.get('p0_label')=='Session Fee' and len(old_json['by_period']['0'])==1 and float(old_json['by_period']['0'][0]['dues'])==3500.0,'migrated old student sees Session Fee (3500.00) and NOT Admission Fee (8500.00)')
 _,new_prev,_=school.get(f"/admin/ajax/fees_dues_preview_ajax.php?all=1&student_id={sf_fixture['newId']}&session_id={sf_fixture['ses27']}")
 new_json=json.loads(new_prev)
 check(new_json.get('p0_label')=='Admission Fee' and len(new_json['by_period']['0'])==1 and float(new_json['by_period']['0'][0]['dues'])==8500.0,'brand-new student sees Admission Fee (8500.00) and NOT old-student Session Fee')
 _,ffc_old,_=school.get(f"/admin/index.php?page=finance_fees_collection&session_id={sf_fixture['ses27']}&class_id={sf_fixture['clsKg']}&student_id={sf_fixture['oldId']}&periods=0&do_search=1")
 check(b'id="sfcPeriodZeroLabel">Session Fee<' in ffc_old and b'3,500.00' in ffc_old and b'8,500.00' not in ffc_old,'Student Fees Collection page shows Session Fee button and 3,500.00 payable for migrated old student')
 _,stl_new,_=school.get(f"/admin/index.php?page=current_student_list&f_session={sf_fixture['ses27']}&f_class={sf_fixture['clsKg']}&f_stu_type=New")
 _,stl_old,_=school.get(f"/admin/index.php?page=current_student_list&f_session={sf_fixture['ses27']}&f_class={sf_fixture['clsKg']}&f_stu_type=Old")
 check(b'Brand New KG Student' in stl_new and b'Md. Abdullah Al Mouin' not in stl_new,'Current Student List f_stu_type=New shows only brand-new admitted active current students')
 check(b'Md. Abdullah Al Mouin' in stl_old and b'Brand New KG Student' not in stl_old,'Current Student List f_stu_type=Old shows only migrated old active current students')
 # A device saved with "-- No Branch --" (branch_id NULL) is shared and must stay visible while a branch is selected
 school.get('/admin/index.php?page=device_settings',{'csrf_token':token(raw),'save_device':'1','id':'0','device_name':'CI Shared Device','connection_type':'local','ip_address':'10.0.0.9','port':'4370','status':'Active','branch_id':''})
 s,raw,h=school.get('/admin/index.php?page=device_settings')
 check(b'CI Shared Device' in raw,'shared no-branch device stays listed under a selected branch')
 s,raw,h=school.get('/admin/index.php?page=website_notice&view=add');csrf=token(raw)
 boundary='ERPRegression'+secrets.token_hex(6)
 fields={'csrf_token':csrf,'save_notice':'1','id':'0','title':'CI private school upload','notice_date':'2026-10-04','body':'<p>Fictional test data</p>','branch_id':'1'}
 chunks=[('--'+boundary+'\r\nContent-Disposition: form-data; name="'+k+'"\r\n\r\n'+v+'\r\n').encode() for k,v in fields.items()]
 chunks.append(('--'+boundary+'\r\nContent-Disposition: form-data; name="notice_attachment"; filename="ci.pdf"\r\nContent-Type: application/pdf\r\n\r\n%PDF-1.4\n%%EOF\r\n--'+boundary+'--\r\n').encode())
 check(school.get('/admin/index.php?page=website_notice',b''.join(chunks),{'Content-Type':'multipart/form-data; boundary='+boundary})[0] in [302,303],'real school can upload with read-only source')
 path=php(connect+"echo $p->query(\"SELECT attachment_path FROM notices WHERE title='CI private school upload' ORDER BY id DESC LIMIT 1\")->fetchColumn();").decode()
 check(path.startswith('uploads/'+code+'/') and school.get('/'+path)[0]==200,'real school upload is persistent and correctly scoped')
 subprocess.run(compose+['up','-d','--force-recreate','main'],cwd=root,check=True,capture_output=True)
 check(after_replacement(school,'/admin/index.php?page=dashboard')==200,'real school login survives container replacement')
 check(owner.get('/master/dashboard.php')[0]==200,'master login survives container replacement')
 demo=Browser(8088,'demo.schoolmng.localhost');check(demo.get('/admin/')[0]==200,'demo admin opens')
 subprocess.run(compose+['up','-d','--force-recreate','demo'],cwd=root,check=True,capture_output=True)
 check(after_replacement(demo,'/admin/index.php?page=dashboard')==200,'demo login survives container replacement within its clock hour')
 s,raw,h=demo.get('/admin/index.php?page=transport_gps_settings')
 check(demo.get('/admin/index.php?page=transport_gps_settings',{'csrf_token':token(raw),'save_gps_settings':'1','base_url':'https://gps.example.invalid','password':''})[0]==403,'GPS configuration with blank password is blocked')
 for page in ['database_reset','live_class_settings','device_settings','whatsapp_settings']:
  check(demo.get('/admin/index.php?page='+page,{'csrf_token':'unused','password':''})[0]==403,page+' write is blocked')
 s,raw,h=demo.get('/admin/index.php?page=result_bulk_pdf_export&session_id=1&class_id=1&term_id=1&part_id=1&export=1')
 check(s==200 and raw[:2]==b'PK','bulk result PDF ZIP downloads')
 with zipfile.ZipFile(io.BytesIO(raw)) as z:
  check(len(z.namelist())==48 and all(z.read(n).startswith(b'%PDF') for n in z.namelist()),'48 valid student result PDFs generated')
finally:
 for uid in uids:
  php("require 'config/master_db.php';$pdo_master->prepare('DELETE FROM user_menu_permissions WHERE user_id=?')->execute(["+str(uid)+"]);$pdo_master->prepare('DELETE FROM master_users WHERE id=?')->execute(["+str(uid)+"]);")
 if tenant_id:
  assert re.fullmatch(r'sc_citest[a-f0-9]{10}',tenant['db_name'])
  php("require 'config/provisioning.php';$p=new PDO('mysql:host=db;dbname=school_master_db','root',getenv('ERP_PROVISION_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$p->prepare('DELETE FROM tenants WHERE id=? AND school_code=?')->execute(["+str(tenant_id)+","+json.dumps(code)+"]);$p->exec('DROP DATABASE '.demo_ident("+json.dumps(tenant['db_name'])+"));$p->exec('DROP USER '.$p->quote("+json.dumps(tenant['db_user'])+").\"@'%'\");$p->prepare('DELETE FROM provision_jobs WHERE school_code=?')->execute(["+json.dumps(code)+"]);",'provisioner')
print('Production blocker regression checks completed.')
