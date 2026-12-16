"""Native quality navigation, forms, exports, paid selection review and local consent. No external paid calls."""
import io,json,re
from pypdf import PdfReader

def exercise_quality(page,context,central,connector,output,check,fixture):
    data=fixture({'action':'quality_ui_setup'});home=central+'&site='+str(data['site'])+'&section=quality'
    def go(url):
        response=page.goto(url);page.wait_for_load_state('networkidle');(output/'quality-last.html').write_text(page.content(),encoding='utf-8')
        check(response.status==200,'quality route renders without administrator errors')
    def act(label):
        form=page.locator('form').filter(has=page.get_by_role('button',name=label,exact=True));box=form.locator('input[name=confirmed][type=checkbox]')
        if box.count():box.check()
        with page.expect_navigation(wait_until='networkidle'):form.get_by_role('button',name=label,exact=True).click()
    try:
        check(context.request.get(central.split('/administrator/')[0]+'/administrator/components/com_nicodewebmonitor/cli/quality.php').status==403,'quality CLI cannot be invoked by an HTTP request')
        go(central+'&screen=quality&quality=runner');check(page.get_by_role('heading',name='Ejecutor independiente de Central',exact=True).count()==1,'dedicated runner page provides a real CLI heartbeat and hosting setup')
        fixture({'action':'quality_ui_runner'});go(central+'&screen=quality&quality=runner');check(page.get_by_text('Se han recibido ejecuciones recientes',exact=True).count()==1,'actual installed CLI produces the displayed completion heartbeat')
        check(context.request.get(home+'&task=qualityApprove').status==403 and context.request.post(home,form={'task':'qualityApprove'}).status==403,'quality mutation rejects GET and missing native CSRF')
        go(connector+'&screen=quality');check(page.locator('input[name="quality_allowed[]"]:checked').count()==0,'six local quality disclosures begin denied')
        for box in page.locator('input[name="quality_allowed[]"]').all():box.check()
        act('Guardar permisos de calidad web');go(home);check(page.get_by_role('heading',name='Calidad web',exact=True).count()==1,'site quality opens a separate guided page')
        go(central+'&screen=quality&quality=providers');page.get_by_role('link',name=re.compile('Lighthouse · PageSpeed')).click();page.wait_for_load_state('networkidle')
        check(page.locator('input[name=api_key]').input_value()=='' and not page.locator('input[name=confirmed]').is_checked(),'provider secret is blank and new authority starts unchecked')
        page.locator('input[name=enabled]').check();act('Guardar proveedor');check(page.locator('input[name=enabled]').is_checked() and page.locator('input[name=revision]').input_value()!='','provider saves in its dedicated native form')
        seeded=fixture({'action':'quality_ui_seed'});report=home+'&quality=report&report='+str(seeded['report'])
        go(report);check(page.locator('.nwm-q-score').count()==4 and page.get_by_text('Informe aportado por un operador.',exact=False).count()>0,'four Lighthouse categories and import provenance are visible')
        check(page.locator('.nwm-q-definition').inner_text().count('-10')==1,'comparison uses chronological measurement time even when older JSON imported later')
        page.get_by_role('link',name=re.compile('Rendimiento.*Ver comprobaciones')).click();page.wait_for_load_state('networkidle');check(page.locator('.nwm-quality .nwm-section-links>a').count()==15,'recommendations use a separate paginated category page')
        page.get_by_role('link',name=re.compile('<script>fixture')).click();page.wait_for_load_state('networkidle');check(page.locator('.nwm-quality script').count()==0 and '<script>fixture</script>' in page.inner_text('.nwm-quality'),'individual finding escapes provider text')
        go(home+'&quality=pages');page.get_by_role('link',name='Añadir página',exact=True).click();page.wait_for_load_state('networkidle');page.locator('input[name=label]').fill('Contacto');page.locator('input[name=path]').fill('/contacto');act('Guardar página');check(page.get_by_role('cell',name='/contacto',exact=True).count()==1,'native page editor creates a public path and returns to list')
        go(home+'&quality=plan');page.locator('input[name="pages[]"][value="0"]').check();page.locator('input[name="pages[]"]').last.uncheck()
        page.locator('input[name="devices[]"][value=desktop]').uncheck();act('Revisar selección →');check(page.get_by_role('heading',name='Revisar selección',exact=True).count()==1,'selection has a fixed separate review before enqueue')
        approval=page.locator('input[name=approval]').input_value();token=page.locator('form').filter(has=page.get_by_role('button',name='Confirmar y poner en cola',exact=True)).locator('input[type=hidden]').last.get_attribute('name')
        payload={'task':'qualityApprove','approval':approval,'review_hash':page.locator('input[name=review_hash]').input_value(),'confirmed':'1',token:'1'}
        act('Confirmar y poner en cola');before=fixture({'action':'quality_ui_counts'});context.request.post(home+'&quality=review',form=payload);after=fixture({'action':'quality_ui_counts'});check(before==after,'repeated native approval cannot create a duplicate batch')
        go(home+'&quality=queue');page.get_by_role('link',name='Ver prueba',exact=True).first.click();page.wait_for_load_state('networkidle');act('Cancelar antes de enviar');check(page.get_by_role('cell',name='Cancelada localmente',exact=True).count()>0,'queued audit cancellation returns the confirmed terminal state')
        go(home+'&quality=schedule');page.locator('select[name=frequency]').select_option('weekly');page.locator('select[name=timezone]').select_option('Europe/Madrid');page.locator('input[name=alerts]').check();act('Guardar programación y alertas');check(page.get_by_role('button',name='Pausar programación',exact=True).count()==1 and page.locator('select[name=frequency]').input_value()=='weekly','schedule stores explicit selected authority and alert thresholds');act('Pausar programación')
        go(home+'&quality=import');page.locator('input[type=file]').set_input_files({'name':'lighthouse.json','mimeType':'application/json','buffer':json.dumps(seeded['json']).encode()});act('Importar informe');check('quality=report' in page.url and page.locator('.nwm-q-score').count()==4,'native multipart import returns the normalized report')
        for fmt in ['json','csv','html','pdf']:
            response=context.request.get(home+'&task=qualityExport&report='+str(seeded['report'])+'&format='+fmt);body=response.body();check(response.status==200,'authorized '+fmt+' quality export has successful HTTP response')
            if fmt=='pdf':check(body.startswith(b'%PDF-') and 'Rendimiento' in '\n'.join(p.extract_text() for p in PdfReader(io.BytesIO(body)).pages),'downloaded quality PDF has real readable pages')
            elif fmt=='json':check('synthetic_provider_key' not in body.decode() and json.loads(body)['reports'][0]['data']['provider']=='lighthouse_import','JSON export contains normalized provenance without provider secrets')
            elif fmt=='html':check(b'<script>fixture</script>' not in body and b'Content-Security-Policy' in body,'downloaded HTML is escaped and has offline CSP')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000})
            for name,url in [('report',report),('fleet',central+'&screen=quality'),('connector',connector+'&screen=quality'),('history',home+'&quality=history')]:
                go(url);check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),str(width)+': '+name+' quality page has no page overflow');page.screenshot(path=str(output/f'quality-{name}-{width}.png'),full_page=True)
    finally:fixture({'action':'quality_ui_cleanup','snapshot':data['snapshot'],'runner':data['runner']})
