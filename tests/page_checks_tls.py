"""Native page-check service, actual verified TLS, explicit disposable fixture only."""
import argparse,http.server,json,os,ssl,subprocess,threading
from pathlib import Path
p=argparse.ArgumentParser(description=__doc__)
for name in ['site','php','certificate','private-key','output']:p.add_argument('--'+name,type=Path,required=True)
p.add_argument('--allow-disposable-writes',action='store_true',required=True);a=p.parse_args();a.output.mkdir(exist_ok=False);repo=Path(__file__).resolve().parents[1];seen=[]
class Handler(http.server.BaseHTTPRequestHandler):
 def log_message(self,*_):pass
 def do_GET(self):
  seen.append({'path':self.path,'has_secret_header':any(self.headers.get(h) for h in ['Authorization','Cookie','X-Joomla-Token','Referer']),'revalidate':self.headers.get('Cache-Control')=='no-cache'})
  if self.path=='/redirect':
   body=b'Redirect fixture';self.send_response(302);self.send_header('Location','https://outside.example.invalid/');self.send_header('Content-Length',str(len(body)));self.end_headers();self.wfile.write(body);return
  body=('<html><body>'+('<script>Producto listo</script>' if self.path=='/hidden' else 'Producto listo PRIVATE_RESPONSE_BODY' if self.path=='/ok' else 'Missing marker')+'</body></html>').encode()
  if self.path=='/large':body=b'x'*524289
  self.send_response(503 if self.path=='/offline' else 200);self.send_header('Content-Type','text/html; charset=UTF-8');self.send_header('Content-Length',str(len(body)));self.end_headers()
  try:self.wfile.write(body)
  except (BrokenPipeError,ConnectionResetError,ssl.SSLError):pass
server=http.server.HTTPServer(('127.0.0.1',0),Handler);ctx=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);ctx.load_cert_chain(a.certificate,a.private_key);server.socket=ctx.wrap_socket(server.socket,server_side=True);thread=threading.Thread(target=server.serve_forever,daemon=True);thread.start()
def run(script,data):
 r=subprocess.run([str(a.php),str(repo/script),str(a.site.resolve()),'--allow-disposable-writes'],input=json.dumps(data),text=True,encoding='utf-8',capture_output=True,timeout=90)
 (a.output/(Path(script).stem+'.txt')).write_text(r.stdout+r.stderr,encoding='utf-8')
 if r.returncode:raise RuntimeError('Native fixture failed: '+script+'; private log saved')
 return json.loads(r.stdout)
fixture=None
try:
 fixture=run('tests/backup_roles_fixture.php',{'action':'setup','url':'https://localhost:'+str(server.server_port)})
 report=run('tests/page_checks_native.php',{**fixture,'ca':str(a.certificate.resolve())});assert seen and all(not row['has_secret_header'] for row in seen);assert set(row['path'] for row in seen)<={'/ok','/missing','/hidden','/offline','/redirect','/large'}
 report['passed']+=2;report['checks']+=['TLS requests never contain credentials, cookies or referrers','only declared same-origin fixture paths receive GET requests']
 assert all(row['revalidate'] for row in seen);report['passed']+=1;report['checks'].append('post-install requests ask caches to revalidate instead of silently reusing a snapshot')
 assert len(seen)==11;report['passed']+=1;report['checks'].append('the production constructor produces no HTTP request to the private fixture address')
 (a.output/'result.json').write_text(json.dumps(report,indent=2),encoding='utf-8');print(json.dumps(report))
finally:
 if fixture:run('tests/backup_roles_fixture.php',{'action':'cleanup',**fixture})
 server.shutdown();server.server_close();thread.join(timeout=5)
