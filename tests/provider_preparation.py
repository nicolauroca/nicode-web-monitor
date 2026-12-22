"""Disposable Joomla provider feeds, real TLS download and native preparation, no update effects."""
import argparse,hashlib,http.server,json,os,ssl,subprocess,threading,time,zipfile
from pathlib import Path
p=argparse.ArgumentParser(description=__doc__)
for name in ['site','php','certificate','private-key','core-package','output']:p.add_argument('--'+name,type=Path,required=True)
p.add_argument('--allow-disposable-writes',action='store_true',required=True)
p.add_argument('--core-version',default='6.2.1')
a=p.parse_args();a.output.mkdir(exist_ok=False);repo=Path(__file__).resolve().parents[1]
blocked_core_version='6.0.0' if a.core_version.startswith('5.4.') else '7.0.0'
def archive(version):
    file=a.output/f'fixture-{version}.zip'
    with zipfile.ZipFile(file,'x') as z:
        z.writestr('nwmupdateqa.xml',f'<extension type="plugin" group="system" method="upgrade"><name>nwmupdateqa</name><version>{version}</version><files><filename plugin="nwmupdateqa">nwmupdateqa.php</filename><filename>version.txt</filename></files></extension>')
        z.writestr('nwmupdateqa.php',"<?php defined('_JEXEC') or die;")
        z.writestr('version.txt',version)
    return file.resolve()
one=archive('1.0.0');two=archive('1.1.0');old=None
def fixture(data):
    r=subprocess.run([str(a.php),'tests/update_fixture.php',str(a.site.resolve()),'--allow-disposable-writes'],input=json.dumps(data),capture_output=True,text=True,timeout=60)
    if r.returncode:raise RuntimeError('Disposable extension setup/cleanup failed')
    return json.loads(r.stdout)
class Handler(http.server.BaseHTTPRequestHandler):
    def log_message(self,*_):pass
    def do_GET(self):
        if self.path=='/slow.xml':time.sleep(1.2)
        if self.path in ['/core.xml','/core-major.xml','/extension.xml','/slow.xml']:
            core=self.path in ['/core.xml','/core-major.xml'];file=a.core_package if core else two
            version=blocked_core_version if self.path=='/core-major.xml' else (a.core_version if core else '1.1.0')
            body=(f'<updates><update><type>{"file" if core else "plugin"}</type><element>{"joomla" if core else "nwmupdateqa"}</element>'
                  f'{"" if core else "<folder>system</folder>"}<version>{version}</version><tags><tag>stable</tag></tags><targetplatform name="joomla" version="(?:5\\.4|6)\\."/>'
                  f'<downloads><downloadurl type="full" format="zip">{base}/{"core.zip" if core else "extension.zip"}</downloadurl></downloads><sha256>{hashlib.sha256(file.read_bytes()).hexdigest()}</sha256></update></updates>').encode()
        elif self.path=='/core.zip':body=a.core_package.read_bytes()
        elif self.path=='/extension.zip':body=two.read_bytes()
        else:self.send_error(404);return
        try:self.send_response(200);self.send_header('Content-Length',str(len(body)));self.end_headers();self.wfile.write(body)
        except (BrokenPipeError,ConnectionResetError,ssl.SSLEOFError):pass
server=http.server.HTTPServer(('127.0.0.1',0),Handler);ctx=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);ctx.load_cert_chain(a.certificate,a.private_key);server.socket=ctx.wrap_socket(server.socket,server_side=True)
base='https://localhost:'+str(server.server_port);thread=threading.Thread(target=server.serve_forever,daemon=True);thread.start()
try:
    old=fixture({'action':'setup','package':str(one),'params':{}})
    store=a.output.resolve()/'private';store.mkdir()
    data={'url':base,'ca':str(a.certificate.resolve()),'storage':str(store),'extension':old['id'],'core_to':a.core_version,'blocked_core_version':blocked_core_version}
    r=subprocess.run([str(a.php),'tests/provider_preparation.php',str(a.site.resolve()),'--allow-disposable-writes'],input=json.dumps(data),text=True,capture_output=True,timeout=120)
    (a.output/'diagnostic.txt').write_text(r.stdout+r.stderr,encoding='utf-8')
    if r.returncode:raise RuntimeError('Native preparation failed; see private diagnostic')
    result=json.loads(r.stdout);(a.output/'result.json').write_text(json.dumps(result,indent=2),encoding='utf-8');print(json.dumps(result))
finally:
    if old:fixture({'action':'cleanup','old':old['old']})
    server.shutdown();server.server_close();thread.join(timeout=5)
