"""Administrator UX and real CA-verified HTTPS API; no fixture credentials in public output."""
import json,secrets,time
from urllib.parse import urlencode

def exercise_api(page,context,central,output,check,fixture,without_js,wire):
    info=fixture({'action':'api_ui_info'});home=central+'&screen=api';key=None;detail=None
    def go(url):
        response=page.goto(url);page.wait_for_load_state('networkidle');check(response.status==200,'API administrator page renders without errors')
    def call(route,body=None,token=None,nonce=None):
        headers={'Authorization':'Bearer '+(token if token is not None else key)}
        if body is not None:headers['Content-Type']='application/json'
        if nonce:headers['Idempotency-Key']=nonce
        return wire('/index.php?'+urlencode({'option':'com_nicodewebmonitor','task':'api','route':route}),None if body is None else json.dumps(body).encode(),headers)
    try:
        go(home);check(page.locator('#toolbar-nwm-api').get_attribute('aria-current')=='page','API uses the native Joomla toolbar as primary navigation');go(home+'&api=create')
        check(not page.locator('input[name=confirmed]').is_checked() and page.locator('input[name="scopes[]"]:checked').count()==0,'API authority starts with no scopes and unchecked explicit confirmation')
        page.locator('input[name=label]').fill('QA Browser API');page.locator('select[name=owner]').select_option(str(info['root']));page.locator('input[name="sites[]"][value="'+str(info['site'])+'"]').check()
        for scope in ['sites.read','inventory.refresh']:page.locator('input[name="scopes[]"][value="'+scope+'"]').check()
        request_id=page.locator('input[name=request_id]').input_value();requested_at=page.locator('input[name=requested_at]').input_value();csrf=next(x for x in page.locator('form input[type=hidden]').evaluate_all('(items)=>items.map(x=>x.name)') if __import__('re').fullmatch('[a-f0-9]{32}',x))
        page.locator('input[name=confirmed]').check()
        with page.expect_navigation(wait_until='networkidle'):page.get_by_role('button',name='Crear clave de integración',exact=True).click()
        check(page.locator('#nwm-api-token').count()==1,'successful local confirmation reveals one new integration token');key=page.locator('#nwm-api-token').input_value();detail=page.url
        if not without_js:
            page.get_by_role('button',name='Mostrar',exact=True).click();check(page.locator('#nwm-api-token').get_attribute('type')=='text','private integration key has an intentional reveal control')
        page.reload();page.wait_for_load_state('networkidle');check(page.locator('#nwm-api-token').count()==0,'private integration token cannot be recovered by refreshing the page')
        repeat={'task':'apiCreate','label':'QA Browser API','owner':str(info['root']),'sites[]':[str(info['site'])],'scopes[]':['sites.read','inventory.refresh'],'days':'7','confirmed':'1','request_id':request_id,'requested_at':requested_at,csrf:'1'};response=context.request.post(home+'&api=create',data=urlencode(repeat,doseq=True),headers={'Content-Type':'application/x-www-form-urlencoded'});check(response.status==200 and fixture({'action':'api_ui_counts'})['keys']==1,'repeating an administrator POST creates neither a second integration nor another private token')
        status,body,headers=call('v1/sites');data=json.loads(body);check(status==200 and len(data['result']['items'])==1 and int(data['result']['items'][0]['id'])==info['site'],'real HTTPS API returns only its selected self-monitored site');check('no-store' in headers.get('Cache-Control','') and headers.get('X-Content-Type-Options')=='nosniff','API sends private non-cacheable JSON headers')
        check(call('v1',token='invalid')[0]==401,'HTTPS route rejects invalid credentials even beside an administrator browser session');check(call('v1/sites/'+str(info['site'])+'/inventory')[0]==404,'summary key cannot read the full inventory through HTTPS')
        value={'kind':'inventory','sites':[info['site']],'payload':{},'scheduled_at':int(time.time())};nonce=secrets.token_hex(16)
        status,body,_=call('v1/commands',value,nonce=nonce);plan=json.loads(body)['result'];check(status==200 and plan['state']=='prepared' and not plan['jobs'],'HTTPS preparation persists a plan before creating any work');before=fixture({'action':'api_ui_counts'})
        status,body,_=call('v1/commands',value,nonce=nonce);check(status==200 and json.loads(body)['result']['id']==plan['id'] and fixture({'action':'api_ui_counts'})==before,'HTTPS idempotency returns the exact same plan without duplicate records')
        check(call('v1/commands/'+plan['id']+'/confirm',{'confirmed':False,'review_hash':plan['review_hash']})[0]==400,'HTTPS queue admission rejects absent explicit approval')
        confirm={'confirmed':True,'review_hash':plan['review_hash']};status,body,_=call('v1/commands/'+plan['id']+'/confirm',confirm);check(status==200 and len(json.loads(body)['result']['jobs'])==1,'HTTPS confirmation enqueues exactly one existing native inventory job');before=fixture({'action':'api_ui_counts'});call('v1/commands/'+plan['id']+'/confirm',confirm);check(fixture({'action':'api_ui_counts'})==before,'repeating HTTPS approval cannot duplicate jobs')
        key_id=__import__('urllib.parse',fromlist=['parse_qs']).parse_qs(__import__('urllib.parse',fromlist=['urlsplit']).urlsplit(detail).query)['key'][0];go(central+'&screen=jobs&api_key='+key_id);check(page.get_by_text('Volver a esta integración API',exact=False).count()==1 and page.get_by_role('link',name='Self monitored central',exact=True).count()>0,'integration work opens a scoped native queue with a return link')
        result=fixture({'action':'api_ui_run'});check(result['status']=='complete','installed native worker performs real self-monitoring for an API-approved job');status,body,_=call('v1/commands/'+plan['id']);check(status==200 and json.loads(body)['result']['state']=='complete','HTTPS command status reflects the completed native effect')
        fixture({'action':'budget_exhaust','scope':'api'})
        try:status,_,headers=call('v1');check(status==429 and 'Retry-After' in headers,'API request budget supplies a bounded retry delay')
        finally:fixture({'action':'budget_reset'})
        go(detail);page.locator('input[name=confirmed]').check()
        with page.expect_navigation(wait_until='networkidle'):page.get_by_role('button',name='Revocar integración',exact=True).click()
        check(call('v1')[0]==401 and page.get_by_text('Revocada',exact=True).count()>0,'local UI revocation immediately disables the real HTTPS credential')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000})
            for name,url in [('list',home),('create',home+'&api=create'),('key',detail)]:
                go(url);check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),str(width)+': '+name+' API page has no page overflow');page.screenshot(path=str(output/f'api-{name}-{width}.png'),full_page=True)
    finally:fixture({'action':'api_ui_cleanup'})
