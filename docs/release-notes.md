# Nicode Web Monitor 1.2.0-dev.4

**Desarrollo previo a beta · 13 de diciembre de 2026. No es una versión final.**

[Descarga de los paquetes](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.4): `pkg_nicodemonitor-1.2.0-dev.4.zip` y `pkg_nicodeconnector-1.2.0-dev.4.zip`, con `SHA256SUMS.txt`. Los archivos Source code no se instalan en Joomla.

- **Cambios detectados**: versiones de Joomla, PHP y base de datos, extensiones añadidas/retiradas, activación y ajustes compartidos de configuración/seguridad.
- Navegación **listado → detalle Antes/Después → revisión**, con filtro de pendientes/todos, 25 registros por página y retorno al contexto. No modifica el sitio supervisado.
- Las lecturas incompletas, versiones desconocidas o fechas no ordenadas no inventan retiradas ni actualizaciones. Alternar PHP web/CLI establece otra referencia de PHP.
- Permisos por categoría del Conector y ACL por sitio de Central. Al recibir una denegación, la transacción sustituye el inventario y purga los detalles de sus cambios, revisados o pendientes.
- Revisión ligada a los registros exactos mostrados: una observación posterior queda pendiente. Repetirla no cambia el autor ni la fecha originales. CSRF y confirmación obligatorios.
- Hasta 1.000 cambios por sitio y 90 días. No conserva inventarios históricos completos ni parámetros/secretos; no es una auditoría inmutable, prueba de autorización o escáner de malware y no genera avisos automáticos de cambios.

Actualizar Central en el gestor y Conector en los sitios supervisados; ambos pueden coexistir en un mismo Joomla. Antes de cambiar de prerelease, finalizar/cancelar pendientes y revisar los inciertos con la versión que los creó. Después crear lotes nuevos: no se promete reanudar planes de anteriores versiones de desarrollo.

Se conservan las protecciones de distribución de Paquetes, la autorización local separada, el piloto y las reservas duraderas. Las políticas de copia previa/páginas no se aplican por ello a las rutas independientes de core/ofertas. Las copias comerciales siguen pendientes de Akeeba Pro real, destino externo y restauración funcional completa. No se ofrece rollback automático ni publicación automática del sitio al terminar.

[Guía de cambios](inventory-changes.md), [verificación actual](verification.txt) y [pendientes reales de producto](product-roadmap.md). Continúan pendientes auditoría independiente, matriz real de hosting y otros bloques de paridad con las plataformas comerciales.

La normativa portátil Nicode Studio permanece en 1.0.0, independiente de esta aplicación.
