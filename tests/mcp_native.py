"""Official SDK over stdio -> CA-verified TLS -> real disposable Joomla -> native Jobs.

Run only via onboarding_http.py --mcp-tests. Fixture secrets arrive through stdin/env.
The loopback resolver exists solely in this guarded test subprocess.
"""
import asyncio
import json
import os
from pathlib import Path
import secrets
import subprocess
import sys
from urllib.parse import urlsplit

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'tools/mcp'))
from api_client import ApiClient,ApiFailure,ConfigurationError
from server import build_server
from mcp import Client
from mcp.client.stdio import StdioServerParameters

def disposable(root):
    if not (Path(root)/'.nwm-disposable-core').is_file():raise RuntimeError('Marked disposable Joomla required')

if '--serve' in sys.argv:
    disposable(os.environ['NWM_TEST_ROOT'])
    if urlsplit(os.environ['NWM_CENTRAL_URL']).hostname!='localhost':raise RuntimeError('Loopback test only')
    api=ApiClient(os.environ['NWM_CENTRAL_URL'],os.environ['NWM_API_TOKEN'],os.environ['NWM_CA_BUNDLE'],_resolve=lambda host,port:['127.0.0.1'])
    build_server(api,os.environ.get('NWM_MCP_ALLOW_WRITES')=='1').run(transport='stdio')
else:
    data=json.load(sys.stdin);disposable(data['root']);checks=[]
    def check(ok,name):
        if not ok:raise AssertionError(name)
        checks.append(name)
    def fixture(action):
        p=subprocess.run([data['php'],str(Path(__file__).with_name('onboarding_fixture.php')),data['root'],'--allow-disposable-writes'],input=json.dumps({'action':action,'key_id':data['key_id']}),text=True,capture_output=True,timeout=30)
        if p.returncode:raise RuntimeError('Native MCP fixture failed')
        return json.loads(p.stdout)
    for label,client in [
        ('default transport refuses loopback even with a trusted CA',ApiClient(data['url'],data['token'],data['ca'])),
        ('TLS refuses an untrusted server certificate',ApiClient(data['url'],data['token'],_resolve=lambda host,port:['127.0.0.1'])),
        ('TLS refuses a mismatched hostname',ApiClient(data['url'].replace('localhost','nwm-mismatch.invalid'),data['token'],data['ca'],_resolve=lambda host,port:['127.0.0.1']))]:
        try:client.call('v1')
        except (ApiFailure,ConfigurationError):check(True,label)
        else:raise AssertionError(label)
    def parameters(writes):
        env=dict(os.environ);env.update(NWM_TEST_ROOT=data['root'],NWM_CENTRAL_URL=data['url'],NWM_API_TOKEN=data['token'],NWM_CA_BUNDLE=data['ca'],NWM_MCP_ALLOW_WRITES='1' if writes else '0')
        return StdioServerParameters(command=sys.executable,args=[str(Path(__file__).resolve()),'--serve'],env=env)
    async def run():
        # Both SDK protocol paths must cross real pipe framing, not in-process dispatch.
        for mode in ['legacy','2026-07-28']:
            async with Client(parameters(False),mode=mode) as c:
                tools=(await c.list_tools()).tools
                check(len(tools)==5 and all(t.annotations.read_only_hint for t in tools),mode+': default process advertises five read-only tools')
                result=await c.call_tool('nwm_sites',{})
                check(not result.is_error and result.structured_content['items'][0]['id']==data['site'],mode+': stdio reads the real scoped HTTPS directory')
        async with Client(parameters(True),mode='legacy') as c:
            tools=(await c.list_tools()).tools
            check(len(tools)==8 and next(t for t in tools if t.name=='nwm_confirm_operation').annotations.destructive_hint,'explicit operator configuration exposes three annotated write tools')
            async def tool(name,args):
                r=await c.call_tool(name,args);check(data['token'] not in str(r),'tool result contains no integration credential');return r
            check((await tool('nwm_site',{'site':'1'})).is_error,'strict schema rejects string site identities')
            check((await tool('nwm_site',{'site':data['site']+1000})).is_error,'native API rejects another site even through MCP')
            nonce=secrets.token_hex(16)
            args={'request_key':nonce,'kind':'inventory','sites':[data['site']]}
            r=await tool('nwm_prepare_operation',args);check(not r.is_error,'real Central accepts an MCP preparation')
            p=r.structured_content;check(p['state']=='prepared' and not p['jobs'] and len(p['plan']['intent_hash'])==64,'preparation binds intention and creates no native effect')
            r=await tool('nwm_request',{'request_key':nonce});check(r.structured_content['id']==p['id'],'lost preparation response is recoverable by the same identity')
            r=await tool('nwm_prepare_operation',args);check(r.structured_content['id']==p['id'],'repeating default-now preparation retains the original server timestamp and plan')
            check((await tool('nwm_prepare_operation',{**args,'kind':'cache'})).is_error,'same identity cannot be reused for a different intention')
            approve={'command_id':p['id'],'review_hash':p['review_hash'],'confirmed':True}
            for value in [False,1,'true']:
                check((await tool('nwm_confirm_operation',{**approve,'confirmed':value})).is_error,'approval rejects '+repr(value))
            check((await tool('nwm_confirm_operation',{**approve,'review_hash':'0'*64})).is_error,'native review hash remains mandatory')
            r=await tool('nwm_confirm_operation',approve);check(not r.is_error and len(r.structured_content['jobs'])==1,'explicit exact approval admits one native job')
            jobs=r.structured_content['jobs'];r=await tool('nwm_confirm_operation',approve);check(r.structured_content['jobs']==jobs,'repeated approval never duplicates a native job')
            check(fixture('mcp_ui_run')['status']=='complete','native worker actually refreshes the same Joomla inventory')
            r=await tool('nwm_command',{'command_id':p['id']});check(r.structured_content['state']=='complete','MCP observes the completed native effect')
            r=await tool('nwm_prepare_operation',{**args,'request_key':secrets.token_hex(16)});cancel=r.structured_content
            r=await tool('nwm_cancel_operation',{'command_id':cancel['id'],'confirmed':True});check(r.structured_content['state']=='cancelled','separate cancellation terminates an unconfirmed plan')
            fixture('mcp_ui_revoke');check((await tool('nwm_capabilities',{})).is_error,'root revocation blocks the existing MCP process immediately')
    asyncio.run(run());print(json.dumps({'passed':len(checks),'checks':checks}))
