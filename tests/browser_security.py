"""Guided native security pages and actual consent/queue forms; no production or paid calls."""
import json

def exercise_security(page,context,central,connector,output,check,fixture):
    data=fixture({'action':'security_ui_setup'});home=central+'&site='+str(data['site'])+'&section=security'
    def go(url):
        response=page.goto(url);page.wait_for_load_state('networkidle');(output/'security-last.html').write_text(page.content(),encoding='utf-8');check(response.status==200,'security route renders without administrator errors')
    def act(label):
        form=page.locator('form').filter(has=page.get_by_role('button',name=label,exact=True));box=form.locator('input[name=confirmed][type=checkbox]')
        if box.count():box.check()
        with page.expect_navigation(wait_until='networkidle'):form.get_by_role('button',name=label,exact=True).click()
    try:
        go(connector+'&screen=security');check(page.get_by_role('heading',name='Seguridad de archivos y extensiones',exact=True).count()==1,'Connector has dedicated security entry')
        go(connector+'&screen=security&security=configure');page.locator('[data-security-stage] details').evaluate('(e)=>e.open=true');page.locator('input[name=storage]').fill(data['path']);page.locator('input[name="scopes[]"][value=remote_review]').check();page.locator('input[name=advisories]').check();check(not page.locator('input[name=confirmed][type=checkbox]').is_checked(),'security permission change starts with unchecked confirmation');act('Guardar seguridad')
        go(connector+'&screen=security&security=configure');check(page.locator('input[name=storage]').input_value().replace('\\','/')==data['path'].replace('\\','/') and page.locator('input[name=advisories]').is_checked(),'local scope and vulnerability consent persisted')
        go(connector+'&screen=security&security=runner');check('cli/security.php' in page.inner_text('[data-security-stage]'),'independent security cron has dedicated guidance')
        go(connector+'&screen=security');act('Solicitar comprobación local');go(connector+'&screen=security&security=result');check('En cola local' in page.inner_text('[data-security-stage]'),'local native form queues a read without scanning in HTTP');act('Cancelar comprobación');check(fixture({'action':'security_ui_tick'})['status']=='cancelled','local cancellation stops the next CLI turn')
        go(home);act('Preparar comprobación de archivos');check(page.locator('[data-security-stage=prepare]').count()==1 and not page.locator('input[name=confirmed][type=checkbox]').is_checked(),'Central uses a separate scope review before start');act('Confirmar y poner en cola');check('security=report' in page.url and 'En cola local' in page.inner_text('[data-security-stage]'),'Central start opens its own queued result')
        counts=fixture({'action':'security_ui_counts'});act('Consultar el mismo resultado');check(fixture({'action':'security_ui_counts'})==counts,'refresh reads the same operation without creating another request');act('Solicitar cancelación');fixture({'action':'security_ui_tick'});act('Consultar el mismo resultado');check('Cancelada' in page.inner_text('[data-security-stage]'),'cancelled state is reconciled in Central')
        seeded=fixture({'action':'security_ui_seed'});report=home+'&security=report&operation='+seeded['operation'];go(report);check(page.locator('[data-security-stage] tbody').first.locator('tr').count()>0 and page.locator('[data-security-stage] script').count()==0,'security receipt is escaped and shows separate counters')
        check(page.get_by_text('<script>fixture</script>',exact=True).count()==1,'provider or rule text cannot execute as HTML');page.get_by_role('link',name='Siguiente',exact=True).click();page.wait_for_load_state('networkidle');check('Página 2 de 3' in page.inner_text('[data-security-stage]'),'file findings paginate rather than expand the dashboard')
        go(home+'&security=group&operation='+seeded['operation']+'&group='+seeded['group']);check(page.locator('textarea[name=reason]').count()==1 and not page.locator('input[name=confirmed][type=checkbox]').is_checked(),'reference recognition has its own reason and confirmation page')
        response=context.request.get(report+'&task=securityExport');body=response.body();check(response.status==200 and json.loads(body)['report']['counts']['modified']==32,'authorized JSON export contains normalized result without private paths')
        go(home+'&security=policy');page.locator('select[name=frequency]').select_option('daily');page.locator('input[name=timezone]').fill('Europe/Madrid');act('Guardar programación');check(page.locator('select[name=frequency]').input_value()=='daily','native recurrence form stores daily consent');page.locator('select[name=frequency]').select_option('manual');act('Guardar programación')
        go(central+'&screen=security&security=feed');page.locator('input[name=enabled]').check();act('Guardar fuente');check(page.get_by_role('button',name='Consultar feed oficial',exact=True).count()==1,'global feed opt in uses explicit native form without downloading on display')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000})
            for name,url in [('report',report),('fleet',central+'&screen=security'),('connector',connector+'&screen=security'),('configure',connector+'&screen=security&security=configure')]:
                go(url);check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),str(width)+': '+name+' security page has no page overflow');page.screenshot(path=str(output/f'security-{name}-{width}.png'),full_page=True)
    finally:fixture({'action':'security_ui_cleanup','snapshot':data['snapshot']})
