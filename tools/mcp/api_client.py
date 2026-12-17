"""One fixed HTTPS origin, verified TLS and public DNS pinning. Never retry a POST."""
from __future__ import annotations
import hashlib
import http.client
import ipaddress
import json
import re
import socket
import ssl
import time
from urllib.parse import parse_qsl, quote, unquote, urlencode, urlsplit

MAX_RESPONSE=5*1024*1024
KNOWN_ERRORS={'api_unauthorized','api_forbidden','api_invalid_request','api_not_found',
              'api_confirmation_required','api_request_changed','api_plan_expired',
              'api_busy','api_operation_blocked','rate_limited','https_required'}

class ConfigurationError(Exception):pass
class ApiFailure(Exception):
    def __init__(self,status:int,code:str='api_unavailable'):
        self.status=status;self.code=code if isinstance(code,str) and code in KNOWN_ERRORS else 'api_unavailable'
        super().__init__(f'API HTTP {status}: {self.code}')

def public_addresses(host:str,port:int)->list[str]:
    addresses=list(dict.fromkeys(x[4][0] for x in socket.getaddrinfo(host,port,type=socket.SOCK_STREAM)))
    if not addresses or len(addresses)>8 or any(not ipaddress.ip_address(a).is_global for a in addresses):
        raise ConfigurationError('Central debe resolver únicamente a destinos públicos.')
    return addresses

def root_url(value:str)->tuple[str,int,str]:
    try:
        p=urlsplit(value);host=p.hostname
        if p.scheme!='https' or not host or p.username is not None or p.password is not None or p.fragment:raise ValueError()
        host=host.encode('idna').decode('ascii').lower();port=443 if p.port is None else p.port
        if not 1<=port<=65535 or re.search(r'[\s\x00-\x1f\x7f]',host):raise ValueError()
        path=unquote(p.path or '/')
        if not path.startswith('/') or '\\' in path or '//' in path or any(x in ('.','..') for x in path.split('/')) or re.search(r'[\x00-\x1f\x7f]',path):raise ValueError()
        if p.query:
            fields=parse_qsl(p.query,keep_blank_values=True,strict_parsing=True)
            if len(fields)!=3 or dict(fields)!={'option':'com_nicodewebmonitor','task':'api','route':'v1'} or not path.endswith('/index.php'):raise ValueError()
            path=path[:-len('index.php')]
        elif path.endswith('/index.php'):path=path[:-len('index.php')]
        return host,port,quote(path.rstrip('/'),safe='/-._~')+'/index.php'
    except (ValueError,UnicodeError):raise ConfigurationError('Usa la URL HTTPS raíz de Central o la dirección API que muestra su ficha.') from None

class PinnedConnection(http.client.HTTPSConnection):
    def __init__(self,host,port,context,addresses):
        super().__init__(host,port,timeout=10,context=context);self._addresses=addresses
    def connect(self):
        # Only connection setup may try another validated address. No HTTP body has been sent yet.
        deadline=time.monotonic()+10
        for address in self._addresses:
            if time.monotonic()>=deadline:break
            raw=None
            try:
                raw=socket.create_connection((address,self.port),timeout=max(.1,min(4,deadline-time.monotonic())))
                raw.settimeout(max(.1,deadline-time.monotonic()))
                self.sock=self._context.wrap_socket(raw,server_hostname=self.host);return
            except OSError:
                if raw:raw.close()
        raise OSError('Verified connection unavailable')

class ApiClient:
    def __init__(self,url:str,token:str,ca_file:str|None=None,*,_resolve=public_addresses):
        if not re.fullmatch(r'nwm_[a-f0-9]{32}\.[a-f0-9]{64}',token):raise ConfigurationError('Configura una clave privada de integración válida.')
        self.host,self.port,self.path=root_url(url);self._token=token;self._resolve=_resolve
        self._context=ssl.create_default_context(cafile=ca_file)
        if not self._context.check_hostname or self._context.verify_mode!=ssl.CERT_REQUIRED:raise ConfigurationError('TLS debe verificar certificado y nombre.')
    def call(self,route:str,body:dict|None=None,*,page:int|None=None,nonce:str|None=None,intent:str|None=None)->dict:
        if not re.fullmatch(r'v1(?:/[A-Za-z0-9_-]+)*',route):raise ConfigurationError('Recurso API no permitido.')
        fields={'option':'com_nicodewebmonitor','task':'api','route':route}
        if page is not None:fields['page']=page
        try:data=None if body is None else json.dumps(body,separators=(',',':'),ensure_ascii=False,allow_nan=False).encode('utf-8')
        except (ValueError,TypeError):raise ConfigurationError('Parámetros JSON no válidos.') from None
        if data is not None and len(data)>16384:raise ConfigurationError('Plan demasiado grande.')
        headers={'Authorization':'Bearer '+self._token,'Accept':'application/json','User-Agent':'Nicode-Web-Monitor-MCP','Connection':'close'}
        if data is not None:headers['Content-Type']='application/json'
        if nonce:headers['Idempotency-Key']=nonce
        if intent:headers['X-Nicode-Intent']=intent
        connection=None
        try:
            addresses=self._resolve(self.host,self.port)
            connection=PinnedConnection(self.host,self.port,self._context,addresses)
            connection.request('GET' if data is None else 'POST',self.path+'?'+urlencode(fields),body=data,headers=headers)
            response=connection.getresponse();deadline=time.monotonic()+20;chunks=[];size=0
            while True:
                if time.monotonic()>deadline:raise OSError('Response deadline')
                chunk=response.read1(min(65536,MAX_RESPONSE+1-size))
                if not chunk:break
                chunks.append(chunk);size+=len(chunk)
                if size>MAX_RESPONSE:raise OSError('Response limit')
            if response.status>=300 or response.status<200:
                try:value=json.loads(b''.join(chunks));code=value.get('error','api_unavailable')
                except (ValueError,AttributeError):code='api_unavailable'
                raise ApiFailure(response.status,code)
            if response.getheader('Content-Type','').split(';')[0].strip().lower()!='application/json':raise OSError('Expected JSON')
            value=json.loads(b''.join(chunks))
            if not isinstance(value,dict) or value.get('ok') is not True or type(value.get('api_version')) is not int or value.get('api_version')!=1 or not isinstance(value.get('result'),dict):raise OSError('Unconfirmed API response')
            return value['result']
        except ApiFailure:raise
        except (OSError,ValueError,http.client.HTTPException):raise ApiFailure(0) from None
        finally:
            if connection:connection.close()

def intent_hash(value:dict)->str:
    return hashlib.sha256(json.dumps(value,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode('utf-8')).hexdigest()
