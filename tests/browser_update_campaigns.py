"""Atum batch navigation and consent; providers simulated only in the explicit PHP fixture."""
import re

def exercise_update_campaigns(page,context,central,output,check,fixture):
    data=fixture({'action':'campaign_ui_setup'});home=central+'&screen=updates'
    def go(url):
        page.goto(url);page.wait_for_load_state('networkidle');(output/'campaign-page-last.html').write_text(page.content(),encoding='utf-8')
    def act(name):
        form=page.locator('form').filter(has=page.get_by_role('button',name=name,exact=True));form.locator('input[name=confirmed]').check();form.get_by_role('button',name=name,exact=True).click();page.wait_for_load_state('networkidle')
    try:
        page.set_viewport_size({'width':1440,'height':1000})
        connector=central.replace('option=com_nicodewebmonitor','option=com_nicodeconnector')
        go(connector+'&screen=window');page.get_by_role('link',name='Revisar o cancelar extensiones en cola local →',exact=True).click();page.wait_for_load_state('networkidle')
        check(page.get_by_role('heading',name='Extensiones en cola local',exact=True).count()==1,'Conector offers a separate local queue recovery page')
        check(context.request.get(connector+'&task=cancelLocalExtension').status==403 and context.request.post(connector,form={'task':'cancelLocalExtension'}).status==403,'local queue cancellation rejects GET and missing CSRF')
        go(home)
        check(page.get_by_role('link',name='Seleccionar ofertas',exact=True).count()==1 and page.locator('input[name="offers[]"]').count()==0,'updates home guides into a separate offer selection page')
        check(context.request.get(home+'&task=updateCampaignCreate').status==403,'GET cannot create an update campaign')
        check(context.request.get(home+'&task=updateCampaignRefresh').status==403 and context.request.post(home,form={'task':'updateCampaignRefresh'}).status==403,'live offer replacement rejects GET and missing CSRF')
        check(context.request.post(home,form={'task':'updateCampaignCreate','confirmed':'1'}).status==403,'campaign mutations require native Joomla CSRF')
        page.get_by_role('link',name='Seleccionar ofertas',exact=True).click();page.wait_for_load_state('networkidle')
        choices=page.locator('tbody tr').filter(has_text='Campaign UI').locator('input[name="offers[]"]')
        check(choices.count()==2,'selection spans offers from both authorized sites')
        check(page.locator('.nwm-central img[src=x]').count()==0,'shared extension names are escaped in batch selection')
        check(not page.locator('input[name=confirmed]').is_checked(),'selection confirmation starts unchecked')
        page.get_by_label('Buscar sitio o extensión',exact=True).fill('Campaign UI');page.get_by_role('button',name='Filtrar ofertas',exact=True).click();page.wait_for_load_state('networkidle');act('Crear lote con todas las coincidencias')
        campaign=re.search(r'campaign=([a-f0-9]{32})',page.url).group(1);batch_url=home+'&campaign='+campaign
        check(page.get_by_role('heading',name='Lote de actualizaciones',exact=True).count()==1 and page.locator('input[name="offers[]"]').count()==0,'creating a campaign replaces selection with its independent detail')
        check(not page.locator('input[name=confirmed]').first.is_checked(),'installation approval is a separate fresh confirmation')
        act('Preparar ofertas seleccionadas');check('Preparando ofertas' in page.inner_text('body'),'standing preparation consent remains separate from install approval')
        fixture({'action':'campaign_ui_tick','campaign':campaign,**data});state=fixture({'action':'campaign_ui_tick','campaign':campaign,**data});go(batch_url)
        check(state['state']=='preparing' and page.get_by_text('Plan revisado',exact=True).count()==2,'prepared plans stay separate from installation approval')
        page.get_by_role('link',name='Entrar',exact=True).last.click();page.wait_for_load_state('networkidle')
        check(page.get_by_role('link',name='Abrir plan, protecciones y resultado de esta oferta →',exact=True).count()==1 and page.get_by_role('button',name='Aprobar lote y empezar por el piloto',exact=True).count()==0,'entering one offer shows its plan link without independent batch workflows')
        refresh=page.locator('details').filter(has=page.locator('button').filter(has_text='Consultar versión vigente'));refresh.locator('summary').click();check(not refresh.locator('input[name=confirmed]').is_checked(),'replacing a live offer has its own unchecked consent');refresh.locator('summary').click()
        page.get_by_role('link',name='← Volver al lote',exact=True).click();page.wait_for_load_state('networkidle');act('Aprobar lote y empezar por el piloto')
        check('Piloto autorizado' in page.inner_text('body'),'native POST records pilot authorization')
        state=fixture({'action':'campaign_ui_tick','campaign':campaign,**data});go(batch_url)
        check(state['state']=='pilot_review' and page.get_by_role('button',name='Continuar con el resto',exact=True).count()==1,'verified pilot stops for explicit functional confirmation')
        act('Continuar con el resto');fixture({'action':'campaign_ui_tick','campaign':campaign,**data});fixture({'action':'campaign_ui_tick','campaign':campaign,**data});go(batch_url)
        check(page.get_by_text('Completado',exact=True).count()>=1,'remaining exact plans finish through durable scheduler jobs')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});go(batch_url)
            check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: batch detail stays inside administrator viewport')
            page.locator('.nwm-central').screenshot(path=str(output/f'update-campaign-{width}.png'))
        go(home+'&stage=not-a-page');check(page.get_by_role('heading',name='Sección no disponible',exact=True).count()==1,'unknown batch route supplies an explicit parent exit')
    finally:
        fixture({'action':'campaign_ui_cleanup',**data});page.set_viewport_size({'width':1440,'height':1000});go(central)
