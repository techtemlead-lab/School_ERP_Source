import urllib.request,urllib.parse,http.cookiejar,re,json,pathlib
root=pathlib.Path(__file__).resolve().parents[1]
jar=http.cookiejar.CookieJar()
opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPCookieProcessor(jar))
def get(path):
 req=urllib.request.Request('http://127.0.0.1:8087'+path,headers={'Host':'schoolmng.localhost:8087'})
 with opener.open(req) as response:return response.read().decode(),response.headers
bn,headers=get('/?lang=bn')
assert '<html lang="bn">' in bn and 'কম কাগজপত্র।' in bn and 'বেশি অগ্রগতি।' in bn
assert 'Less paperwork.' not in bn and 'Student lifecycle' not in bn
assert 'private, no-store' in headers['Cache-Control']
assert any(c.name=='erp_public_lang' and c.value=='bn' for c in jar)
guide,_=get('/demo/?plan=Standard')
assert '<html lang="bn">' in guide and 'ব্যক্তিগত ডেমো চান?' in guide
assert '<option value="Standard" selected>স্ট্যান্ডার্ড</option>' in guide
for path,phrase in [('/privacy.php','গোপনীয়তা'),('/policy.php','দর্শকদের আলাদা ডেমো'),('/terms.php','দায়িত্বশীলভাবে ERP পরীক্ষা করুন')]:
 html,_=get(path);assert '<html lang="bn">' in html and phrase in html
en,_=get('/?lang=en');assert '<html lang="en">' in en and 'Less paperwork.' in en
assert len(re.findall(r'data-colour-theme="[^"]+"',en))==14
select=re.search(r'<select id="background-theme">(.*?)</select>',en,re.S)[1]
assert len(re.findall('<option ',select))==14
assert all('value="'+mode+'"' in en for mode in ['day','night','system'])
assert len(json.loads((root/'landing/bn.json').read_text(encoding='utf-8')))>200
print('PASS server-rendered Bangla/English, persistent language, translated guide/policies, stable form values, 14 themes, 14 backgrounds and 3 appearance modes')

for cycle,amounts in [('monthly',['1,500','3,000','5,000']),('quarterly',['4,500','9,000','15,000']),('yearly',['15,000','30,000','50,000'])]:
 html,_=get('/?lang=en&billing='+cycle)
 assert all('৳'+amount in html for amount in amounts)
 assert 'Initial connection fee' in html and 'active students included' in html
 bn,_=get('/?lang=bn&billing='+cycle);assert 'Initial connection fee' not in bn and 'প্রাথমিক সংযোগ ফি' in bn
html,_=get('/demo/?lang=en&plan=Standard&billing=quarterly')
assert '<option value="quarterly" selected>Quarterly</option>' in html
print('PASS shared pricing, student allowances, all billing periods and translated setup fees')

# Multi-page routes, navigation consistency, internal link crawl & host isolation
import html.parser,urllib.error

class NoRedirect(urllib.request.HTTPRedirectHandler):
 def redirect_request(self,*a,**k):return None

class LinkCollector(html.parser.HTMLParser):
 def __init__(self):
  super().__init__()
  self.hrefs=[]
  self.in_nav=False
  self.nav_links=[]
  self.brand_attrs=None
 def handle_starttag(self,tag,attrs):
  d=dict(attrs)
  if tag=='nav' and d.get('id')=='site-nav-panel':
   self.in_nav=True
  if tag=='a':
   href=d.get('href','')
   self.hrefs.append(href)
   if self.in_nav:
    self.nav_links.append(d)
   if 'brand' in d.get('class','').split() and self.brand_attrs is None:
    self.brand_attrs=d
 def handle_endtag(self,tag):
  if tag=='nav' and self.in_nav:
   self.in_nav=False

def fetch_raw(port,host,path):
 op=urllib.request.build_opener(urllib.request.ProxyHandler({}),NoRedirect())
 req=urllib.request.Request(f'http://127.0.0.1:{port}{path}',headers={'Host':host})
 try:
  r=op.open(req,timeout=15)
  return r.code,r.headers,r.read().decode('utf-8',errors='replace')
 except urllib.error.HTTPError as e:
  return e.code,e.headers,e.read().decode('utf-8',errors='replace')

public_routes=['/','/index.php','/features','/plans','/why-us','/download','/contact','/demo/','/privacy.php','/policy.php','/terms.php']
nav_routes=['/features','/plans','/why-us','/download','/demo/','/contact']
crawled_targets=set()

for lang in ('en','bn'):
 for route in public_routes:
  sep='&' if '?' in route else '?'
  code,_,body=fetch_raw(8087,'schoolmng.localhost:8087',f'{route}{sep}lang={lang}')
  assert code==200,(lang,route,code)
  assert f'<html lang="{lang}">' in body,(lang,route)
  parser=LinkCollector()
  parser.feed(body)
  nav_hrefs={a.get('href') for a in parser.nav_links}
  for expected_nav in nav_routes:
   assert expected_nav in nav_hrefs,(lang,route,'missing nav',expected_nav)
  assert '/demo/#request' in nav_hrefs,(lang,route,'missing nav CTA')
  if route in ('/','/index.php'):
   assert parser.brand_attrs and parser.brand_attrs.get('aria-current')=='page',(lang,route,'brand aria-current missing')
  elif route in nav_routes:
   active=[a for a in parser.nav_links if a.get('href')==route]
   assert len(active)==1 and active[0].get('aria-current')=='page',(lang,route,'active nav aria-current missing')
  for href in parser.hrefs:
   base=href.split('#',1)[0]
   if not base or base.startswith(('mailto:','tel:','javascript:')):
    continue
   parsed=urllib.parse.urlparse(base)
   if parsed.scheme in ('http','https'):
    if parsed.netloc not in ('schoolmng.localhost:8087','schoolmng.localhost'):
     continue
    target=(parsed.path or '/')+(f'?{parsed.query}' if parsed.query else '')
   else:
    target=base
   if target.startswith('/downloads/'):
    continue
   crawled_targets.add(target)

assert '/master/' in crawled_targets or any(t.startswith('/master/') for t in crawled_targets)
for target in sorted(crawled_targets):
 code,_,_=fetch_raw(8087,'schoolmng.localhost:8087',target)
 if target.startswith('/master/'):
  assert code in (200,302),(target,code)
 else:
  assert code==200,(target,code)

print(f'PASS multi-page routes in en/bn and {len(crawled_targets)} internal crawled links return valid responses')

for blocked in ('/landing/','/landing/home.php'):
 code,_,_=fetch_raw(8087,'schoolmng.localhost:8087',blocked)
 assert code==403,(blocked,code)

code404,_,_=fetch_raw(8087,'schoolmng.localhost:8087','/no-such-landing-page')
assert code404==404,code404

demo_code,demo_headers,_=fetch_raw(8088,'demo.schoolmng.localhost:8088','/demo/')
assert demo_code==302 and 'schoolmng.localhost:8087/demo/' in (demo_headers.get('Location') or ''),(demo_code,demo_headers.get('Location'))

for non_primary_path in ('/features','//features','/plans','/why-us','/download','/contact','/privacy.php','/policy.php','/terms.php'):
 code,_,_=fetch_raw(8088,'demo.schoolmng.localhost:8088',non_primary_path)
 assert code==404,(non_primary_path,code)

print('PASS /landing/* 403 block, unknown route 404, and demo-host isolation checks')
