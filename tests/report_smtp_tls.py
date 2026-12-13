"""Real Joomla/PHPMailer -> private TLS SMTP sink; never contacts an external mail system."""
import argparse,email,email.policy,io,json,os,pathlib,socketserver,ssl,subprocess,threading
from pypdf import PdfReader
p=argparse.ArgumentParser(description=__doc__)
for key in ['site','php','certificate','private-key','output']:p.add_argument('--'+key,type=pathlib.Path,required=True)
p.add_argument('--allow-disposable-writes',action='store_true',required=True);a=p.parse_args();a.output.mkdir(exist_ok=False);repo=pathlib.Path(__file__).resolve().parents[1];checks=[];messages=[];drop=False
def check(ok,label):
 if not ok:raise AssertionError(label)
 checks.append(label)
class Handler(socketserver.StreamRequestHandler):
 def handle(self):
  self.wfile.write(b'220 localhost Nicode fixture\r\n')
  while True:
   line=self.rfile.readline(8192)
   if not line:return
   command=line.split(b' ',1)[0].strip().upper()
   if command in [b'EHLO',b'HELO']:self.wfile.write(b'250-localhost\r\n250 SIZE 33554432\r\n')
   elif command in [b'MAIL',b'RCPT',b'RSET',b'NOOP']:self.wfile.write(b'250 OK\r\n')
   elif command==b'QUIT':self.wfile.write(b'221 Bye\r\n');return
   elif command==b'DATA':
    self.wfile.write(b'354 End with dot\r\n');body=bytearray()
    while True:
     part=self.rfile.readline(65536)
     if part==b'.\r\n':break
     if not part or len(body)+len(part)>33554432:return
     body.extend(part[1:] if part.startswith(b'..') else part)
    messages.append(bytes(body))
    if drop:return
    self.wfile.write(b'250 Message accepted\r\n')
   else:self.wfile.write(b'500 Unsupported\r\n')
class Server(socketserver.ThreadingTCPServer):
 allow_reuse_address=True
 def get_request(self):
  sock,address=super().get_request();return tls.wrap_socket(sock,server_side=True),address
tls=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);tls.load_cert_chain(a.certificate,a.private_key)
server=Server(('127.0.0.1',0),Handler);thread=threading.Thread(target=server.serve_forever,daemon=True);thread.start();state=None
def fixture(action,**fields):
 run=subprocess.run([str(a.php),'-d','openssl.cafile='+str(fields.get('trust_file',a.certificate.resolve())),str(repo/'tests/report_smtp_fixture.php'),str(a.site.resolve()),'--allow-disposable-writes'],input=json.dumps({'action':action,**fields}),capture_output=True,text=True,encoding='utf-8',timeout=50)
 if run.returncode:(a.output/'failure.txt').write_text(run.stdout+'\n'+run.stderr,encoding='utf-8');raise RuntimeError('Native SMTP fixture failed; diagnostic saved privately')
 return json.loads(run.stdout)
try:
 state=fixture('setup');result=fixture('run',**state,port=server.server_address[1],ca=str(a.certificate.resolve()))
 (a.output/'delivery-status.json').write_text(json.dumps(result),encoding='utf-8')
 check(result['first']['status']=='accepted' and result['again']['status']=='idle','native Joomla sender receives TLS SMTP acceptance and reserves the period')
 check(len(messages)==1,'one approved period delivers exactly one message to the local sink')
 message=email.message_from_bytes(messages[0],policy=email.policy.default);parts=list(message.iter_attachments())
 check(message['To']=='qa@example.invalid' and len(parts)==1,'native MIME has the approved recipient and one attachment')
 attachment=parts[0];data=attachment.get_payload(decode=True)
 check(attachment.get_filename()=='nicode-web-monitor.pdf' and attachment.get_content_type()=='application/pdf' and data.startswith(b'%PDF-'),'received attachment is an actual PDF with exact type and filename')
 text='\n'.join(page.extract_text() for page in PdfReader(io.BytesIO(data)).pages)
 check('Clínica de prueba SMTP' in text and 'Informe entregado por TLS' in text and 'SMTP report fixture' in text,'received PDF contains the approved Unicode branding and authorized site')
 (a.output/'received-report.pdf').write_bytes(data)
 fixture('due',**state);drop=True;result=fixture('run',**state,port=server.server_address[1],ca=str(a.certificate.resolve()))
 check(result['first']['status']=='uncertain' and result['again']['status']=='idle','lost SMTP acknowledgement is retained without immediate retry')
 check(len(messages)==2,'uncertain second period reaches the sink once without duplicate delivery')
 fixture('cleanup',**state);state=None;state=fixture('setup')
 untrusted=a.output.resolve()/'untrusted-ca.pem';untrusted.write_text('Not a trusted certificate\n',encoding='utf-8')
 result=fixture('run',**state,port=server.server_address[1],ca=str(untrusted),trust_file=str(untrusted))
 check(result['first']['status']=='uncertain' and len(messages)==2,'untrusted TLS certificate blocks SMTP DATA without a verification bypass')
 result={'passed':len(checks),'checks':checks,'transport':'native Joomla SMTP with TLS verification','external_delivery_tested':False};(a.output/'result.json').write_text(json.dumps(result,indent=2),encoding='utf-8');print(json.dumps(result))
finally:
 if state:fixture('cleanup',**state)
 server.shutdown();server.server_close();thread.join(timeout=5)
