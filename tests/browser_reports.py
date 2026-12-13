"""Native report designer, PDF/HTML/CSV and standing delivery authorization; never sends mail."""
import io,re,struct,zlib
from pypdf import PdfReader

def exercise_reports(page,context,central,output,check,fixture):
    snapshot=fixture({'action':'reports_snapshot'})
    home=central+'&screen=reports'
    def go(url):
        page.goto(url);page.wait_for_load_state('networkidle')
        (output/'report-page-last.html').write_text(page.content(),encoding='utf-8')
    def download(button,name):
        with page.expect_download() as waiting:button.click()
        item=waiting.value;path=output/name;item.save_as(str(path));return path.read_bytes()
    try:
        go(home)
        check(page.get_by_role('link',name=re.compile('Diseñar plantillas')).count()==1 and page.locator('input[name=recipient]').count()==0,'report home guides to separate download design and schedule tasks')
        go(home+'&view=templates');page.get_by_role('link',name='Crear plantilla',exact=True).click();page.wait_for_load_state('networkidle')
        page.locator('#design-label').fill('QA · Clínica');page.locator('#design-organization').fill('Agencia de ejemplo');page.locator('#design-client').fill('Clínica Cardiovascular');page.locator('#design-title').fill('Resumen aprobado')
        page.locator('#design-section-1').select_option('updates');page.locator('#design-section-2').select_option('versions');page.locator('#design-section-3').select_option('');page.locator('#design-section-4').select_option('')
        def chunk(name,data):return struct.pack('>I',len(data))+name+data+struct.pack('>I',zlib.crc32(name+data)&0xffffffff)
        png=b'\x89PNG\r\n\x1a\n'+chunk(b'IHDR',struct.pack('>IIBBBBB',120,40,8,2,0,0,0))+chunk(b'IDAT',zlib.compress((b'\0'+bytes([107,32,223])*120)*40))+chunk(b'IEND',b'')
        page.locator('#design-logo').set_input_files({'name':'client.png','mimeType':'image/png','buffer':png})
        preview=download(page.get_by_role('button',name='Descargar vista previa PDF',exact=True),'report-preview.pdf')
        text='\n'.join(p.extract_text() for p in PdfReader(io.BytesIO(preview)).pages)
        check('Clínica Cardiovascular' in text and 'datos de muestra' in text and 'Resumen aprobado' in text,'preview is a native PDF with client branding and clearly marked sample data')
        check('Cobertura pública (%)' not in text and text.index('Actualizaciones pendientes')<text.index('Versiones observadas'),'PDF follows selected blocks and order')
        check(fixture({'action':'reports_snapshot'})==snapshot,'preview does not save a template or create an email plan')
        form=page.locator('form').filter(has=page.get_by_role('button',name='Guardar plantilla',exact=True));token=form.locator('input[type=hidden]').last.get_attribute('name')
        check(context.request.get(home+'&task=reportTemplateSave').status==403,'GET cannot save a report design')
        check(context.request.post(home,form={'task':'reportTemplateSave','label':'bad'}).status==403,'report design writes require native CSRF')
        page.get_by_role('button',name='Guardar plantilla',exact=True).click();page.wait_for_load_state('networkidle');template=int(re.search(r'template=(\d+)',page.url).group(1))
        check(template>0 and page.locator('img[alt="Logotipo guardado"]').count()==1,'native multipart form stores a validated logo with the template')
        second=context.new_page();second.goto(page.url);second.wait_for_load_state('networkidle')
        page.locator('#design-title').fill('Revisión nueva');page.get_by_role('button',name='Guardar plantilla',exact=True).click();page.wait_for_load_state('networkidle')
        second.locator('#design-title').fill('Borrador antiguo');second.get_by_role('button',name='Guardar plantilla',exact=True).click();second.wait_for_load_state('networkidle')
        check('No se ha completado' in second.inner_text('body') and second.locator('#design-title').input_value()=='Borrador antiguo','concurrent editor fails visibly and preserves entered fields')
        second.get_by_role('button',name='Descartar cambios y recargar',exact=True).click();second.wait_for_load_state('networkidle')
        check(second.locator('#design-title').input_value()=='Revisión nueva','explicit reload discards the stale draft and recovers the saved revision');second.close()
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});go(home+'&view=template&template='+str(template))
            check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: template editor fits viewport')
            page.locator('.nwm-central').screenshot(path=str(output/f'report-template-{width}.png'))
        go(home+'&view=download');page.locator('select[name=template]').select_option(str(template))
        for fmt in ['pdf','html','csv']:
            page.locator('select[name=format]').select_option(fmt);data=download(page.get_by_role('button',name='Descargar informe',exact=True),'report-export.'+fmt)
            if fmt=='pdf':check('Revisión nueva' in '\n'.join(p.extract_text() for p in PdfReader(io.BytesIO(data)).pages),'downloaded PDF uses actual authorized site data and chosen design')
            elif fmt=='html':check(b'data:font/ttf;base64,' in data and b'<script' not in data,'HTML download is autonomous and has no executable script')
            else:check(data.startswith(b'\xef\xbb\xbf') and b'pending_current_observation' in data and b'coverage_percent' not in data,'CSV download follows the same content selection')
        go(home+'&view=schedule');page.locator('select[name=template]').select_option(str(template));page.locator('select[name=format]').select_option('pdf');page.locator('input[name=recipient]').fill('qa@example.invalid')
        check(page.locator('input[name=confirmed]').get_attribute('required') is not None and not page.locator('input[name=confirmed]').is_checked(),'scheduled disclosure requires a fresh unchecked authorization')
        page.locator('input[name=confirmed]').check();page.get_by_role('button',name='Guardar programación',exact=True).click();page.wait_for_load_state('networkidle')
        check('PDF' in page.inner_text('body') and 'qa@example.invalid' in page.inner_text('body'),'plan list displays its approved format and recipient')
        page.get_by_role('link',name='Gestionar',exact=True).last.click();page.wait_for_load_state('networkidle')
        page.get_by_text('Diseño aprobado de esta programación',exact=True).click()
        check(page.locator('select[name=template]').input_value()=='-1' and 'Revisión nueva' in page.inner_text('body'),'plan editor keeps its frozen design instead of silently adopting a template edit')
        page.locator('input[name=recipient]').fill('changed@example.invalid');page.locator('select[name=format]').select_option('html');page.locator('input[name=confirmed]').first.check();page.get_by_role('button',name='Guardar próximos envíos',exact=True).click();page.wait_for_load_state('networkidle')
        check('changed@example.invalid' in page.inner_text('body') and 'HTML' in page.inner_text('body'),'editing a plan requires and stores a new delivery authorization')
    finally:
        fixture({'action':'reports_restore',**snapshot});page.set_viewport_size({'width':1440,'height':1000})
