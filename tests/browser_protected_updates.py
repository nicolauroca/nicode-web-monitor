"""Guard UI against synthetic prepared journals; never clicks an install or contacts example.invalid."""
def exercise_protected_updates(page,context,central,output,check,fixture):
    data=fixture({'action':'protected_setup'})
    try:
        root=central+'&site='+str(data['site'])+'&section=maintenance'
        extensions=root+'&tool=extensions&operation='+data['operation']
        core=root+'&tool=joomla'
        page.goto(extensions);page.wait_for_load_state('networkidle')
        check(page.locator('input[value=updateExecute]').count()==0,'required copy hides extension execution before evidence')
        check(page.locator('input[value=protectionBefore]').count()==1,'extension review offers a separate backup precondition step')
        form=page.locator('form').filter(has=page.locator('input[value=protectionBefore]'))
        check(form.locator('input[name=confirmed]').get_attribute('required') is not None,'backup progress requires its own unchecked confirmation')
        check(context.request.get(extensions+'&task=protectionBefore').status==403,'GET cannot advance protected maintenance')
        check(context.request.post(extensions,form={'task':'protectionBefore','kind':'update','operation':data['operation'],'confirmed':'1'}).status==403,'protection step requires native CSRF')
        form.locator('input[name=confirmed]').check();form.get_by_role('button',name='Comprobar copia reciente',exact=True).click();page.wait_for_load_state('networkidle')
        check(page.locator('input[value=updateExecute]').count()==0 and 'Falta una copia reciente' in page.inner_text('body'),'missing copy cannot turn a protection check into installation')
        page.goto(core);page.wait_for_load_state('networkidle');check(page.locator('input[value=coreUpdateExecute]').count()==0,'the same copy requirement blocks Joomla core')
        fixture({'action':'protected_copy',**data});page.goto(extensions);page.wait_for_load_state('networkidle')
        check(page.locator('input[value=updateExecute]').count()==1,'matching recent copy reveals separate extension confirmation')
        form=page.locator('form').filter(has=page.locator('input[value=updateExecute]'))
        approval=form.locator('input[name=review_hash]').input_value()
        check(approval!='b'*64 and len(approval)==64,'browser approval binds the provider review and Central protection together')
        token=form.locator('input[type=hidden]').last.get_attribute('name')
        response=context.request.post(extensions,form={'task':'updateExecute','operation':data['operation'],'review_hash':'0'*64,'confirmed':'1',token:'1'})
        page.goto(extensions);page.wait_for_load_state('networkidle')
        check(response.status==200 and page.locator('[data-nwm-update-status=prepared]').count()==1,'forged approval leaves the prepared journal without remote dispatch')
        page.goto(core);page.wait_for_load_state('networkidle');check(page.locator('input[value=coreUpdateExecute]').count()==1,'matching copy also reveals core queue confirmation')
        fixture({'action':'protected_expire',**data});page.reload();page.wait_for_load_state('networkidle')
        check(page.locator('input[value=coreUpdateExecute]').count()==0 and page.locator('input[value=protectionBefore]').count()==0 and 'Prepara o revisa una operación vigente' in page.inner_text('body'),'expired core preparation cannot request effects or advance a copy despite fresh evidence')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000})
            check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: shared protection summary fits the viewport')
        page.locator('.nwm-central').screenshot(path=str(output/'protected-update-core.png'))
    finally:
        fixture({'action':'protected_cleanup',**data})
        page.set_viewport_size({'width':1440,'height':1000})
