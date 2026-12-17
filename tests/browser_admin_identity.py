"""Real native passwordless authentication, TOTP captive flow and safe session revocation in a disposable Joomla."""
import re

def exercise_admin_identity(page,context,central,connector,output,check,fixture,without_js=False,wire=None):
    data=fixture({'action':'identity_ui_setup'});home=central+'&site='+str(data['site'])+'&section=adminaccess';activity=central+'&site='+str(data['site'])+'&section=adminactivity';guest=None
    def go(url):
        response=page.goto(url);page.wait_for_load_state('networkidle');(output/'identity-last.html').write_text(page.content(),encoding='utf-8');check(response.status==200,'identity administrator route renders without errors')
    def act(label):
        form=page.locator('form').filter(has=page.get_by_role('button',name=label,exact=True));box=form.locator('input[name=confirmed][type=checkbox]')
        if box.count():box.check()
        with page.expect_navigation(wait_until='networkidle'):form.get_by_role('button',name=label,exact=True).click()
    try:
        go(connector+'&screen=adminaccess&identity=configure');check(not page.locator('input[name=confirmed][type=checkbox]').is_checked(),'account delegation starts with explicit unchecked confirmation');page.locator('select[name=account]').select_option(str(data['user']));act('Guardar autorización de acceso')
        go(connector+'&screen=adminaccess&identity=configure');check(page.locator('select[name=account]').input_value()==str(data['user']),'local account and duration persist after native save')
        go(connector+'&screen=adminactivity&identity=configure');check(not page.locator('input[name=identities]').is_checked() and not page.locator('input[name=sources]').is_checked(),'names and source metadata are initially denied independently');act('Guardar actividad y privacidad')
        go(activity+'&identity=settings');page.locator('input[name=enabled]').check();page.locator('input[name="alerts[]"][value=login_completed]').check();act('Guardar seguimiento y alertas')
        if wire:
            import json,time,hashlib,secrets
            from urllib.parse import urlencode
            def control(action,token,fields=None,post=False):
                values={'site_id':data['site_id'],'action':action,**(fields or {})};route='/index.php?option=com_nicodewebmonitor&task=control';headers={'Authorization':'Bearer '+token}
                if post:headers['Content-Type']='application/json';return wire(route,json.dumps(values).encode(),headers)
                return wire(route+'&'+urlencode(values),headers=headers)
            status,body,_=control('access_options',data['access_token']);options=json.loads(body).get('result',{});check(status==200 and options.get('mfa_required') is True,'real CA-verified HTTPS returns only the authorized account options')
            check(control('access_options',data['activity_token'])[0]==401,'activity credential cannot query access options over HTTPS')
            check(control('activity_feed',data['access_token'],{'after':0})[0]==401,'access credential cannot read administrative activity over HTTPS')
            status,body,_=control('activity_feed',data['activity_token'],{'after':0});check(status==200 and json.loads(body)['result']['identities'] is False,'separate HTTPS activity permission preserves default identity denial')
            operation='access-'+secrets.token_hex(16);fields={'operation':operation,'challenge':hashlib.sha256(secrets.token_bytes(32)).hexdigest(),'actor':secrets.token_hex(32),'revision':options['revision'],'fingerprint':options['fingerprint'],'issued_at':int(time.time())}
            check(control('access_issue',data['access_token'],fields,True)[0]==400,'HTTPS issuance rejects missing explicit confirmation')
            status,body,_=control('access_issue',data['access_token'],{**fields,'confirmed':True},True);check(status==200 and json.loads(body)['result']['state']=='issued','HTTPS issuance invokes the real native provider')
            status,body,_=control('access_status',data['access_token'],{'operation':operation});check(status==200 and json.loads(body)['result']['state']=='issued','HTTPS reconciliation reads the same issued operation')
            status,body,_=control('access_cancel',data['access_token'],{'operation':operation,'confirmed':True},True);check(status==200 and json.loads(body)['result']['state']=='cancelled','HTTPS cancellation records the same native pass without authentication')
        go(home);act('Preparar acceso temporal');check(page.locator('[data-identity-stage=prepare]').count()==1 and not page.locator('input[name=confirmed][type=checkbox]').is_checked(),'Central has a separate account and MFA review');act('Confirmar y emitir pase');check('identity=request' in page.url and 'Pase listo para utilizar' in page.inner_text('[data-identity-stage]'),'native confirmation issues one durable pass')
        detail=page.url;link=page.get_by_role('link',name='Entrar con el pase y MFA',exact=True);handoff=link.get_attribute('href');code=link.get_attribute('data-nwm-access-code');check(code not in handoff and '#' not in handoff,'baseline handoff URL contains no verifier in GET or browser history')
        with page.expect_popup() as popup:link.click()
        existing=popup.value;existing.wait_for_load_state('networkidle');check(existing.get_by_text('Ya hay una sesión abierta',exact=False).count()==1 and existing.locator('input[name=verifier]').count()==0,'existing administrator session is preserved rather than switched');existing.close()
        before=fixture({'action':'identity_ui_counts'});act('Consultar el mismo pase');check(fixture({'action':'identity_ui_counts'})['requests']==before['requests'],'status consultation never creates another pass')
        guest=context.browser.new_context(ignore_https_errors=True,java_script_enabled=not without_js,viewport={'width':1280,'height':1000});remote=guest.new_page();seen=[];remote.on('request',lambda r:seen.append(r.url));response=remote.goto(handoff+('' if without_js else '#'+code));remote.wait_for_load_state('networkidle');check(response.status==200 and remote.locator('input[name=verifier]').count()==1,'guest reaches a dedicated same-origin confirmation page')
        check('frame-ancestors \'none\'' in response.headers.get('content-security-policy','') and response.headers.get('referrer-policy')=='no-referrer','handoff is non-frameable and does not disclose referrers')
        if without_js:remote.locator('input[name=verifier]').fill(code)
        else:check(remote.locator('input[name=verifier]').input_value()==code and '#' not in remote.url,'fragment verifier is transferred to the form and immediately removed from history')
        check(not remote.locator('input[name=confirmed]').is_checked(),'destination requires its own account and MFA confirmation')
        # A forged POST without the landing session token cannot consume the pass.
        bad=guest.request.post(handoff,form={'verifier':code,'confirmed':'1'},headers={'Origin':'https://attacker.invalid'});check(b'No se ha confirmado' in bad.body() or b'Revisa la cuenta' in bad.body(),'cross-origin POST without CSRF proof does not authenticate')
        token=remote.locator('form input[type=hidden]').get_attribute('name');bad=guest.request.post(handoff,form={'verifier':code,'confirmed':'1',token:'1'},headers={'Origin':'https://attacker.invalid'});check(b'Revisa la cuenta' in bad.body(),'explicit foreign origin is rejected even with a valid landing token')
        remote.locator('input[name=confirmed]').check()
        with remote.expect_navigation(wait_until='networkidle'):remote.get_by_role('button',name='Continuar con MFA de Joomla',exact=True).click()
        (output/'identity-captive.html').write_text(remote.content(),encoding='utf-8');check(remote.locator('#users-mfa-code').count()==1,'real native authentication reaches Joomla MFA rather than the administrator')
        counts=fixture({'action':'identity_ui_counts'});check(any(x['state']=='mfa_pending' for x in counts['leases']) and not any(x['type']=='login_completed' for x in counts['events']),'accepted credential is not yet logged as a completed access')
        denied=guest.request.get(data['base_url']+'/administrator/index.php?option=com_content&format=json');check(denied.status==403,'native MFA blocks non-HTML administrator data before verification')
        otp=fixture({'action':'identity_ui_otp','fixture':data})['code'];wrong='000000' if otp!='000000' else '111111';remote.locator('#users-mfa-code').fill(wrong)
        with remote.expect_navigation(wait_until='networkidle'):remote.locator('#users-mfa-captive-form').evaluate('(form)=>form.requestSubmit()')
        check(remote.locator('#users-mfa-code').count()==1,'incorrect native TOTP keeps the session captive')
        otp=fixture({'action':'identity_ui_otp','fixture':data})['code'];remote.locator('#users-mfa-code').fill(otp)
        with remote.expect_navigation(wait_until='networkidle'):remote.locator('#users-mfa-captive-form').evaluate('(form)=>form.requestSubmit()')
        counts=fixture({'action':'identity_ui_counts'});check(remote.locator('#users-mfa-code').count()==0 and any(x['type']=='login_completed' for x in counts['events']),'valid native TOTP completes the login and then records the access');check(all(code not in url for url in seen),'browser never sends the verifier in a network request URL')
        go(activity+'&identity=history');act('Consultar el siguiente lote autorizado');check(page.get_by_text('Acceso completado tras la comprobación MFA de Joomla',exact=True).count()>0,'Central receives completed MFA activity through the separate permission')
        go(detail);act('Consultar el mismo pase');check('Sesión temporal activa' in page.inner_text('[data-identity-stage]'),'Central reconciles the active native session')
        act('Cancelar pase o revocar esta sesión');remote.goto(data['base_url']+'/administrator/index.php');remote.wait_for_load_state('networkidle');check(remote.locator('input[name=username]').count()==1,'remote revocation removes the actual guest administrator session');check('Revocado' in page.inner_text('[data-identity-stage]'),'Central shows the revoked outcome');guest.close();guest=None
        go(connector+'&screen=adminactivity&identity=configure');page.locator('input[name=share]').uncheck();act('Guardar actividad y privacidad');go(activity+'&identity=history');act('Consultar el siguiente lote autorizado');check(fixture({'action':'identity_ui_counts'})['imported']==0,'withdrawing local sharing purges cached activity from Central')
        for width in [1440,390,320]:
            page.set_viewport_size({'width':width,'height':1000})
            for name,url in [('access',home),('activity',activity),('permissions',connector+'&screen=adminaccess&identity=configure'),('privacy',connector+'&screen=adminactivity&identity=configure')]:
                go(url);check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),str(width)+': '+name+' identity page has no page overflow');page.screenshot(path=str(output/f'identity-{name}-{width}.png'),full_page=True)
    finally:
        (output/'identity-final.html').write_text(page.content(),encoding='utf-8')
        if guest:guest.close()
        fixture({'action':'identity_ui_cleanup','fixture':data})
