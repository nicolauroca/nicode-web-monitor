"""Native administrator pages and self-monitoring capability exchange; no remote writes."""
from browser_central_navigation import enter_site


def exercise_operations(page,context,base,central,connector,output,check):
    page.set_viewport_size({'width':1440,'height':1000})
    page.goto(connector+'&screen=advanced');page.wait_for_load_state('networkidle')
    grant=page.locator('form').filter(has=page.locator('input[name=capability][value=actions]')).filter(has=page.locator('input[name=allow][value="1"]'))
    grant.locator('input[name=confirmed]').check();grant.locator('button').click();page.wait_for_load_state('networkidle')
    check('Autorización enviada a Central' in page.inner_text('body'),'local Conector sends a verified capability without technical secret fields')
    enter_site(page,central,'connection')
    accept=page.locator('form').filter(has=page.locator('input[value=acceptCapability]')).filter(has=page.locator('input[name=capability][value=actions]'))
    check(accept.count()==1,'Central displays pending capability before activating maintenance')
    accept.locator('input[name=confirmed]').check();accept.locator('button').click();page.wait_for_load_state('networkidle')
    check('Aceptada en Central' in page.inner_text('body'),'Central accepts capability with separate confirmation')
    page.goto(connector+'&screen=actions');page.wait_for_load_state('networkidle')
    page.locator('input[name="allowed[]"][value=config_read]').check()
    page.get_by_role('button',name='Guardar permisos',exact=True).click();page.wait_for_load_state('networkidle')
    enter_site(page,central)
    site_url=page.url.split('&section=')[0]
    page.locator('.nwm-site-tabs').get_by_role('link',name='Más herramientas',exact=True).click();page.wait_for_load_state('networkidle')
    page.get_by_role('link',name='Acciones Cachés y opciones permitidas',exact=False).click();page.wait_for_load_state('networkidle')
    page.get_by_role('button',name='Consultar configuración permitida',exact=True).click();page.wait_for_load_state('networkidle')
    check(page.locator('input[name=revision]').count()==1,'self-monitoring configuration preview works in process without DNS')
    check(page.locator('input[name=secret],input[name=password],input[name=db]').count()==0,'configuration UI never renders database or application secrets')
    form=page.locator('form').filter(has=page.locator('input[value=actionApply]'))
    csrf=form.locator('input[type=hidden]').last.get_attribute('name')
    response=context.request.post(page.url,form={'task':'actionApply','id':page.url.split('site=')[1].split('&')[0],csrf:'1'})
    check(response.ok and 'No se ha confirmado la acción' in response.text(),'unconfirmed configuration action is rejected by server')
    page.goto(site_url+'&section=reports');page.wait_for_load_state('networkidle')
    with page.expect_download() as downloaded:
        page.get_by_role('button',name='Descargar informe imprimible',exact=True).click()
    report=downloaded.value
    destination=output/'site-report.html';report.save_as(str(destination))
    text=destination.read_text(encoding='utf-8')
    check('data:font/woff2;base64,' in text and '<!doctype html>' in text,'printable report is an autonomous HTML document with embedded brand font')
    check('<script' not in text and '<iframe' not in text and '<link' not in text,'printable report contains no executable scripts or external styles')
    sections={'organization':'Organización del sitio','actions':'Acciones operativas','alerts':'Incidencias y recuperaciones','reports':'Informe del sitio','advisories':'Avisos de seguridad de Joomla','availability':'Disponibilidad pública'}
    for width in [1440,390,320]:
        page.set_viewport_size({'width':width,'height':1000})
        for section,title in sections.items():
            page.goto(site_url+'&section='+section);page.wait_for_load_state('networkidle')
            check(page.locator('.nwm-central').count()==1 and 'An error has occurred' not in page.inner_text('body'),f'{width}: {section} renders without native error')
            check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: {section} fits viewport')
        for screen in ['actions','window','backup','public','distribution']:
            page.goto(connector+'&screen='+screen);page.wait_for_load_state('networkidle')
            check(page.locator('.nwm-connector').count()==1 and 'An error has occurred' not in page.inner_text('body'),f'{width}: connector {screen} renders')
            check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: connector {screen} fits viewport')
        for screen in ['extensions','reports','jobs','distribution']:
            page.goto(central+'&screen='+screen);page.wait_for_load_state('networkidle')
            check(page.locator('.nwm-central').count()==1 and 'An error has occurred' not in page.inner_text('body'),f'{width}: global {screen} renders')
            check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: global {screen} fits viewport')
        page.screenshot(path=str(output/f'operations-{width}.png'),full_page=True)
