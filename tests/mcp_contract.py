"""MCP transport and intent contracts. Requires tools/mcp/requirements.txt; no Joomla writes."""
import asyncio
import io
import json
from pathlib import Path
import socket
import sys
from unittest.mock import patch

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'tools/mcp'))
import api_client as transport
from server import build_server

checks=[]
def check(ok,name):
    if not ok:raise AssertionError(name)
    checks.append(name)
def reject(fn,name,exception=Exception):
    try:fn()
    except exception:check(True,name);return
    raise AssertionError(name)

for value in ['http://example.org','https://user:pass@example.org','https://example.org/../x','https://example.org/%2e%2e/x','https://example.org/#x','https://example.org/?url=x','https://example.org//x','https://example.org:0','https://example.org/%0a']:
    reject(lambda:transport.root_url(value),'invalid origin rejected: '+value,transport.ConfigurationError)
check(transport.root_url('https://EXAMPLE.org/sub/index.php?option=com_nicodewebmonitor&task=api&route=v1')==('example.org',443,'/sub/index.php'),'component URL canonicalizes to one fixed origin and subdirectory')
for addresses in [['127.0.0.1'],['8.8.8.8','10.0.0.2'],['::1'],['169.254.169.254'],['100.64.0.1']]:
    with patch.object(socket,'getaddrinfo',return_value=[(socket.AF_INET,socket.SOCK_STREAM,6,'',(a,443)) for a in addresses]):
        reject(lambda:transport.public_addresses('example.org',443),'DNS denies private or mixed destinations: '+','.join(addresses),transport.ConfigurationError)
with patch.object(socket,'getaddrinfo',return_value=[(socket.AF_INET,socket.SOCK_STREAM,6,'',('8.8.8.8',443))]):
    check(transport.public_addresses('example.org',443)==['8.8.8.8'],'public DNS is selected before pinning')

token='nwm_'+'a'*32+'.'+'b'*64
reject(lambda:transport.ApiClient('https://example.org',token+'\r\nX: y'),'credential cannot inject HTTP headers',transport.ConfigurationError)
client=transport.ApiClient('https://example.org/sub/',token,_resolve=lambda h,p:['8.8.8.8'])
requests=[];response_status=200;response_body=b'{"ok":true,"api_version":1,"result":{"value":1}}';fail=False
class Response(io.BytesIO):
    @property
    def status(self):return response_status
    def getheader(self,key,default):return 'application/json'
class Connection:
    def __init__(self,host,port,context,addresses):
        check(host=='example.org' and addresses==['8.8.8.8'] and context.check_hostname,'transport pins the approved origin with hostname verification')
    def request(self,*args,**kwargs):
        requests.append((args,kwargs))
        if fail:raise OSError('private transport detail '+token)
    def getresponse(self):return Response(response_body)
    def close(self):pass
with patch.object(transport,'PinnedConnection',Connection):
    check(client.call('v1')['value']==1 and requests[-1][0][1].startswith('/sub/index.php?'),'transport uses fixed query-routed API')
    reject(lambda:client.call('https://attacker.example'),'tools cannot supply another resource origin',transport.ConfigurationError)
    reject(lambda:client.call('v1',{'x':'x'*17000}),'oversized plans rejected before sending',transport.ConfigurationError)
    reject(lambda:client.call('v1',{'x':float('nan')}),'non-JSON numeric values rejected',transport.ConfigurationError)
    response_status=302;response_body=b'{"error":"'+token.encode()+b'"}'
    before=len(requests)
    try:client.call('v1')
    except transport.ApiFailure as e:check(e.status==302 and token not in str(e) and len(requests)==before+1,'redirect is not followed and arbitrary remote error is not echoed')
    else:raise AssertionError('redirect accepted')
    response_status=500;response_body=b'{"error":{"private":"remote body"}}'
    reject(lambda:client.call('v1'),'structured remote errors stay bounded and private',transport.ApiFailure)
    fail=True;before=len(requests)
    reject(lambda:client.call('v1/commands',{'kind':'inventory'}),'uncertain POST fails safely',transport.ApiFailure)
    check(len(requests)==before+1,'transport never retries an uncertain POST')
    fail=False;response_status=200;response_body=b'x'*(transport.MAX_RESPONSE+1)
    reject(lambda:client.call('v1'),'oversized responses rejected',transport.ApiFailure)
    response_body=b'{"ok":true,"api_version":true,"result":{}}'
    reject(lambda:client.call('v1'),'unconfirmed protocol version rejected',transport.ApiFailure)

class Fake:
    def __init__(self):self.stored={};self.posts=0;self.lose=False
    def call(self,route,body=None,**kwargs):
        if route=='v1':return {'server_time':1900000000,'capabilities':['request_lookup','intent_hash']}
        if route.startswith('v1/requests/'):
            if route.split('/')[-1] not in self.stored:raise transport.ApiFailure(404,'api_not_found')
            return self.stored[route.split('/')[-1]]
        if route=='v1/commands':
            self.posts+=1
            result={'id':'a'*32,'state':'prepared','jobs':[],'plan':{**body,'intent_hash':kwargs['intent']}}
            self.stored[kwargs['nonce']]=result
            if self.lose:raise transport.ApiFailure(0)
            return result
        raise AssertionError('unexpected resource')

async def run():
    fake=Fake();server=build_server(fake,True)
    async def bad(name,args,label):
        try:result=await server.call_tool(name,args)
        except Exception:check(True,label);return
        check(result.is_error,label)
    args={'request_key':'c'*32,'kind':'inventory','sites':[2,1,2]}
    fake.lose=True
    await bad('nwm_prepare_operation',args,'lost POST response remains uncertain without a second effect')
    fake.lose=False;r=await server.call_tool('nwm_prepare_operation',args)
    check(not r.is_error and fake.posts==1,'same intent recovers lost-response receipt without another POST')
    fake.stored[args['request_key']]['plan']['payload']=[]
    r=await server.call_tool('nwm_prepare_operation',args)
    check(not r.is_error and fake.posts==1,'native empty PHP array is recognized as the same empty parameters')
    await bad('nwm_prepare_operation',{**args,'kind':'cache'},'changed action rejected for the existing identity')
    await bad('nwm_prepare_operation',{**args,'when':'2030-01-01'},'naive timezone rejected')
    await bad('nwm_prepare_operation',{**args,'profile':1},'irrelevant profile cannot alter inventory action')
    for value in [False,1,'true']:
        await bad('nwm_confirm_operation',{'command_id':'a'*32,'review_hash':'b'*64,'confirmed':value},'strict explicit approval rejects '+repr(value))
asyncio.run(run())
print(json.dumps({'passed':len(checks),'checks':checks}))
