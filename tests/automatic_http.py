"""Real TLS control/provider/native CLI automation on disposable Joomla; no public network."""
import sys
from pathlib import Path
source=Path(__file__).with_name('update_http.py').read_text(encoding='utf-8')
setup,scenario=source.split("try:\n    remote=fixture('setup'",1)
cleanup=scenario[scenario.rindex('\nfinally:\n')+len('\nfinally:\n'):]
setup=setup.replace('http.server.HTTPServer(', 'http.server.ThreadingHTTPServer(')
setup=setup.replace("        endpoint,_,query=self.path.partition('?')", """        if self.path=='/automatic-vendor.xml':
            target=vendor_target
            body=(f'<updates><update><type>plugin</type><element>nwmupdateqa</element><folder>system</folder><version>{vendor_version}</version><tags><tag>stable</tag></tags><targetplatform name="joomla" version="6[.]"/><downloads><downloadurl type="full" format="zip">https://localhost:{self.server.server_port}/automatic.zip</downloadurl></downloads><sha256>{hashlib.sha256(target.read_bytes()).hexdigest()}</sha256></update></updates>').encode()
            self.send_response(200);self.send_header('Content-Length',str(len(body)));self.end_headers();self.wfile.write(body);return
        if self.path=='/automatic.zip':
            body=vendor_target.read_bytes();self.send_response(200);self.send_header('Content-Length',str(len(body)));self.end_headers();self.wfile.write(body);return
        endpoint,_,query=self.path.partition('?')""")
exec(compile(setup,__file__,'exec'))

automatic=secrets.token_hex(32);params['automatic_token_hash']=hashlib.sha256(automatic.encode()).hexdigest()
provider_file=site/'plugins/system/nicodewebmonitor/src/Maintenance/AutomaticUpdates.php';provider_bytes=provider_file.read_bytes()
config=site/'configuration.php';config_bytes=config.read_bytes();config_mode=config.stat().st_mode
vendor_target=v2;vendor_version='1.1.0'
def offline():return re.search(rb'public \$offline = (?:true|1);',config.read_bytes()) is not None
def worker():
 p=subprocess.run([str(a.php),str(site/'administrator/components/com_nicodeconnector/cli/maintenance.php')],capture_output=True,text=True,timeout=60)
 if p.returncode:raise RuntimeError('Installed automatic CLI failed')
 return json.loads(p.stdout)
def control(action,fields=None,credential=automatic,write=False):
 data={'site_id':site_id,'action':action,**(fields or {})};url=f'https://localhost:{secure.server_port}/index.php?option=com_nicodewebmonitor&task=control'
 if write:data['confirmed']=True
 else:url+='&'+urllib.parse.urlencode(data)
 req=urllib.request.Request(url,data=json.dumps(data).encode() if write else None,headers={'Authorization':'Bearer '+credential,'Content-Type':'application/json'})
 try:r=urllib.request.urlopen(req,context=client,timeout=30)
 except urllib.error.HTTPError as e:r=e
 with r:return r.status,json.loads(r.read())
def ok(action,fields=None,write=False):
 code,result=control(action,fields,write=write);check(code==200 and result.get('ok') is True,action+' confirmed over verified TLS');return result['result']
try:
 config.chmod(0o600);changed,n=re.subn(rb'public \$offline = (?:false|true|0|1);',b'public $offline = false;',config_bytes);assert n==1;config.write_bytes(changed)
 remote=fixture('setup',package=str(v1),params=params)
 fixture('automatic_setup',feed=f'https://localhost:{secure.server_port}/automatic-vendor.xml')
 # Private test-only CA/IP injection in a disposable installed copy; restored below.
 replacement=('new SafeHttp('+json.dumps(str(a.certificate.resolve()).replace('\\','/'))+", ['127.0.0.1'], static fn()=>'127.0.0.1')").encode()
 assert b'new SafeHttp()' in provider_bytes;provider_file.write_bytes(provider_bytes.replace(b'new SafeHttp()',replacement))
 check(control('automatic_status',credential=token)[0]==401,'manual credential cannot read automatic policy')
 check(control('automatic_status',credential=inventory)[0]==401,'inventory credential cannot read automatic policy')
 worker();status=ok('automatic_status');check(status['state']=='available' and not offline(),'scheduled CLI leaves the public site online while selecting offers')
 consent=status['consent'];fields={'revision':consent['revision'],'period':status['window']['id'],'extension_id':remote['id'],'from':'1.0.0','to':'1.1.0'}
 check(control('automatic_begin',{**fields,'to':'1.2.0'},write=True)[0]==409 and not offline(),'unconfirmed vendor offer cannot reserve a local offline window')
 offers=ok('automatic_offers',{'revision':consent['revision'],'extension_id':remote['id']});check(offers['items'][0]['to']=='1.1.0','registered vendor is fetched over TLS with compatible version and checksum')
 opening=ok('automatic_begin',fields,True);op=opening['operation'];check(not offline(),'remote begin does not activate offline')
 worker();check(offline(),'local installed CLI activates the approved maintenance window')
 prepared=ok('automatic_prepare',fields,True);check(prepared['operation']==op and fixture('inspect')['version']=='1.0.0','native preparation downloads and checks the package without installing')
 check(request(op,True)[0]==409,'manual endpoint cannot execute an automatic permit even before it is queued')
 queue_fields={'revision':consent['revision'],'operation':op,'review_hash':prepared['review']['hash']}
 check(control('automatic_queue',queue_fields,credential=token,write=True)[0]==401,'automatic queue requires its own separate credential')
 count=post_effects;drop=True
 try:control('automatic_queue',queue_fields,write=True);raise AssertionError('Expected lost acknowledgement')
 except (urllib.error.URLError,ConnectionError,http.client.RemoteDisconnected):pass
 check(request(op)[1]['status']=='queued' and post_effects==count+1,'lost queue acknowledgement reconciles through a read without another POST')
 check(request(op,credential=automatic)[0]==401,'automatic credential cannot cross into the manual status endpoint')
 r=worker();check(r['operations'][0]['status']=='updated' and fixture('inspect')['version']=='1.1.0' and not offline(),'native independent CLI installs and safely restores the online site')
 check(request(op)[1]['status']=='updated' and worker()['operations']==[],'persisted success cannot repeat the installation in a second worker')
 fixture('automatic_setup');vendor_target=v3;vendor_version='1.2.0';worker();status=ok('automatic_status');consent=status['consent'];fields={'revision':consent['revision'],'period':status['window']['id'],'extension_id':remote['id'],'from':'1.1.0','to':'1.2.0'};op=ok('automatic_begin',fields,True)['operation'];worker();prepared=ok('automatic_prepare',fields,True)
 fixture('automatic_revoke');check(control('automatic_queue',{'revision':consent['revision'],'operation':op,'review_hash':prepared['review']['hash']},write=True)[0]==401,'revoked automatic credential cannot queue the prepared offer')
 check(request(op,True)[0]==409 and fixture('inspect')['version']=='1.1.0','manual scope cannot bypass revoked automatic consent')
 fixture('automatic_abort',period=fields['period']);check(request(op)[1]['status']=='cancelled' and not offline(),'local root cancels the unsent revoked operation and preserves the previous public state')
 result={'passed':len(checks),'checks':checks,'native_installer':True,'tls_verified':True};(store/'result.json').write_text(json.dumps(result,indent=2),encoding='utf-8');print(json.dumps(result))
finally:
 provider_file.write_bytes(provider_bytes);config.write_bytes(config_bytes);config.chmod(config_mode)
 exec(compile('\n'.join(line[4:] for line in cleanup.splitlines()),__file__,'exec'))
