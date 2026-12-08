/* Shared progressive navigation. Draft values stay only in the current document. */
document.addEventListener('DOMContentLoaded', () => {
    'use strict';
    const forms = [...document.querySelectorAll('.nicode-admin form[data-nicode-dirty]')];
    if (!forms.length) return;
    const snapshot = form => JSON.stringify([...form.elements]
        .filter(field => field.name && !field.disabled && !/^(hidden|password|submit|button|reset)$/.test(field.type))
        .map(field => [field.name, field.type === 'checkbox' || field.type === 'radio'
            ? [field.value, field.checked] : field.type === 'select-multiple'
                ? [...field.selectedOptions].map(option => option.value) : field.value]));
    const initial = new Map(forms.map(form => [form, snapshot(form)]));
    let leaving = false, watching = false;
    const dirty = () => !leaving && forms.some(form => snapshot(form) !== initial.get(form));
    const beforeUnload = event => { if (dirty()) { event.preventDefault(); event.returnValue = ''; } };
    const update = () => {
        const changed = dirty();
        if (changed && !watching) window.addEventListener('beforeunload', beforeUnload);
        if (!changed && watching) window.removeEventListener('beforeunload', beforeUnload);
        watching = changed;
    };
    forms.forEach(form => {
        form.addEventListener('input', () => { leaving = false; update(); });
        form.addEventListener('change', () => { leaving = false; update(); });
        form.addEventListener('submit', event => { if (!event.defaultPrevented && form.checkValidity()) { leaving = true; update(); } });
    });
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || !dirty() || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
            || link.hasAttribute('download') || (link.target && link.target !== '_self')
            || link.getAttribute('href').startsWith('#')) return;
        if (!window.confirm('Tienes cambios sin guardar. ¿Quieres salir y descartarlos?')) {
            event.preventDefault(); event.stopImmediatePropagation();
        } else { leaving = true; update(); }
    }, true);
    window.addEventListener('pageshow', () => { leaving = false; update(); });
});
