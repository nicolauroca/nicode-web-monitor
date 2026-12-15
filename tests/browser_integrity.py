"""Core integrity Atum flow, synthetic reference, actual local scan CLI; no site file changes."""
def exercise_integrity(page,context,central,connector,output,check,fixture):
    root=str((output/'integrity-private').resolve());data=fixture({'action':'integrity_ui_setup','storage':root});home=central+'&site='+str(data['site'])+'&section=integrity'
    def go(url):
        page.goto(url);page.wait_for_load_state('networkidle');(output/'integrity-last.html').write_text(page.content(),encoding='utf-8')
    def act(label):
        form=page.locator('form').filter(has=page.get_by_role('button',name=label,exact=True));box=form.locator('input[name=confirmed][type=checkbox]')
        if box.count():box.check()
        with page.expect_navigation(wait_until='networkidle'):form.get_by_role('button',name=label,exact=True).click()
    def f(action):return fixture({'action':action,'storage':root})
    try:
        check(context.request.get(central+'&task=integrity').status==403 and context.request.post(central,form={'task':'integrity','action':'start','id':data['site']}).status==403,'integrity mutations require POST and Joomla CSRF')
        go(connector+'&screen=integrity');check(not page.locator('input[name=confirmed]').is_checked(),'local private storage and outgoing version consent starts unchecked')
        page.get_by_text('Almacenamiento privado',exact=True).click();page.locator('input[name=storage]').fill(data['storage']);act('Preparar comprobaciones de integridad');check(page.get_by_text('Ejecutor preparado.',exact=True).count()==1,'local root prepares scan without an offline maintenance window');f('integrity_ui_reference')
        go(central+'&site='+str(data['site'])+'&section=tools');page.get_by_role('link',name='Integridad del núcleo',exact=False).click();page.wait_for_load_state('networkidle');check(page.get_by_role('heading',name='Integridad del núcleo',exact=True).count()==1,'site tools opens a separate integrity page')
        check(not page.locator('input[name=confirmed][type=checkbox]').is_checked(),'new observation requires explicit fresh confirmation');act('Solicitar nueva comprobación');check(page.get_by_text('En cola local',exact=True).count()==1,'browser only queues read work');go(home);check(page.get_by_text('En cola local',exact=True).count()==1,'GET navigation does not execute queued scan')
        f('integrity_ui_worker');f('integrity_ui_worker');act('Consultar progreso');check(page.get_by_text('Comprobación completada',exact=True).count()==1,'independent CLI completes a paginated observation');check(page.get_by_text('81 requieren revisión',exact=True).count()==1,'missing official-path fixtures require review instead of green result')
        check(page.get_by_role('table').locator('tbody tr').count()==10,'findings are paginated in groups of ten');page.get_by_role('link',name='Siguiente →',exact=True).click();page.wait_for_load_state('networkidle');check(page.get_by_role('table').locator('tbody tr').count()==10,'pagination reaches the next findings without another scan')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});go(home);check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),str(width)+': long relative core paths do not overflow the page');page.screenshot(path=str(output/f'integrity-central-{width}.png'),full_page=True)
            go(connector+'&screen=integrity');check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),str(width)+': local integrity settings remain usable');page.screenshot(path=str(output/f'integrity-connector-{width}.png'),full_page=True)
        go(home);act('Solicitar nueva comprobación');f('integrity_ui_revoke');f('integrity_ui_worker');go(connector+'&screen=integrity');check(page.get_by_role('button',name='Cancelar comprobación local',exact=True).count()==0,'revoked scan is terminal locally');go(home);act('Consultar progreso');check(page.get_by_role('alert').count()>=1,'revocation produces a visible diagnostic without replacing cached coverage with success')
    finally:f('integrity_ui_cleanup')
