"""Native scoped endpoint and real TLS download from the enrolled Central origin; no installation."""
import argparse,hashlib,http.server,json,re,secrets,ssl,subprocess,threading,uuid,zipfile
from pathlib import Path
p=argparse.ArgumentParser(description=__doc__)
for name in ['site','php','certificate','private-key','output']:p.add_argument('--'+name,type=Path,required=True)
p.add_argument('--allow-disposable-writes',action='store_true',required=True);a=p.parse_args();a.output.mkdir(exist_ok=False);repo=Path(__file__).resolve().parents[1];checks=[];seen=[];token=secrets.token_hex(32);download_token=secrets.token_hex(32)
def check(ok,label):
 if not ok:raise AssertionError(label)
 checks.append(label)
package=a.output/'fixture.zip'
with zipfile.ZipFile(package,'x') as z:
 z.writestr('nwmdeployqaremote.xml','<extension type="plugin" group="system"><name>Remote deployment fixture</name><version>1.0.0</version><files><filename plugin="nwmdeployqaremote">nwmdeployqaremote.php</filename></files></extension>');z.writestr('nwmdeployqaremote.php',"<?php defined('_JEXEC') or die;")
data=package.read_bytes();digest=hashlib.sha256(data).hexdigest();redirect=False;wrong_bytes=False
class Handler(http.server.BaseHTTPRequestHandler):
 def log_message(self,*_):pass
 def do_GET(self):
  seen.append({'path':self.path,'authorised':self.headers.get('Authorization')=='Bearer '+download_token})
  if self.headers.get('Authorization')!='Bearer '+download_token:self.send_error(403);return
  if redirect:self.send_response(302);self.send_header('Location','https://outside.example.invalid/package.zip');self.end_headers();return
  body=data+b'corrupted' if wrong_bytes else data;self.send_response(200);self.send_header('Content-Length',str(len(body)));self.end_headers();self.wfile.write(body)
server=http.server.HTTPServer(('127.0.0.1',0),Handler);context=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);context.load_cert_chain(a.certificate,a.private_key);server.socket=context.wrap_socket(server.socket,server_side=True);thread=threading.Thread(target=server.serve_forever,daemon=True);thread.start();base='https://localhost:'+str(server.server_port)
def fixture(action,**fields):
 run=subprocess.run([str(a.php),str(repo/'tests/deployment_fixture.php'),str(a.site.resolve()),'--allow-disposable-writes'],input=json.dumps({'action':action,**fields}),text=True,capture_output=True,timeout=60)
 if run.returncode:(a.output/'failure.txt').write_text(run.stdout+run.stderr,encoding='utf-8');raise RuntimeError('Native fixture failed; private log saved')
 return json.loads(run.stdout)
profile={'joomla_min':'6.0.0','joomla_max':'6.3.0','php_min':'8.3.0','php_max':'8.6.0','mysql_min':'8.0.13','mariadb_min':'10.4.0','php_extensions':[],'dependencies':[],'conflicts':[],'evidence':'https://vendor.example.invalid/compatibility'}
op='deploy-'+uuid.uuid4().hex;lease=secrets.token_hex(16);fields={'operation':op,'url':base+'/index.php?option=com_nicodewebmonitor&task=deployment.artifact&lease='+lease,'download_token':download_token,'sha256':digest,'profile':profile}
def request(command='deploy_prepare',payload=fields,**options):return fixture('control',central=base,ca=str(a.certificate.resolve()),token=options.pop('token',token),command=command,fields=payload,**options)
config=a.site/'configuration.php';original=config.read_bytes();mode=config.stat().st_mode;old=None;store=a.output.resolve()/'private';store.mkdir()
try:
 config.chmod(0o600);changed,n=re.subn(rb'public \$offline = (?:false|true|0|1);',b'public $offline = true;',original);assert n==1;config.write_bytes(changed)
 old=fixture('setup',storage=str(store),deployment_token=token)
 check(request(token='0'*64)[0]==401 and not seen,'inventory or unrelated credential cannot request code distribution')
 check(request(https='off')[0]==403 and not seen,'HTTP cannot authenticate deployment')
 check(request(confirmed=False)[0]==400 and not seen,'preparation requires an explicit confirmed request')
 check(request(payload={**fields,'path':'/arbitrary'})[0]==400 and not seen,'arbitrary filesystem fields rejected')
 check(request(payload={**fields,'url':'https://outside.example.invalid/index.php?option=com_nicodewebmonitor&task=deployment.artifact&lease='+lease})[0]==409 and not seen,'unrelated HTTPS origin cannot supply executable bytes')
 redirect=True;check(request()[0]==409 and len(seen)==1,'artifact redirects are not followed');redirect=False
 wrong_bytes=True;check(request()[0]==409,'wrong archive bytes fail integrity before inspection');wrong_bytes=False
 check(fixture('status',operation=op)['status']=='unknown' and fixture('inspect')==[],'failed downloads have no installation or preparation receipt')
 result=request();check(result[0]==200 and result[1]['result']['status']=='prepared','authorised endpoint prepares exact package through real verified TLS')
 receipt=result[1]['result'];before=len(seen);check(request()[0]==200 and len(seen)==before,'same preparation is idempotent and does not redownload')
 check(request('deploy_queue',{'operation':op,'review_hash':'0'*64})[0]==409 and not (store/'gate/owner.json').exists(),'changed approval hash cannot reserve maintenance')
 check(request('deploy_queue',{'operation':op,'review_hash':receipt['review_hash']})[1]['result']['status']=='queued','scoped confirmed endpoint queues the exact reviewed plan')
 queued=store/'deployments'/op/'queued.json';reserved=queued.read_bytes();check(request('deploy_queue',{'operation':op,'review_hash':receipt['review_hash']})[0]==200 and queued.read_bytes()==reserved,'lost acknowledgement may read or resend the same queue without another reservation')
 check(request('deploy_status',{'operation':op},method='GET')[1]['result']['status']=='queued','read request reconciles durable remote queue')
 check(request('deploy_cancel',{'operation':op,'review_hash':receipt['review_hash']})[1]['result']['status']=='cancelled' and not (store/'gate/owner.json').exists(),'confirmed cancellation releases an unstarted remote queue')
 check(fixture('inspect')==[],'TLS preparation and queue confirmation never execute installer in web path')
 report={'passed':len(checks),'checks':checks,'tls_verified':True,'native_endpoint':True,'native_installer_executed':False};(a.output/'result.json').write_text(json.dumps(report,indent=2),encoding='utf-8');print(json.dumps(report))
finally:
 if old:fixture('cleanup',old=old['old'])
 config.chmod(0o600);config.write_bytes(original);config.chmod(mode);server.shutdown();server.server_close();thread.join(timeout=5)
