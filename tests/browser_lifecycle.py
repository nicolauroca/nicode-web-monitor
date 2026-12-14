"""Real local lifecycle plan, durable queue and independent CLI, on disposable self-monitoring Joomla."""
def exercise_lifecycle(page,context,central,connector,output,check,fixture):
    data=fixture({'action':'lifecycle_ui_setup','storage':str((output/'lifecycle-private').resolve())});home=central+'&screen=lifecycle'
    def go(url):
        page.goto(url);page.wait_for_load_state('networkidle');(output/'lifecycle-page-last.html').write_text(page.content(),encoding='utf-8')
    def act(label):
        form=page.locator('form').filter(has=page.get_by_role('button',name=label,exact=True));box=form.locator('input[type=checkbox][name=confirmed]')
        if box.count():box.check()
        with page.expect_navigation(wait_until='networkidle'):form.get_by_role('button',name=label,exact=True).click()
    def link(label):
        with page.expect_navigation(wait_until='networkidle'):page.get_by_role('link',name=label,exact=True).click()
    def f(action):return fixture({'action':action,'storage':data['storage']})
    try:
        go(central+'&screen=extensions');link('Activar, desactivar o desinstalar extensiones →')
        check(page.get_by_role('heading',name='Ciclo de extensiones',exact=True).count()==1,'lifecycle is discoverable under native Extensions navigation')
        check(context.request.get(central+'&task=lifecycle').status==403 and context.request.post(central,form={'task':'lifecycle','action':'create'}).status==403,'Central lifecycle mutations require POST and native CSRF')
        check(context.request.get(connector+'&task=saveLifecycleConsent').status==403 and context.request.post(connector,form={'task':'saveLifecycleConsent'}).status==403,'local lifecycle consent requires POST and native CSRF')
        go(connector+'&screen=lifecycle&stage=edit');check(page.locator('.nwm-breadcrumb [aria-current=page]').inner_text()=='Ciclo de extensiones','local lifecycle breadcrumb identifies the current section');check(not page.locator('input[name=dependencies_reviewed]').is_checked() and not page.locator('input[name=confirmed]').is_checked(),'local dependency review and authority confirmations are never preselected');page.locator('input[name=dependencies_reviewed]').check();act('Guardar permisos de extensiones')
        go(home+'&stage=unknown');check(page.get_by_text('Sección no disponible',exact=True).count()==1,'unknown lifecycle route offers a useful parent')
        go(home);act('Consultar extensiones permitidas');go(home+'&stage=select&intent=enable');check(page.locator('input[name="selection[]"]').count()==1,'selection includes only the locally authorized third-party fixture');page.locator('input[name="selection[]"]').check();act('Preparar selección marcada');batch_url=page.url
        check(int(f('lifecycle_ui_inspect')['enabled'])==0,'creating a lifecycle selection has no native state effects');act('Preparar siguiente destino');link('Revisar plan y resultado →');check(page.get_by_role('heading',name='Activar · Lifecycle UI fixture',exact=True).count()==1,'exact lifecycle plan opens independently from the batch list');check(int(f('lifecycle_ui_inspect')['enabled'])==0,'review and prerequisite reads leave the extension disabled');go(batch_url)
        check(not page.locator('input[name=confirmed]').is_checked(),'exact lifecycle batch approval requires a fresh unchecked confirmation');act('Confirmar y encolar planes revisados');check(int(f('lifecycle_ui_inspect')['enabled'])==0,'browser confirmation creates Jobs but never activates in the request');check(f('lifecycle_ui_jobs')['status']=='postchecking','real Central Jobs only queues the approved local lifecycle operation')
        check(f('lifecycle_ui_worker')['operations'][0]['status']=='verifying' and int(f('lifecycle_ui_inspect')['enabled'])==1,'installed independent CLI performs real native activation');check(f('lifecycle_ui_worker')['operations'][0]['status']=='complete','a second installed CLI verifies effects in a fresh process');check(f('lifecycle_ui_jobs')['status']=='complete','Central reads verified lifecycle success without repeating effects')
        fixture({'action':'lifecycle_ui_window','storage':data['storage'],'open':False});go(home);act('Consultar extensiones permitidas');go(home+'&stage=select&intent=uninstall');page.locator('input[name="selection[]"]').check();act('Preparar selección marcada');act('Preparar siguiente destino');link('Revisar plan y resultado →')
        check(page.get_by_text('Bloqueada',exact=True).count()==1 and page.get_by_text('Prepara una ventana manual vigente',exact=False).count()==1,'known window refusal explains the required local step instead of a generic failure')
        act('Cancelar antes de efectos');check(page.get_by_text('Cancelada',exact=True).count()>=1 and int(f('lifecycle_ui_inspect')['enabled'])==1,'unconfirmed preparation can be sealed cancelled and rendered without invented copy or execution proof')
        fixture({'action':'lifecycle_ui_window','storage':data['storage'],'open':True})
        go(home);act('Consultar extensiones permitidas');go(home+'&stage=select&intent=uninstall');page.locator('input[name="selection[]"]').check();act('Preparar selección marcada');act('Preparar siguiente destino');link('Revisar plan y resultado →');operation_url=page.url
        check(page.get_by_text('Desinstalar ejecuta los scripts del fabricante y puede eliminar datos. No hay rollback automático.',exact=False).count()==1,'destructive review explains script execution and possible data loss before confirmation')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});go(operation_url);check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),str(width)+': lifecycle review has no page overflow');page.screenshot(path=str(output/f'lifecycle-central-{width}.png'),full_page=True)
            go(connector+'&screen=lifecycle&stage=edit');check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),str(width)+': local lifecycle consent has no page overflow');page.screenshot(path=str(output/f'lifecycle-connector-{width}.png'),full_page=True)
        f('lifecycle_ui_revoke');go(connector+'&screen=lifecycle&stage=pending');check(page.get_by_role('button',name='Cancelar operación no iniciada',exact=True).count()==1,'local root can cancel a prepared operation after remote scope revocation');act('Cancelar operación no iniciada');go(operation_url);act('Consultar el resultado existente');check(page.get_by_text('Cancelada',exact=True).count()>=1 and int(f('lifecycle_ui_inspect')['enabled'])==1,'self-monitoring root reconciles cancellation after revocation without uninstalling or restoring remote authority')
    except Exception:
        (output/'lifecycle-failure.html').write_text(page.content(),encoding='utf-8');raise
    finally:f('lifecycle_ui_cleanup')
