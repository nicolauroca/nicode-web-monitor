"""Verified TLS/CGI integrity protocol with synthetic reference and actual installed scan CLI."""
import sys
from pathlib import Path
source=Path(__file__).with_name('update_http.py').read_text(encoding='utf-8');setup,scenario=source.split("try:\n    remote=fixture('setup'",1);cleanup=scenario[scenario.rindex('\nfinally:\n')+len('\nfinally:\n'):];exec(compile(setup,__file__,'exec'))
integrity=secrets.token_hex(32);params['integrity_token_hash']=hashlib.sha256(integrity.encode()).hexdigest()
def control(action,op,credential=integrity,write=False,extra=None):
 data={'site_id':site_id,'action':action,'operation':op,**(extra or {})};url=f'https://localhost:{secure.server_port}/index.php?option=com_nicodewebmonitor&task=control'
 if write:data['confirmed']=True
 else:url+='&'+urllib.parse.urlencode(data)
 req=urllib.request.Request(url,data=json.dumps(data).encode() if write else None,headers={'Authorization':'Bearer '+credential,'Content-Type':'application/json'})
 try:r=urllib.request.urlopen(req,context=client,timeout=30)
 except urllib.error.HTTPError as e:r=e
 with r:return r.status,json.loads(r.read())
def worker():
 p=subprocess.run([str(a.php),str(site/'administrator/components/com_nicodeconnector/cli/maintenance.php')],capture_output=True,text=True,timeout=60)
 if p.returncode:raise RuntimeError('Installed integrity CLI failed')
 return json.loads(p.stdout)
try:
 remote=fixture('setup',package=str(v1),params=params);fixture('integrity_setup');op='integrity-'+secrets.token_hex(16)
 for credential in [inventory,token,backup]:check(control('integrity_start',op,credential,True)[0]==401,'other scope cannot request core reads')
 check(control('integrity_start',op,write=True,extra={'path':'configuration.php'})[0]==400,'no arbitrary path field accepted over TLS')
 check(control('integrity_start',op)[0]==405,'GET cannot queue a scan')
 count=post_effects;drop=True
 try:control('integrity_start',op,write=True);raise AssertionError('Expected lost acknowledgement')
 except (urllib.error.URLError,ConnectionError,http.client.RemoteDisconnected):pass
 code,r=control('integrity_status',op);check(code==200 and r['result']['status']=='queued' and post_effects==count+1,'lost scan acknowledgement reconciles by authenticated read without another POST')
 check(request(op,credential=integrity)[0]==401,'integrity credential cannot use manual update endpoint')
 worker();worker();code,r=control('integrity_status',op);check(code==200 and r['result']['status']=='complete' and r['result']['checked']==4,'independent CLI and TLS read confirm exact synthetic reference coverage')
 check(str(store) not in json.dumps(r) and integrity not in json.dumps(r),'TLS receipt has no local paths or credential')
 op2='integrity-'+secrets.token_hex(16);check(control('integrity_start',op2,write=True)[0]==200,'next scan requires another explicit POST');code,r=control('integrity_cancel',op2,write=True);check(code==200 and r['result']['status']=='cancelled','queued observation can be cancelled over its independent channel')
 check(worker()['integrity']['status']=='cancelled','cancelled scan is never resumed by CLI')
 fixture('configure',params=dict(params,integrity_token_hash=''));check(control('integrity_status',op2)[0]==401,'local revocation immediately denies remote reads')
 result={'passed':len(checks),'checks':checks,'tls_verified':True,'synthetic_reference':True,'actual_installed_cli':True};(store/'result.json').write_text(json.dumps(result,indent=2),encoding='utf-8');print(json.dumps(result))
finally:exec(compile('\n'.join(line[4:] for line in cleanup.splitlines()),__file__,'exec'))
