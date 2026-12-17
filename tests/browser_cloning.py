"""Installed administrator flow, real cloned files/DB and CLI. Screenshots remain in private output."""
def exercise_cloning(page,context,base,central,connector,output,check,fixture):
    info=fixture({'action':'clone_ui_begin'});site=info['site'];local=connector+'&screen=cloning';global_page=central+'&screen=cloning'
    def go(url):page.goto(url);page.wait_for_load_state('networkidle')
    def form(task):return page.locator('form').filter(has=page.locator('input[name=task][value="'+task+'"]'))
    def submit(f,confirmation=True):
        if confirmation:f.locator('input[name=confirmed]').check()
        with page.expect_navigation(wait_until='networkidle'):f.locator('button').click()
    def accept_capability(cap):
        go(connector+'&screen=advanced');f=form('maintenancePermission').filter(has=page.locator('input[name=capability][value="'+cap+'"]'));submit(f)
        go(central+f'&site={site}&section=connection');f=page.locator('form').filter(has=page.locator('input[name=capability][value="'+cap+'"]')).filter(has=page.locator('input[name=task][value=acceptCapability]'))
        if f.count()==0:f=page.locator('form').filter(has=page.locator('input[name=capability][value="'+cap+'"]')).filter(has=page.locator('button')).first
        submit(f)
    try:
        go(local);check(page.locator('[data-clone-local=overview]').count()==1,'connector presents one cloning overview with progressive setup links')
        go(local+'&clone=storage');f=form('cloneStorage');f.locator('input[name=storage]').fill(info['storage']);submit(f);check('Almacenamiento privado' in page.inner_text('body'),'permanent private storage is prepared through the native form')
        go(local+'&clone=source');f=form('cloneSource');f.locator('input[name=enabled]').check();f.locator('textarea[name=targets]').fill(base);submit(f)
        go(local+'&clone=profile');f=form('cloneProfileDraft');f.locator('input[name=label]').fill(info['label']);f.locator('input[name=root]').fill(info['root']);f.locator('input[name=email]').fill('owner@example.invalid');f.locator('textarea[name=sources]').fill(base);submit(f,False)
        check(page.locator('[data-clone-local=database]').count()==1 and 'Paso 2 de 2' in page.inner_text('body'),'destination wizard carries a private draft into its separate DB step')
        f=form('cloneProfileSave');db=info['database'];
        for field,key in [('db_host','host'),('db_port','port'),('db_user','user'),('db_name','database'),('db_password','password')]:f.locator('[name='+field+']').fill(str(db[key]))
        submit(f);check(info['label'] in page.inner_text('body') and page.locator('[data-clone-local=profiles]').count()==1,'restricted empty database and private directory are approved through administrator UI')
        for cap in ['clonesource','clonetarget']:accept_capability(cap)
        go(global_page+'&clone=source');page.get_by_role('link',name='Self monitored central',exact=False).first.click();page.wait_for_load_state('networkidle');check(page.locator('[data-clone-stage=target]').count()==1,'Central enters executor selection after choosing the source')
        page.get_by_role('link',name='Self monitored central',exact=False).first.click();page.wait_for_load_state('networkidle');check(page.locator('[data-clone-stage=profile]').count()==1,'same Joomla is available as an independent receiver role')
        f=form('cloneBegin');f.locator('select[name=slot]').select_option(label=info['label']);submit(f);check('Confirmar la captura del origen' in page.inner_text('body'),'Central prepares exact source and receiver review without capturing content')
        check(form('cloneCapture').locator('button').is_disabled(),'capture is disabled until the owner opens a real local window')
        operation=fixture({'action':'clone_ui_info'})['operations'][0]['operation'];operation_page=global_page+'&clone=operation&operation='+operation
        go(connector+'&screen=window');f=form('prepareWindow');f.locator('input[name=private_path]').fill(info['maintenance'])
        for field in ['private_confirmed','writers_stopped','recovery_verified','set_offline']:f.locator('input[name='+field+']').check()
        submit(f,False);go(operation_page);check(not form('cloneCapture').locator('button').is_disabled(),'fresh local offline/quiescence/recovery consent enables the capture review')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: cloning source review fits administrator');page.screenshot(path=str(output/f'cloning-review-{width}.png'),full_page=True)
        page.set_viewport_size({'width':1440,'height':1000});submit(form('cloneCapture'));check(fixture({'action':'clone_ui_worker'})['state']=='exported','installed common cron captures and encrypts the actual Joomla source')
        go(operation_page);submit(form('cloneReceive'))
        for _ in range(40):
            progress=fixture({'action':'clone_ui_worker'})
            if progress['state']=='review':break
            check(progress['state'] in ['receiving','staging'],'receiver continues bounded read-only staging before import')
        else:raise AssertionError('receiver did not reach artifact review')
        go(operation_page);check('Confirmar la creación privada' in page.inner_text('body') and not form('cloneCreate').locator('input[name=confirmed]').is_checked(),'received real content requires a separate unchecked creation confirmation')
        check(not fixture({'action':'clone_ui_info'})['stored_secret'],'Central stores no target DB password during the complete administrator flow');submit(form('cloneCreate'))
        for _ in range(10):
            progress=fixture({'action':'clone_ui_worker'})
            if progress['state']=='complete':break
            check(progress['state'] in ['extracted','imported','verifying'],'creation advances only through acknowledged CLI phases')
        else:raise AssertionError('private clone did not verify')
        go(operation_page);check('Copia privada verificada' in page.inner_text('body'),'Central displays verified completion of the real private clone')
        boot=fixture({'action':'clone_ui_boot','operation':operation});check(boot['administrator'] and boot['password'] and boot['offline'] and boot['mail_disabled'] and boot['monitor_extensions']==0,'known disposable copy boots independently after the full UI/CLI flow')
        go(local+'&clone=history');check(page.locator('[data-clone-local=history] tbody tr').count()==2,'local history lists independent source and receiver roles in compact rows')
        row=page.locator('tbody tr').filter(has_text='Receptor');row.get_by_role('link',name='Entrar').click();page.wait_for_load_state('networkidle');check(page.locator('[data-clone-local=operation]').count()==1,'local history enters one operation instead of stacking workflows')
        f=page.locator('form').filter(has=page.locator('button',has_text='Ver acceso propio'));submit(f);check(page.locator('[data-clone-local=access] code').inner_text()!='','new clone access is revealed only through the local owner POST')
        submit(form('cloneRetireAccess'));check(page.locator('[data-clone-local=history]').count()==1,'owner can retire initial credentials from the history after saving them')
        go(global_page);page.screenshot(path=str(output/'cloning-central-list.png'),full_page=True);check(page.locator('[data-clone-stage=list] tbody tr').count()==1,'Central returns to its compact one-line operation directory')
    finally:fixture({'action':'clone_ui_cleanup'})
