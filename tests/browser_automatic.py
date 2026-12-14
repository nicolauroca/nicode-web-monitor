"""Atum automatic policy navigation; only consent/protection data are synthetic, no installer effects."""
def exercise_automatic(page,context,central,connector,output,check,fixture):
    data=fixture({'action':'automatic_ui_setup','storage':str((output/'automatic-private').resolve())})
    home=central+'&screen=automatic';detail=home+'&target='+str(data['site'])
    def go(url):
        page.goto(url);page.wait_for_load_state('networkidle');(output/'automatic-page-last.html').write_text(page.content(),encoding='utf-8')
    def act(label):
        form=page.locator('form').filter(has=page.get_by_role('button',name=label,exact=True));form.locator('input[name=confirmed]').check();
        with page.expect_navigation(wait_until='networkidle'):form.get_by_role('button',name=label,exact=True).click()
    def link(label):
        with page.expect_navigation(wait_until='networkidle'):page.get_by_role('link',name=label,exact=True).click()
    try:
        go(central+'&screen=updates');link('Políticas recurrentes de versiones futuras →')
        check(page.get_by_role('heading',name='Políticas recurrentes',exact=True).count()==1,'automatic policies have an independent page below native Updates')
        go(home+'&stage=unknown');check(page.get_by_role('heading',name='Sección no disponible',exact=True).count()==1,'unknown automatic section has a clear parent link')
        go(detail);check(page.get_by_role('button',name='Consultar autorización local',exact=True).count()==1,'a site policy starts by explicitly reading its local standing consent')
        check(context.request.get(central+'&task=automaticPolicy').status==403 and context.request.post(central,form={'task':'automaticPolicy','action':'save','target':str(data['site'])}).status==403,'automatic policy mutations require POST and native CSRF')
        act('Consultar autorización local');link('Revisar o cambiar alcance →')
        check(page.get_by_role('heading',name='Autorizar versiones futuras',exact=True).count()==1,'editing future authority is separate from results and history')
        check(page.locator('input[name=confirmed]').is_checked() is False and page.locator('select[name=level] option[value=major]').count()==0,'future execution requires unchecked explicit consent and cannot select a major upgrade')
        check(page.get_by_role('link',name='Configurar copia previa y páginas posteriores →',exact=True).count()==1,'backup and page prerequisites have a direct parent-site link')
        page.locator('input[name="extensions[]"]').check();act('Activar política recurrente');check(page.get_by_text('Activa',exact=True).count()>=1,'current local permission and protections enable the approved subset')
        act('Pausar política');check(page.get_by_text('Pausada',exact=True).count()>=1,'pausing has an explicit outcome on its own policy page');act('Reanudar alcance aprobado')
        link('Ver periodos y resultados →');check(page.get_by_role('heading',name='Últimos periodos',exact=True).count()==1,'history does not pile up underneath policy configuration')
        go(connector+'&screen=automatic');check(page.get_by_role('heading',name='Actualizaciones recurrentes',exact=True).count()==1,'local consent has its own Connector page')
        link('Cambiar autorización')
        check(page.locator('input[name=quiescence]').is_checked() is False and page.locator('input[name=recovery]').is_checked() is False,'local future windows require fresh writer exclusion and recovery attestations')
        check(page.locator('input[name="extensions[]"]').count()<20,'local choice list excludes Joomla-owned core extensions in the disposable baseline')
        for theme in ['light','dark']:
            page.evaluate("document.documentElement.dataset.bsTheme='"+theme+"'")
            ratio=page.locator('input[name=timezone]').evaluate("""el=>{const s=getComputedStyle(el);const luminance=c=>{const rgb=c.match(/[0-9.]+/g).slice(0,3).map(v=>{v=Number(v)/255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4});return rgb[0]*.2126+rgb[1]*.7152+rgb[2]*.0722};const a=luminance(s.color),b=luminance(s.backgroundColor);return (Math.max(a,b)+.05)/(Math.min(a,b)+.05)}""")
            check(ratio>=4.5,theme+': recurring settings controls meet readable text contrast')
        page.evaluate("document.documentElement.dataset.bsTheme='light'")
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000});go(detail)
            check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),str(width)+': central automatic policy has no page overflow');page.screenshot(path=str(output/f'automatic-central-{width}.png'),full_page=True)
            go(connector+'&screen=automatic&stage=edit');check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),str(width)+': local automatic settings have no page overflow');page.screenshot(path=str(output/f'automatic-connector-{width}.png'),full_page=True)
        go(central+'&screen=jobs')
        check(context.request.get(central+'&task=jobsReconcile').status==403 and context.request.post(central,form={'task':'jobsReconcile','job':str(data['job']),'confirmed':'1'}).status==403,'job result reconciliation requires POST and native CSRF')
        form=page.locator('form').filter(has=page.locator('input[name=job][value="'+str(data['job'])+'"]'))
        with page.expect_navigation(wait_until='networkidle'):form.get_by_role('button',name='Consultar resultado',exact=True).click()
        check(fixture({'action':'automatic_ui_job','storage':data['storage']})['state']=='uncertain','a queue read with no authoritative receipt cannot mark success or release the server reservation')
        recovery=fixture({'action':'automatic_ui_recovery','storage':data['storage']});go(connector+'&screen=automatic');link('Revisar ventana pendiente →')
        check(page.get_by_role('heading',name='Ventana local pendiente',exact=True).count()==1 and page.get_by_role('button',name='Retirar autorización recurrente',exact=True).count()==0,'local recovery is a separate task instead of stacking workflows on the consent page')
        check(context.request.get(connector+'&task=resolveAutomaticWindow').status==403 and context.request.post(connector,form={'task':'resolveAutomaticWindow'}).status==403,'reviewed local closure requires POST and native CSRF')
        check(page.locator('form').filter(has=page.get_by_role('button',name='Cerrar periodo revisado',exact=True)).locator('input[name=confirmed]').is_checked() is False,'local closure requires an unchecked explicit review confirmation')
        review_form=page.locator('form').filter(has=page.get_by_role('button',name='Cerrar periodo revisado',exact=True))
        stale=review_form.evaluate('form=>Object.fromEntries(new FormData(form))');stale.update({'confirmed':'1','configuration_hash':'0'*64})
        check(context.request.post(connector,form=stale,max_redirects=0).status==303,'a rejected configuration revision returns a guided warning without retrying the failed local action')
        go(connector+'&screen=automatic&stage=recovery')
        check(page.get_by_text('Ha cambiado la configuración o el periodo. Recarga y revisa el estado actual antes de cerrar.',exact=True).count()==1,'stale local review explains how to recover instead of rendering a server error')
        page.screenshot(path=str(output/'automatic-recovery-320.png'),full_page=True)
        act('Cerrar periodo revisado');check(fixture({'action':'automatic_ui_configuration','storage':data['storage']})['hash']==recovery['hash'],'reviewed local closure leaves the exact current configuration unchanged')
        go(connector+'&screen=automatic');act('Retirar autorización recurrente');state=fixture({'action':'automatic_ui_tick','storage':data['storage']})
        check(state['state']=='attention','task rechecks local revocation and pauses the standing Central policy before effects');go(detail)
        check(page.get_by_text('Requiere revisión',exact=True).count()>=1,'Central shows the revoked standing policy as needing review')
    except Exception:
        (output/'automatic-failure.html').write_text(page.content(),encoding='utf-8');raise
    finally:fixture({'action':'automatic_ui_cleanup','storage':data['storage']})
