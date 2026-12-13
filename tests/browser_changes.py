"""Read and review synthetic inventory changes; never install or alter the remote Joomla."""
from browser_central_navigation import enter_site
import base64
import json
from urllib.parse import parse_qs, quote, urlsplit

def exercise_changes(page,context,central,output,check,fixture):
    fixture({'action':'changes_seed'})
    enter_site(page,central,'changes')
    list_context=base64.b64encode(json.dumps({'search':'Self monitored','untrusted':'discard'}).encode()).decode()
    page.goto(page.url+'&list='+quote(list_context));page.wait_for_load_state('networkidle')
    url=page.url
    check(page.locator('[data-nwm-change]').count()==2,'change list shows consecutive inventory differences only')
    check(page.locator('[data-nwm-change-detail]').count()==0,'change list does not expand unrelated details')
    check(page.locator('.nwm-central img[src=x]').count()==0,'extension names are plain escaped text')
    check(context.request.get(central+'&task=inventoryChangesReview').status==403,'GET cannot mark changes reviewed')
    check(context.request.post(central,form={'task':'inventoryChangesReview','id':'1','confirmed':'1'}).status==403,'review requires native Joomla CSRF')
    form=page.locator('[data-nwm-changes-review]')
    payload={i.get_attribute('name'):i.get_attribute('value') for i in form.locator('input[type=hidden]').all() if i.get_attribute('name')!='changes[]'}
    # A missing confirmation must preserve the two pending rows.
    payload['changes[]']=form.locator('input[name="changes[]"]').first.input_value()
    context.request.post(central,form=payload);page.goto(url);page.wait_for_load_state('networkidle')
    check(page.locator('[data-nwm-change]').count()==2,'unconfirmed review preserves pending changes')
    for width in [1440,390,320]:
        page.set_viewport_size({'width':width,'height':1000})
        check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: change list fits the viewport')
    page.locator('[data-nwm-change]').first.get_by_role('link',name='Entrar',exact=True).click();page.wait_for_load_state('networkidle')
    check(page.locator('[data-nwm-change-detail]').count()==1 and page.locator('[data-nwm-change]').count()==0,'enter opens only the selected change and its before/after facts')
    check('Antes' in page.inner_text('.nwm-central') and 'Después' in page.inner_text('.nwm-central'),'change detail labels old and new values clearly')
    page.get_by_role('link',name='← Volver a cambios detectados',exact=True).click();page.wait_for_load_state('networkidle')
    fixture({'action':'changes_later'})
    form=page.locator('[data-nwm-changes-review]');form.locator('input[name=confirmed]').check();form.get_by_role('button',name='Marcar esta página revisada',exact=True).click();page.wait_for_load_state('networkidle')
    check(page.locator('[data-nwm-change]').count()==1,'a new observation is not marked reviewed by submitting an older page')
    returned=parse_qs(urlsplit(page.url).query).get('list',[''])[0]
    check(json.loads(base64.b64decode(returned))=={'search':'Self monitored'},'review preserves only the allowlisted directory context')
    page.get_by_role('link',name='Todos los conservados',exact=True).click();page.wait_for_load_state('networkidle')
    check(page.locator('[data-nwm-change]').count()==3 and page.locator('[data-nwm-change]').filter(has_text='Revisado').count()==2,'all filter retains reviewed records separately from pending ones')
    fixture({'action':'changes_revoke'});page.reload();page.wait_for_load_state('networkidle')
    check(page.locator('[data-nwm-change]').count()==2 and 'Extensión de prueba' not in page.inner_text('.nwm-central'),'received revocation removes extension change details from review history')
    page.set_viewport_size({'width':390,'height':1000});page.locator('.nwm-central').screenshot(path=str(output/'changes-mobile.png'))
    page.set_viewport_size({'width':1440,'height':1000})
