"""One connector task per page; native links and unsaved draft protection."""
from browser_central_navigation import open_toolbar


def exercise_connector_navigation(page, connector, output, check, javascript=True):
    for width in [1440,390,320]:
        page.set_viewport_size({'width':width,'height':1000})
        page.goto(connector);page.wait_for_load_state('networkidle')
        check(page.locator('.nwm-sharing-form,.nwm-emergency-access,.nwm-management,.nwm-advanced').count()==0,f'{width}: connection does not embed permissions or revocation forms')
        open_toolbar(page);page.locator('#toolbar-nwm-sharing').click();page.wait_for_load_state('networkidle')
        check(page.locator('.nwm-sharing-form').is_visible() and page.locator('.nwm-connect-form,.nwm-status-panel,.nwm-emergency-access').count()==0,f'{width}: permissions have their own isolated screen')
        check(page.evaluate('document.documentElement.scrollWidth<=innerWidth'),f'{width}: permissions screen fits viewport')
        page.screenshot(path=str(output/f'connector-permissions-{width}.png'),full_page=True)
        if javascript and width==1440:
            selected=page.locator('.nwm-sharing-form input:checked').count()
            box=page.locator('#sharing-users');box.set_checked(not box.is_checked())
            page.once('dialog',lambda dialog:dialog.dismiss())
            page.locator('#toolbar-nwm-connection').click()
            check('screen=sharing' in page.url and 'cambios sin guardar' in page.locator('[data-nwm-sharing-status]').inner_text(),'canceling navigation preserves the unsaved draft')
            page.once('dialog',lambda dialog:dialog.accept())
            page.locator('#toolbar-nwm-connection').click();page.wait_for_load_state('networkidle')
            check(page.locator('.nwm-status-panel').is_visible(),'confirmed discard follows the native navigation')
            page.locator('#toolbar-nwm-sharing').click();page.wait_for_load_state('networkidle')
            check(page.locator('.nwm-sharing-form input:checked').count()==selected,'discarding a draft does not change saved disclosure')
        page.locator('.nwm-breadcrumb').get_by_role('link',name='Conexión',exact=True).click();page.wait_for_load_state('networkidle')
        check(page.locator('.nwm-status-panel').is_visible(),f'{width}: permissions breadcrumb returns to the connection')
        open_toolbar(page);page.locator('#toolbar-nwm-access').click();page.wait_for_load_state('networkidle')
        check(page.locator('.nwm-emergency-access').count()==1 and page.locator('.nwm-sharing-form,.nwm-status-panel,.nwm-connect-form').count()==0,f'{width}: revocation has a dedicated page')
        page.screenshot(path=str(output/f'connector-access-{width}.png'),full_page=True)
        page.get_by_role('link',name='← Volver a la conexión',exact=True).click();page.wait_for_load_state('networkidle')
        open_toolbar(page);page.locator('#toolbar-nwm-advanced').click();page.wait_for_load_state('networkidle')
        check(page.get_by_role('heading',name='Copias y actualizaciones',exact=True).is_visible() and page.locator('.nwm-connector form').count()==0,f'{width}: advanced guidance is separate and does not execute maintenance')
        page.screenshot(path=str(output/f'connector-advanced-{width}.png'),full_page=True)
        page.go_back();page.wait_for_load_state('networkidle')
        check(page.locator('.nwm-status-panel').is_visible(),f'{width}: browser Back follows native page history')
        page.goto(connector+'&screen=not-a-section');page.wait_for_load_state('networkidle')
        check(page.get_by_role('heading',name='Sección no disponible',exact=True).is_visible() and page.locator('.nwm-connector form').count()==0,f'{width}: unknown section cannot fall back to another workflow')
        page.get_by_role('link',name='← Volver a la conexión',exact=True).click();page.wait_for_load_state('networkidle')
    page.set_viewport_size({'width':1440,'height':1000})
