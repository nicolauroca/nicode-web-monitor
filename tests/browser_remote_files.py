"""File editing and exact restore using administrator forms and separate installed CLI."""

def exercise_files(page, context, base, central, connector, output, check, fixture):
    info=fixture({'action':'files_ui_begin'})
    def go(url):
        page.goto(url);page.wait_for_load_state('networkidle')
    def form(task):return page.locator('form').filter(has=page.locator('input[name=task][value="'+task+'"]'))
    def submit(f):
        f.locator('input[name=confirmed]').check()
        with page.expect_navigation(wait_until='networkidle'):f.locator('button').click()
    def finish():
        f=form('filesConfirm');check(f.count()==1,'file review includes its confirmation form');check(not f.locator('input[name=confirmed]').is_checked(),'file effect requires a separate unchecked confirmation');submit(f)
        check(fixture({'action':'files_ui_worker'})['state']=='verifying','installed file CLI performs one replacement')
        check(fixture({'action':'files_ui_worker'})['state']=='complete','separate CLI invocation verifies file bytes')
        page.reload();page.wait_for_load_state('networkidle');check('Archivo verificado' in page.inner_text('body'),'Central displays verified native file result')
    try:
        go(connector+'&screen=files&files=scope');f=form('saveFileConsent');f.locator('input[name="roots[]"][value="'+info['root']+'"]').check();f.locator('input[name=write]').check();submit(f)
        check('1 carpetas autorizadas' in page.inner_text('body'),'owner approves only its chosen file root')
        for cap in ['files','filemanage']:
            go(connector+'&screen=advanced');f=form('maintenancePermission').filter(has=page.locator('input[name=capability][value="'+cap+'"]'));submit(f)
            go(central+'&site='+str(info['site'])+'&section=connection');f=form('acceptCapability').filter(has=page.locator('input[name=capability][value="'+cap+'"]'));submit(f)
        go(connector+'&screen=window');f=form('prepareWindow');f.locator('input[name=private_path]').fill(info['private'])
        for field in ['private_confirmed','writers_stopped','recovery_verified','set_offline']:f.locator('input[name='+field+']').check()
        with page.expect_navigation(wait_until='networkidle'):f.locator('button').click()
        filebase=central+'&site='+str(info['site'])+'&section=files';go(filebase)
        check(page.locator('[data-files-stage=roots]').count()==1,'file roots open as an independent site page')
        page.get_by_role('link',name='customerqaui',exact=False).click();page.wait_for_load_state('networkidle')
        check('customerqaui' not in page.url,'folder names are encrypted in actor-bound navigation cursors')
        page.get_by_role('link',name='Abrir',exact=True).click();page.wait_for_load_state('networkidle');check('body { color: black; }' in page.inner_text('body'),'file read displays escaped source text')
        page.get_by_role('link',name='Editar este archivo',exact=True).click();page.wait_for_load_state('networkidle');f=form('filesPrepare');new='body { color: blue; }\n/* <script>window.editorMustNotRun=1</script> */\n';f.locator('textarea[name=text]').fill(new);submit(f)
        check('Pendiente de confirmación' in page.inner_text('body') and fixture({'action':'files_ui_info'})['text']=='body { color: black; }\n','review has no file effects')
        check(page.evaluate('window.editorMustNotRun') is None,'edited source is displayed as inert text')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: file review fits administrator');page.screenshot(path=str(output/f'files-review-{width}.png'),full_page=True)
        page.set_viewport_size({'width':1440,'height':1000});finish();check(fixture({'action':'files_ui_info'})['text']==new,'file CLI installs exact reviewed source')
        page.get_by_text('Restaurar el contenido anterior',exact=True).click();submit(form('filesRestore'));check('Restauración de una copia previa' in page.inner_text('body'),'restoration has its own new review');finish();check(fixture({'action':'files_ui_info'})['text']=='body { color: black; }\n','reviewed restoration returns original exact content')
        go(filebase);page.get_by_role('link',name='customerqaui',exact=False).click();page.wait_for_load_state('networkidle');page.get_by_role('link',name='Abrir',exact=True).click();page.wait_for_load_state('networkidle');page.get_by_role('link',name='Editar este archivo',exact=True).click();page.wait_for_load_state('networkidle')
        large='/* '+('á'*6000)+' */\nbody { color: green; }\n';f=form('filesPrepare');f.locator('textarea[name=text]').fill(large);submit(f);finish();check(fixture({'action':'files_ui_info'})['text']==large,'authenticated file JSON above 8 KiB preserves exact UTF-8 bytes')
        page.get_by_text('Restaurar el contenido anterior',exact=True).click();submit(form('filesRestore'));finish();check(fixture({'action':'files_ui_info'})['text']=='body { color: black; }\n','large UTF-8 file also restores through a separately confirmed plan')
        go(connector+'&screen=files&files=backups');page.get_by_role('link',name='Abrir copia previa',exact=False).first.click();page.wait_for_load_state('networkidle');check(page.locator('textarea[readonly]').input_value()!='','local owner can recover original content without opening Central')
        go(filebase);page.get_by_role('link',name='customerqaui',exact=False).click();page.wait_for_load_state('networkidle');page.get_by_role('link',name='Abrir',exact=True).click();page.wait_for_load_state('networkidle');page.get_by_role('link',name='Editar este archivo',exact=True).click();page.wait_for_load_state('networkidle')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: file editor fits administrator');page.screenshot(path=str(output/f'files-editor-{width}.png'),full_page=True)
        page.set_viewport_size({'width':1440,'height':1000});f=form('filesPrepare');f.locator('textarea[name=text]').fill('body { color: red; }\n');submit(f);submit(form('filesCancel'));check('Cancelado antes de efectos' in page.inner_text('body') and fixture({'action':'files_ui_info'})['queued']==0,'administrator can cancel a reviewed file change before effects')
        go(connector+'&screen=files');check(page.locator('[data-files-local=overview]').count()==1,'local owner has its own permissions and pending page')
    finally:fixture({'action':'files_ui_cleanup'})
