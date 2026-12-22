"""Actual official TUF read/preparation through administrator, no queued installation."""
from browser_central_navigation import enter_site

def exercise_core_tuf(page,context,base,central,connector,output,check,fixture):
    info=fixture({'action':'core_tuf_ui_begin','storage':str((output/'core-private').resolve())})
    args={'storage':info['storage']}
    def go(url):page.goto(url);page.wait_for_load_state('networkidle')
    def form(task):return page.locator('form').filter(has=page.locator('input[name=task][value="'+task+'"]'))
    def submit(f):
        f.locator('input[name=confirmed]').check()
        with page.expect_navigation(wait_until='networkidle'):f.locator('button').click()
    try:
        go(connector+'&screen=advanced');f=form('maintenancePermission').filter(has=page.locator('input[name=capability][value=core]')).filter(has=page.locator('input[name=allow][value="1"]'));submit(f)
        enter_site(page,central,'connection');f=form('acceptCapability').filter(has=page.locator('input[name=capability][value=core]'));submit(f)
        target=central+'&site='+str(info['site'])+'&section=maintenance&tool=joomla';go(target)
        check(context.request.get(target+'&task=coreOffers').status==403,'TUF refresh cannot be triggered through GET')
        check(context.request.post(target,form={'task':'coreOffers','id':str(info['site'])}).status==403,'TUF refresh requires native CSRF')
        form('coreOffers').locator('button').click();page.wait_for_load_state('networkidle')
        check(form('corePrepare').count()>0,'official TUF offer reaches the actual self-monitored administrator page')
        check(all(value.get_attribute('value').split('.')[0]==info['from'].split('.')[0] for value in form('corePrepare').locator('input[name=to]').all()),'administrator never offers another Joomla major')
        check(not form('corePrepare').first.locator('input[name=confirmed]').is_checked(),'package preparation requires its own unchecked approval')
        fixture({'action':'core_tuf_ui_corrupt',**args})
        try:
            form('coreOffers').locator('button').click();page.wait_for_load_state('networkidle')
            check('firma o la vigencia' in page.inner_text('body'),'verification failure has a concise fixed diagnostic')
            check(form('corePrepare').count()==0,'failed verification discards cached offers instead of retaining a stale preparation button')
        finally:fixture({'action':'core_tuf_ui_repair',**args})
        form('coreOffers').locator('button').click();page.wait_for_load_state('networkidle');check(form('corePrepare').count()>0,'restored native trust can refresh official offers without weakening verification')
        go(connector+'&screen=window');f=form('prepareWindow');f.locator('input[name=private_path]').fill(info['storage'])
        for field in ['private_confirmed','writers_stopped','recovery_verified','set_offline']:f.locator('input[name='+field+']').check()
        with page.expect_navigation(wait_until='networkidle'):f.locator('button').click()
        go(target);f=form('corePrepare').first;submit(f)
        check(page.locator('[data-nwm-core-status=ready]').count()==1,'official package preparation opens its own reviewed durable operation')
        check(form('corePrepare').count()==0,'prepared result does not repeat the preceding preparation form')
        approval=form('coreUpdateExecute');check(approval.count()==1 and not approval.locator('input[name=confirmed]').is_checked(),'queue approval stays separate and unchecked after signed package preparation')
        state=fixture({'action':'core_tuf_ui_state',**args});check(state['queued']==0 and all(r['status']=='ready' for r in state['operations']),'browser preparation never queues or installs the official core')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: verified core review fits the native administrator');page.screenshot(path=str(output/f'core-tuf-{width}.png'),full_page=True)
        page.set_viewport_size({'width':1440,'height':1000})
    finally:fixture({'action':'core_tuf_ui_cleanup',**args})
