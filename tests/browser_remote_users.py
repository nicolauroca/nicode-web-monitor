"""Scoped user CRUD through native administrator forms and independent installed CLI."""
import secrets
from browser_central_navigation import enter_site

def exercise_users(page,context,base,central,connector,output,check,fixture):
    info=fixture({'action':'users_ui_info'});name='nwm_qa_users_ui_'+secrets.token_hex(5)
    def go(url):page.goto(url);page.wait_for_load_state('networkidle')
    def submit(form):
        form.locator('input[name=confirmed]').check()
        with page.expect_navigation(wait_until='networkidle'):form.locator('button').last.click()
    def form(task):return page.locator('form').filter(has=page.locator('input[name=task][value="'+task+'"]'))
    def finish():
        review=form('usersConfirm');check(review.count()==1 and not review.locator('input[name=confirmed]').is_checked(),'mutation approval is separate and initially unchecked')
        submit(review);check('En cola del Conector' in page.inner_text('body'),'HTTP confirmation queues without changing accounts in the browser request')
        check(fixture({'action':'users_ui_worker'})['state']=='verifying','installed CLI executes the reviewed native user change')
        check(fixture({'action':'users_ui_worker'})['state']=='complete','another installed CLI process verifies the user change')
        page.reload();page.wait_for_load_state('networkidle');check('Cambio verificado' in page.inner_text('body'),'Central displays verified native outcome')
    try:
        go(connector+'&screen=users&users=scope');setup=form('saveUserConsent')
        for field in ['share','names','emails']:setup.locator('input[name='+field+']').check()
        for group in ['2','3']:setup.locator('input[name="groups[]"][value="'+group+'"]').check()
        for action in ['create','edit','block','unblock','groups','reset_required','delete']:setup.locator('input[name="actions[]"][value="'+action+'"]').check()
        submit(setup);check('Permisos o intento de usuarios registrados' in page.inner_text('body'),'Source root explicitly chooses groups, personal data and permitted actions')
        go(connector+'&screen=advanced')
        for cap in ['users','usermanage']:
            grant=page.locator('form').filter(has=page.locator('input[name=capability][value="'+cap+'"]')).filter(has=page.locator('input[name=allow][value="1"]'));submit(grant)
        enter_site(page,central,'connection')
        for cap in ['users','usermanage']:
            accept=page.locator('form').filter(has=page.locator('input[name=task][value=acceptCapability]')).filter(has=page.locator('input[name=capability][value="'+cap+'"]'));submit(accept)
        userbase=central+'&site='+str(info['site'])+'&section=users';go(userbase)
        check(page.locator('[data-users-stage=list]').count()==1,'scoped directory opens as its own site section')
        page.get_by_role('link',name='Crear cuenta',exact=True).click();page.wait_for_load_state('networkidle');create=form('usersPrepare')
        create.locator('input[name=username]').fill(name);create.locator('input[name=name]').fill('QA browser account');create.locator('input[name=email]').fill(name+'@example.invalid');create.locator('input[name="groups[]"][value="2"]').check();submit(create)
        check('Pendiente de confirmación' in page.inner_text('body') and fixture({'action':'users_ui_counts'})['users']==0,'preparation has not created a real account')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: user review fits page');page.screenshot(path=str(output/f'users-review-{width}.png'),full_page=True)
        page.set_viewport_size({'width':1440,'height':1000});finish();check(fixture({'action':'users_ui_counts'})['users']==1,'one approved preparation creates exactly one account')
        def detail():
            go(userbase);page.get_by_role('link',name='Entrar en '+name,exact=True).click();page.wait_for_load_state('networkidle')
        detail();check('Bloqueado' in page.inner_text('body'),'new user starts blocked')
        for action,title in [('edit','Editar nombre y correo'),('groups','Cambiar grupos'),('unblock','Habilitar acceso'),('block','Bloquear acceso'),('delete','Eliminar cuenta')]:
            page.get_by_role('link',name=title,exact=False).click();page.wait_for_load_state('networkidle');prepare=form('usersPrepare')
            if action=='edit':prepare.locator('input[name=name]').fill('QA browser renamed');prepare.locator('input[name=email]').fill('changed_'+name+'@example.invalid')
            if action=='groups':prepare.locator('input[name="groups[]"][value="2"]').uncheck();prepare.locator('input[name="groups[]"][value="3"]').check()
            submit(prepare);finish()
            if action!='delete':detail()
        check(fixture({'action':'users_ui_counts'})['users']==0,'native delete removes only the owned reviewed test account')
        go(userbase);search=form('usersSearch');search.locator('input[name=search]').fill('private_email@example.invalid');search.locator('button').click();page.wait_for_load_state('networkidle');check('private_email' not in page.url and 'example.invalid' not in page.url,'personal directory searches never enter the administrator URL')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});go(userbase);check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: directory fits page');go(connector+'&screen=users');check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: Source user settings fit page')
        page.set_viewport_size({'width':1440,'height':1000})
    finally:fixture({'action':'users_ui_cleanup'})
