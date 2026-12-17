"""Real TLS, PHP SafeHttp and closed transfer endpoint; isolated synthetic bytes, no Joomla data."""
import argparse,base64,hashlib,http.server,json,os,pathlib,shutil,ssl,subprocess,tempfile,threading,urllib.error,urllib.parse,urllib.request

p=argparse.ArgumentParser(description=__doc__)
for name in ['php','certificate','private-key']:p.add_argument('--'+name,type=pathlib.Path,required=True)
a=p.parse_args();script=pathlib.Path(__file__).with_name('clone_transfer_http_fixture.php').resolve();root=pathlib.Path(tempfile.mkdtemp(prefix='nwm-clone-transfer-http-')).resolve();(root/'.fixture').write_text('disposable');checks=[];requests=[]
def php(action,payload=None):
 r=subprocess.run([str(a.php),str(script),action,str(root)],input=json.dumps(payload or {}),capture_output=True,text=True,encoding='utf-8',timeout=30,creationflags=subprocess.CREATE_NO_WINDOW if os.name=='nt' else 0)
 try:return json.loads(r.stdout)
 except ValueError:raise RuntimeError('Private TLS fixture bridge failed') from None
def check(ok,label):
 if not ok:raise AssertionError(label)
 checks.append(label)
class Handler(http.server.BaseHTTPRequestHandler):
 def log_message(self,*args):pass
 def do_GET(self):
  parsed=urllib.parse.urlsplit(self.path);requests.append(parsed.path)
  if parsed.path.startswith('/redirect/'):
   self.send_response(302);self.send_header('Location','/index.php');self.send_header('Content-Length','0');self.end_headers();return
  query={k:v[0] if len(v)==1 else v for k,v in urllib.parse.parse_qs(parsed.query,keep_blank_values=True).items()};result=php('serve',{'server':{'HTTPS':'on','REQUEST_METHOD':'GET','HTTP_AUTHORIZATION':self.headers.get('Authorization','')},'query':query,'body':''})
  if not isinstance(result,list):self.send_error(500);return
  body=json.dumps(result[1]).encode();self.send_response(result[0]);self.send_header('Content-Type','application/json');self.send_header('Cache-Control','no-store, private');self.send_header('Content-Length',str(len(body)));self.end_headers();self.wfile.write(body)
server=None
try:
 state=php('prepare');server=http.server.ThreadingHTTPServer(('127.0.0.1',0),Handler);ctx=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);ctx.load_cert_chain(a.certificate,a.private_key);server.socket=ctx.wrap_socket(server.socket,server_side=True);threading.Thread(target=server.serve_forever,daemon=True).start();base=f'https://localhost:{server.server_port}'
 common={'url':base,'site':state['site'],'operation':state['operation'],'ca':str(a.certificate.resolve())}
 reply=php('client',dict(common,action='attest',token=state['attest']));check(reply.get('ok') and reply['result']['public']==state['public'] and reply['result']['nonce']==state['nonce'],'direct verified HTTPS attestation returns the receiver public key and nonce')
 check('keypair' not in reply['result'] and 'key' not in reply['result'],'attestation response contains no receiver private key')
 before=len(requests);reply=php('client',dict(common,action='attest',token=state['attest'],trusted=False));check(not reply.get('ok') and reply['error']=='tls_verification_failed','an untrusted TLS certificate cannot attest a receiver');check(len(requests)==before,'TLS rejection happens before the application endpoint')
 before=len(requests);reply=php('client',dict(common,action='attest',token=state['attest'],allow_loopback=False));check(not reply.get('ok') and reply['error']=='public_address_required' and len(requests)==before,'private DNS destinations are rejected without the explicit test-only allowance')
 reply=php('client',dict(common,url=base+'/redirect',action='attest',token=state['attest']));check(not reply.get('ok') and reply['error']=='redirect_rejected','redirects cannot move a lease to another endpoint: '+str(reply.get('error')))
 reply=php('client',dict(common,site='another-site',action='attest',token=state['attest']));check(not reply.get('ok'),'another site identity cannot use the attestation lease')
 reply=php('client',dict(common,action='chunk',token=state['attest'],index=0));check(not reply.get('ok'),'public-attestation lease cannot download ciphertext')
 received=root/'receiver/received'
 with received.open('xb') as output:
  for index in range((state['bytes']+262143)//262144):
   reply=php('client',dict(common,action='chunk',token=state['download'],index=index));check(reply.get('ok') and reply['result']['index']==index,'authenticated HTTPS ciphertext chunk '+str(index));value=reply['result'];data=base64.b64decode(value['data'],validate=True);check(hashlib.sha256(data).hexdigest()==value['sha256'] and value['binding']==state['binding'],'chunk digest and exact operation binding '+str(index));output.write(data)
 check(hashlib.sha256(received.read_bytes()).hexdigest()==state['sha256'],'received ciphertext has the approved full transfer digest');check(php('decrypt').get('ok'),'receiver decrypts the exact synthetic bytes obtained through real HTTPS')
 print(json.dumps({'passed':len(checks),'checks':checks},indent=2))
finally:
 if server:server.shutdown();server.server_close()
 # Only this newly created, resolved and explicitly marked synthetic fixture is eligible.
 expected=pathlib.Path(tempfile.gettempdir()).resolve();assert root.parent==expected and root.name.startswith('nwm-clone-transfer-http-') and (root/'.fixture').is_file();shutil.rmtree(root)
