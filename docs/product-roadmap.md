# Cierre de producto — Nicode Web Monitor

**1.2.0-dev.1 · desarrollo previo a beta · 13 de diciembre de 2026.** El encargo abarca todos los bloques. Una implementación no convierte por sí sola el producto en una versión final ni acredita una auditoría independiente.

| Bloque | Implementado en esta línea | Condición de cierre pendiente |
| --- | --- | --- |
| Actualizaciones | Autorización guiada por capacidad; proveedores registrados, colecciones, descarga, checksums y requisitos; revisión ligada al permiso; paquetes simples/compuestos; preparación y cola de Joomla, cancelación previa y ejecutor independiente. Preparación nativa desde feeds TLS y actualización real 6.2.0 → 6.2.1 verificadas en laboratorio. | Ensayos de proveedores comerciales/licencias y matriz real de hosting. Las dependencias desconocidas y proveedores sin integridad quedan bloqueados. El propio Central mantiene sus extensiones con Joomla nativo. |
| Copias y recuperación | Integración Akeeba v3 con cuenta API restringida y perfiles aprobados; programación mediante cola; destino/conservación delegados en el perfil; captura nativa experimental y herramientas de recuperación aislada. | Akeeba Professional real, destino externo y restauración funcional completa. La provisión y el protocolo se prueban con proveedor simulado; no se atribuye ese ensayo al producto comercial. |
| Disponibilidad y avisos | Sonda pública separada y consentida, HTTP/TLS/tiempos, cobertura y huecos desconocidos, umbrales, incidentes, recuperación, silencios, SMTP y webhooks firmados; observador externo. | Cron, observador en otra máquina y recepción real en buzón/canal externo del propietario. |
| Carteras y equipos | Clientes, etiquetas, grupos de servidor, directorio ordenado/paginado, búsqueda entre sitios y ACL nativa por sitio aplicada en servidor. | Ensayos de carga con una cartera grande y revisión de administración delegada con equipos reales. |
| Seguridad operativa | Cinco ámbitos de acceso Nicode separados, renovación/revocación guiadas, registro de actividad, incertidumbre duradera y consulta exacta de avisos Joomla en OSV con consentimiento. | Auditoría independiente y cobertura mantenida de vulnerabilidades de terceros. OSV para Joomla tiene cobertura limitada; no sustituye un feed completo de extensiones. |
| Informes e integraciones | CSV por sitio/cartera, informe HTML autónomo imprimible, fechas y cobertura, protección frente a fórmulas, programación SMTP y webhooks HMAC. | Validación de recepción real e integración del receptor; el PDF puede generarse desde la impresión del navegador; no hay renderizador PDF en el servidor. |
| Mantenimiento ampliado | Cachés y opciones operativas permitidas localmente; revisión de valores y detección de concurrencia; cola, programación, lotes, exclusión por servidor, pausa/cancelación y revalidación de permisos. | Ensayos prolongados y operativa de recuperación con fallos de hosting. No hay consola remota genérica. |
| Distribución y calidad | Paquetes independientes, ZIP reproducibles, versión centralizada, feeds Joomla con hashes y canales separados; UI nativa y documentación actualizada. | Matriz real PHP/servidores/DB, accesibilidad y carga ampliadas, congelación de contrato beta y política de soporte definitivo. |

## Qué significa final

Todos los recorridos necesitan pasar interfaz, contrato, ACL/consentimiento, errores y recuperación. Antes de beta final hay que resolver los defectos que aparezcan en los ensayos pendientes; no basta con enumerar funciones. Antes de estable se requieren recuperación demostrada, matriz soportada y revisión independiente de seguridad.

La compatibilidad con versiones anteriores de desarrollo no es requisito. La normativa Nicode Studio conserva su versión documental independiente 1.0.0. [Guía de operación](operational-guide.md), [verificación vigente](verification.txt) y [seguridad](security.md).
