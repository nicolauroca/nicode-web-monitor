"""Follow the same directory -> site -> section -> category links as an operator."""


def open_toolbar(page):
    toolbar=page.locator('#subhead-container')
    if not toolbar.is_visible():
        toggle=page.locator('button[data-bs-target="#subhead-container"]')
        toggle.focus();toggle.press('Enter')
        toolbar.wait_for(state='visible')
    return toolbar


def enter_site(page, central, section='overview', category='', label='Self monitored central'):
    page.goto(central); page.wait_for_load_state('networkidle')
    page.get_by_role('link', name='Entrar en ' + label, exact=True).click()
    page.wait_for_load_state('networkidle')
    if section != 'overview':
        names = {'health':'Diagnóstico','inventory': 'Inventario', 'history': 'Historial', 'connection': 'Conexión', 'maintenance': 'Mantenimiento','tools':'Más herramientas','availability':'Disponibilidad'}
        page.locator('.nwm-site-tabs').get_by_role('link', name=names.get(section,'Más herramientas'), exact=True).click()
        page.wait_for_load_state('networkidle')
        if section not in names:
            page.locator('.nwm-section-links a[href*="section='+section+'"]').click();page.wait_for_load_state('networkidle')
    if category:
        open_category(page, category)
    return page.url


def open_category(page, category):
    page.locator('.nwm-site-tabs').get_by_role('link', name='Inventario', exact=True).click()
    page.wait_for_load_state('networkidle')
    page.locator('[data-nwm-category-link=' + category + ']').click()
    page.wait_for_load_state('networkidle')
