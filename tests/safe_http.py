"""TLS/pinning/redirect/body limits for the shared provider, probe and webhook client."""
import argparse
import http.server
import json
from pathlib import Path
import ssl
import subprocess
import tempfile
import threading
import time

parser=argparse.ArgumentParser(description=__doc__)
parser.add_argument('--certificate',type=Path,required=True)
parser.add_argument('--private-key',type=Path,required=True)
args=parser.parse_args();seen=[];checks=[];other_port=None

class Handler(http.server.BaseHTTPRequestHandler):
    def log_message(self,*_):pass
    def handle(self):
        try:super().handle()
        except (ConnectionResetError,ssl.SSLError):pass
    def do_GET(self):
        seen.append((self.server.server_port,self.path,self.headers.get('Authorization'),self.headers.get('X-Joomla-Token')))
        status=200;body=b'ok';headers={}
        if self.path=='/same':status=302;headers['Location']='/final'
        if self.path=='/other':status=302;headers['Location']=f'https://localhost:{other_port}/final'
        if self.path=='/private':status=302;headers['Location']='https://169.254.169.254/latest/meta-data/'
        if self.path=='/loop':status=302;headers['Location']='/loop'
        if self.path=='/large':body=b'x'*32768
        if self.path=='/slow':time.sleep(.4)
        self.send_response(status)
        for key,value in headers.items():self.send_header(key,value)
        self.send_header('Content-Length',str(len(body)));self.end_headers()
        try:
            if self.command!='HEAD':self.wfile.write(body)
        except (BrokenPipeError,ConnectionResetError,ssl.SSLError):pass
    do_POST=do_GET
    do_HEAD=do_GET

def server():
    s=http.server.ThreadingHTTPServer(('127.0.0.1',0),Handler)
    context=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);context.load_cert_chain(args.certificate,args.private_key)
    s.socket=context.wrap_socket(s.socket,server_side=True)
    threading.Thread(target=s.serve_forever,daemon=True).start();return s

primary=server();other=server();other_port=other.server_port;base=f'https://localhost:{primary.server_port}'
def run(path,**values):
    data={'url':base+path,'ca':str(args.certificate.resolve()),**values}
    p=subprocess.run(['php',str(Path(__file__).with_suffix('.php'))],input=json.dumps(data),text=True,capture_output=True,timeout=10)
    assert not p.returncode,p.stderr
    return json.loads(p.stdout)
def check(ok,label):
    assert ok,label
    checks.append(label)
try:
    r=run('/final');check(r['ok'] and r['status']==200 and r['tls_expiry_known'],'pinned TLS verifies hostname and exposes certificate expiry')
    check(run('/final',ca=None)['error']=='tls_verification_failed','untrusted certificate fails closed')
    check(run('/final',allow_private=[])['error']=='public_address_required','private DNS destinations are forbidden outside explicit fixture injection')
    check(run('/final',headers={'Host':'evil.invalid'})['error']=='invalid_header','caller cannot replace Host')
    check(run('/large',max_bytes=1024)['error']=='response_too_large','body limit aborts the transfer')
    check(run('/slow',timeout=100)['error']=='timeout','timeout aborts slow response')
    check(run('/final',timeout=120000)['error']=='invalid_limits','existing transports retain their default thirty-second ceiling')
    check(run('/final',timeout=120000,ceiling=120000)['ok'],'trusted CLI audit client can use the bounded two-minute ceiling with verified TLS')
    check(run('/final',timeout=120001,ceiling=120000)['error']=='invalid_limits','audit client cannot exceed its two-minute ceiling')
    check(run('/final',ceiling=300000)['error']=='invalid_limits','arbitrary timeout ceilings are rejected')
    headers={'Authorization':'Bearer synthetic-only','X-Joomla-Token':'synthetic-only'}
    check(run('/same',redirects=1,headers=headers)['ok'] and seen[-1][2]=='Bearer synthetic-only','same-origin redirect preserves required credentials')
    check(run('/other',redirects=1,headers=headers)['ok'] and seen[-1][2:] == (None,None),'cross-origin redirect strips both credential headers')
    check(not run('/private',redirects=1)['ok'],'redirect to metadata address is rejected')
    check(run('/loop',redirects=1)['error']=='redirect_rejected','redirect chain has a strict limit')
    before=len(seen);check(run('/same',method='POST',redirects=3)['error']=='redirect_rejected' and len(seen)==before+1,'POST is never redirected or replayed')
    check(run('/final',method='HEAD')['body']=='','HEAD performs no body download')
    with tempfile.TemporaryDirectory(prefix='nwm-http-') as tmp:
        path=Path(tmp)/'download.zip';check(run('/final',sink=str(path))['ok'] and path.read_bytes()==b'ok','download uses a new file')
        check(not run('/final',sink=str(path))['ok'] and path.read_bytes()==b'ok','download never overwrites or deletes an existing file')
        path.unlink();check(not run('/large',sink=str(path),max_bytes=1024)['ok'] and not path.exists(),'aborted download removes only its owned partial file')
    print(json.dumps({'passed':len(checks),'checks':checks}))
finally:
    primary.shutdown();primary.server_close();other.shutdown();other.server_close()
