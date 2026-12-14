"""Actual verified TLS/CGI lifecycle protocol and installed native CLI on a disposable Joomla."""
import sys
from pathlib import Path
source=Path(__file__).with_name('update_http.py').read_text(encoding='utf-8');setup,scenario=source.split("try:\n    remote=fixture('setup'",1);cleanup=scenario[scenario.rindex('\nfinally:\n')+len('\nfinally:\n'):];exec(compile(setup,__file__,'exec'))
lifecycle=secrets.token_hex(32);params['lifecycle_token_hash']=hashlib.sha256(lifecycle.encode()).hexdigest();config=site/'configuration.php';original_config=config.read_bytes();mode=config.stat().st_mode
def control(action,fields=None,credential=lifecycle,write=False):
 data={'site_id':site_id,'action':action,**(fields or {})};url=f'https://localhost:{secure.server_port}/index.php?option=com_nicodewebmonitor&task=control'
 if write:data['confirmed']=True
 else:url+='&'+urllib.parse.urlencode(data)
 req=urllib.request.Request(url,data=json.dumps(data).encode() if write else None,headers={'Authorization':'Bearer '+credential,'Content-Type':'application/json'})
 try:r=urllib.request.urlopen(req,context=client,timeout=30)
 except urllib.error.HTTPError as e:r=e
 with r:return r.status,json.loads(r.read())
def ok(action,fields=None,write=False):
 code,result=control(action,fields,write=write);check(code==200 and result.get('ok') is True,action+' confirmed over verified TLS');return result['result']
def worker():
 p=subprocess.run([str(a.php),str(site/'administrator/components/com_nicodeconnector/cli/maintenance.php')],capture_output=True,text=True,timeout=60)
 if p.returncode:raise RuntimeError('Installed lifecycle CLI failed')
 return json.loads(p.stdout)
try:
 config.chmod(0o600);changed,n=re.subn(rb'public \$offline = (?:false|true|0|1);',b'public $offline = true;',original_config);assert n==1;config.write_bytes(changed)
 remote=fixture('setup',package=str(v1),params=params);fixture('lifecycle_setup')
 for credential in [inventory,token,backup]:check(control('lifecycle_catalog',credential=credential)[0]==401,'other access scope cannot read lifecycle catalog')
 catalog=ok('lifecycle_catalog');check(catalog['items'][0]['id']==remote['id'] and 'disable' not in catalog['items'][0]['actions'],'catalog reports only actual locally authorized changes')
 op='lifecycle-'+secrets.token_hex(16);r=ok('lifecycle_prepare',{'operation':op,'extension_id':remote['id'],'intent':'enable'},True);check(fixture('inspect')['enabled']==0 and r['status']=='prepared','TLS preparation has no native state effects')
 check(control('lifecycle_queue',{'operation':op,'review_hash':'0'*64},write=True)[0]==409,'different reviewed lifecycle hash is rejected before queue')
 count=post_effects;drop=True
 try:control('lifecycle_queue',{'operation':op,'review_hash':r['review_hash']},write=True);raise AssertionError('Expected lost acknowledgement')
 except (urllib.error.URLError,ConnectionError,http.client.RemoteDisconnected):pass
 state=ok('lifecycle_status',{'operation':op});check(state['status']=='queued' and post_effects==count+1,'lost queue acknowledgement reconciles by TLS read without another POST')
 check(request(op,credential=lifecycle)[0]==401,'lifecycle credential cannot access the manual update endpoint')
 check(worker()['operations'][0]['status']=='verifying' and fixture('inspect')['enabled']==1,'real installed CLI enables via Joomla native state model')
 check(worker()['operations'][0]['status']=='complete' and ok('lifecycle_status',{'operation':op})['status']=='complete','fresh CLI and authenticated TLS read confirm success')
 check(worker()['operations']==[],'verified lifecycle operation never repeats native effects')
 op='lifecycle-'+secrets.token_hex(16);r=ok('lifecycle_prepare',{'operation':op,'extension_id':remote['id'],'intent':'uninstall'},True);ok('lifecycle_queue',{'operation':op,'review_hash':r['review_hash']},True);fixture('lifecycle_revoke');check(control('lifecycle_status',{'operation':op})[0]==401,'revoking the separate lifecycle scope denies further remote reads')
 check(worker()['operations'][0]['status']=='review_required' and fixture('inspect')['enabled']==1,'revocation blocks a queued destructive action before native effects')
 fixture('lifecycle_cancel',operation=op,review_hash=r['review_hash']);check(worker()['operations']==[] and fixture('inspect')['enabled']==1,'local root cancels the unsent revoked operation without restoring remote authority')
 result={'passed':len(checks),'checks':checks,'tls_verified':True,'native_state_model':True,'installed_cli':True};(store/'result.json').write_text(json.dumps(result,indent=2),encoding='utf-8');print(json.dumps(result))
finally:
 config.write_bytes(original_config);config.chmod(mode);exec(compile('\n'.join(line[4:] for line in cleanup.splitlines()),__file__,'exec'))
