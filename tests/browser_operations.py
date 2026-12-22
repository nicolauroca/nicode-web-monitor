"""Native administrator pages and self-monitoring capability exchange; no remote writes."""
from browser_central_navigation import enter_site
from pathlib import Path
import json,subprocess,zipfile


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
    page.locator('select[name=format]').select_option('html')
    with page.expect_download() as downloaded:
        page.get_by_role('button',name='Descargar informe',exact=True).click()
    report=downloaded.value
    destination=output/'site-report.html';report.save_as(str(destination))
    text=destination.read_text(encoding='utf-8')
    check('data:font/ttf;base64,' in text and '<!doctype html>' in text,'printable report is an autonomous HTML document with embedded brand font')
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
        for screen in ['extensions','reports','jobs','distribution','packages']:
            page.goto(central+'&screen='+screen);page.wait_for_load_state('networkidle')
            check(page.locator('.nwm-central').count()==1 and 'An error has occurred' not in page.inner_text('body'),f'{width}: global {screen} renders')
            check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: global {screen} fits viewport')
        page.screenshot(path=str(output/f'operations-{width}.png'),full_page=True)


def exercise_deployment_ui(page,context,base,central,connector,output,check,site,php):
    """Synthetic package only, explicit disposable fixture; restore config and remove installed fixture."""
    from browser_dashboard import open_toolbar
    package=output/'ui-deployment.zip'
    with zipfile.ZipFile(package,'w') as archive:
        archive.writestr('nwmdeployqaui.xml','<extension type="plugin" group="system" method="upgrade"><name>nwmdeployqaui</name><version>1.0.0</version><files><filename plugin="nwmdeployqaui">nwmdeployqaui.php</filename></files></extension>')
        archive.writestr('nwmdeployqaui.php',"<?php defined('_JEXEC') or die;")
    config=site/'configuration.php';original=config.read_bytes();mode=config.stat().st_mode
    try:
        config.chmod(0o600)
        reset=subprocess.run([str(php),str(Path(__file__).with_name('deployment_ui_cleanup.php')),str(site),'--allow-disposable-writes'],text=True,capture_output=True,timeout=60)
        (output/'deployment-cleanup-start.txt').write_text(reset.stdout+reset.stderr,encoding='utf-8')
        if reset.returncode:raise AssertionError('Previous synthetic deployment could not be reconciled or cancelled')
        page.set_viewport_size({'width':1440,'height':1000})
        page.goto(connector+'&screen=advanced');page.wait_for_load_state('networkidle')
        grant=page.locator('form').filter(has=page.locator('input[name=capability][value=deployments]')).filter(has=page.locator('input[name=allow][value="1"]'))
        grant.locator('input[name=confirmed]').check();grant.locator('button').click();page.wait_for_load_state('networkidle')
        enter_site(page,central,'connection')
        form=page.locator('form').filter(has=page.locator('input[value=acceptCapability]')).filter(has=page.locator('input[name=capability][value=deployments]'))
        check(form.count()==1,'deployment authorization is distinct from inventory and ordinary updates')
        form.locator('input[name=confirmed]').check();form.locator('button').click();page.wait_for_load_state('networkidle')
        page.goto(connector+'&screen=window');page.wait_for_load_state('networkidle')
        window=page.locator('form').filter(has=page.locator('input[value=prepareWindow]'))
        window.locator('select[name=deployment_minutes]').select_option('60')
        for field in ['private_confirmed','writers_stopped','recovery_verified','set_offline']:window.locator('input[name='+field+']').check()
        window.locator('button').click();page.wait_for_load_state('networkidle')
        check('Ventana local preparada' in page.inner_text('body') or 'Ventanas locales preparadas' in page.inner_text('body'),'local maintenance window is explicitly armed before deployment preparation')
        expired=subprocess.run([str(php),str(Path(__file__).with_name('deployment_fixture.php')),str(site),'--allow-disposable-writes'],input=json.dumps({'action':'expire_core_window'}),text=True,capture_output=True,timeout=30)
        if expired.returncode:raise AssertionError('Cannot establish expired-core/active-deployment fixture')
        page.goto(connector+'&screen=window');page.wait_for_load_state('networkidle');close=page.locator('form').filter(has=page.locator('input[value=closeWindow]'))
        check(close.count()==1,'long deployment authority remains locally revocable after the core window expires')
        close.locator('button').click();page.wait_for_load_state('networkidle');check(page.locator('input[value=closeWindow]').count()==0 and 'Distribución de paquetes: cerrada' in page.inner_text('body'),'local close clears the still-active long deployment window')
        window.locator('select[name=deployment_minutes]').select_option('60')
        for field in ['private_confirmed','writers_stopped','recovery_verified','set_offline']:window.locator('input[name='+field+']').check()
        window.locator('button').click();page.wait_for_load_state('networkidle')
        page.goto(central+'&screen=packages&stage=upload');page.wait_for_load_state('networkidle')
        upload=page.locator('form').filter(has=page.locator('input[value=artifactUpload]'))
        upload.locator('input[name=label]').fill('Browser synthetic deployment')
        upload.locator('input[name=package]').set_input_files(str(package))
        fields={'evidence':'https://vendor.example.invalid/compatibility','joomla_min':'5.4.0','joomla_max':'7.0.0','php_min':'8.3.0','php_max':'8.6.0','mysql_min':'8.0.13','mariadb_min':'10.4.0'}
        for key,value in fields.items():upload.locator('input[name='+key+']').fill(value)
        upload.locator('input[name=confirmed]').check();upload.get_by_role('button',name='Analizar y guardar sin autorizar').click();page.wait_for_load_state('networkidle')
        check(page.locator('[data-package-review]').count()==1 and 'Pendiente de aprobación' in page.inner_text('body'),'upload opens a separate unapproved code review')
        review_url=page.url
        approve=page.locator('form').filter(has=page.locator('input[value=artifactApprove]'))
        check(not approve.locator('input[name=confirmed]').is_checked(),'code approval starts unchecked and separate from upload')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: code review fits viewport');page.screenshot(path=str(output/f'package-review-{width}.png'),full_page=True)
        # Restore the interaction viewport after presentation checks. Native Atum
        # requires JavaScript to collapse its large toolbar on narrow screens.
        page.set_viewport_size({'width':1440,'height':1000})
        approve.locator('input[name=confirmed]').check();approve.locator('button').click();page.wait_for_load_state('networkidle')
        check('Archivo aprobado' in page.inner_text('body'),'root reviews and approves exact package before choosing destinations')
        page.get_by_role('link',name='Elegir destinos y revisar compatibilidad',exact=True).click();page.wait_for_load_state('networkidle')
        check('Elegir destinos' in page.inner_text('body'),'approved review opens independent target selection')
        artifact=page.url.split('artifact=')[1].split('&')[0]
        selection=page.locator('form').filter(has=page.locator('input[value=deploymentCreate]'))
        chosen=selection.get_by_role('checkbox',name='Incluir Self monitored central',exact=True);chosen.check();target=chosen.get_attribute('value')
        selection.locator('select[name=pilot]').select_option(target);selection.locator('input[name=confirmed]').check();selection.locator('button').click();page.wait_for_load_state('networkidle')
        campaign_url=page.url
        check('Revisión de destinos' in page.inner_text('body'),'selection freezes a campaign before execution approval')
        process=page.get_by_role('button',name='Procesar siguiente revisión o consultar resultado',exact=True)
        process.click();page.wait_for_load_state('networkidle')
        (output/'deployment-review.html').write_text(page.content(),encoding='utf-8')
        page.screenshot(path=str(output/'deployment-review.png'),full_page=True)
        check('Listo para confirmar' in page.inner_text('body'),'self-monitoring preparation works without DNS or technical token fields')
        approval=page.locator('form').filter(has=page.locator('input[value=deploymentApprove]'))
        check(not approval.locator('input[name=confirmed]').is_checked(),'execution approval is a separate unchecked confirmation')
        token=approval.locator('input[type=hidden]').last.get_attribute('name');campaign=page.url.split('campaign=')[1].split('&')[0]
        rejected=context.request.post(page.url,form={'task':'deploymentApprove','campaign':campaign,'review_hash':'0'*64,'confirmed':'1',token:'1'})
        check('No se ha confirmado la solicitud' in rejected.text(),'server rejects altered deployment review hash')
        page.goto(campaign_url);page.wait_for_load_state('networkidle')
        approval=page.locator('form').filter(has=page.locator('input[value=deploymentApprove]'));approval.locator('input[name=confirmed]').check();approval.locator('button').click();page.wait_for_load_state('networkidle')
        process.click();page.wait_for_load_state('networkidle')
        (output/'deployment-queue.html').write_text(page.content(),encoding='utf-8')
        worker=site/'administrator/components/com_nicodeconnector/cli/maintenance.php'
        statuses=[]
        for _ in range(2):
            run=subprocess.run([str(php),str(worker)],text=True,capture_output=True,timeout=60)
            (output/f'deployment-worker-{_}.txt').write_text(run.stdout+run.stderr,encoding='utf-8')
            if run.returncode:raise AssertionError('installed deployment worker unavailable')
            statuses.append(json.loads(run.stdout)['operations'][0]['status'])
        check(statuses==['uncertain','verified'],'real UI-approved package executes once and verifies through fresh installed CLI')
        for _ in range(2):process.click();page.wait_for_load_state('networkidle')
        check(page.get_by_role('button',name='Continuar distribución',exact=True).count()==1,'rollout stops for explicit functional pilot review')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});page.goto(campaign_url);page.wait_for_load_state('networkidle')
            check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: deployment campaign fits viewport')
            if width<600:check(page.locator('.nwm-deployment-results').evaluate('(el)=>el.scrollWidth>el.clientWidth && el.querySelector("td").getBoundingClientRect().width>=120'),f'{width}: deployment columns stay readable inside a scrollable region')
            page.screenshot(path=str(output/f'deployment-{width}.png'),full_page=True)
        page.set_viewport_size({'width':1440,'height':1000});continuation=page.locator('form').filter(has=page.locator('input[value=deploymentContinue]'));continuation.locator('input[name=confirmed]').check();continuation.locator('button').click();page.wait_for_load_state('networkidle');process.click();page.wait_for_load_state('networkidle')
        check('Lote procesado' in page.inner_text('body'),'completed pilot-only campaign closes without hidden additional targets')
        page.goto(central+'&screen=packages');page.wait_for_load_state('networkidle');page.get_by_text('Gestionar archivos privados del catálogo',exact=True).click()
        retire=page.locator('form').filter(has=page.locator('input[name=artifact][value="'+artifact+'"]'));retire.locator('input[name=confirmed]').check();retire.locator('button').click();page.wait_for_load_state('networkidle')
        check('Archivo privado retirado' in page.inner_text('body'),'completed archive can be retired while preserving history')
    finally:
        config.chmod(0o600);config.write_bytes(original);config.chmod(mode)
        cleanup=subprocess.run([str(php),str(Path(__file__).with_name('deployment_ui_cleanup.php')),str(site),'--allow-disposable-writes'],text=True,capture_output=True,timeout=60)
        (output/'deployment-cleanup-end.txt').write_text(cleanup.stdout+cleanup.stderr,encoding='utf-8')
        if cleanup.returncode:raise AssertionError('Synthetic deployment UI cleanup failed')
