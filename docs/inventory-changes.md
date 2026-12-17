# Cambios detectados entre inventarios

**Nicode Web Monitor 1.2.0-dev.12 · desarrollo previo a beta.**

En Central: **Sitios → Entrar → Más herramientas → Cambios detectados**. También
hay un enlace desde el resumen del sitio. Entrar consulta los datos guardados;
**Actualizar inventario** realiza una nueva consulta del Conector.

La primera observación establece una referencia. Las siguientes comparan hechos
compartidos conocidos, con fechas de colección distintas y ordenadas. El historial
indica el intervalo entre ambas consultas y la recepción en Central; no conoce la
hora exacta del cambio, su autor ni si estaba autorizado.

## Cobertura

| Área | Hechos comparados |
| --- | --- |
| Joomla | Versión instalada. |
| PHP | Versión, solo entre el mismo contexto de ejecución y SAPI. Alternar web/CLI establece otra referencia. |
| Base de datos | Motor y versión. |
| Extensiones | Altas, retiradas, versión conocida y activación; identidad por tipo, elemento, grupo y cliente. Los ID internos o nombres cambiados no equivalen a instalar otra extensión. |
| Configuración | Offline, zona horaria, modo/duración/gestor de caché, SEO, gzip y gestor/duración de sesiones. |
| Seguridad | HTTPS obligatorio y depuración de Joomla/idioma. Los errores PHP visibles solo se comparan entre el mismo contexto/SAPI. |

No se comparan memoria del proceso, espacio libre, recuentos de usuarios/contenido,
HTTPS observado, parámetros ni secretos. Los cambios de disponibilidad y salud
mantienen sus propios incidentes; este historial no envía avisos automáticos.

Una lista de extensiones debe estar completa, sin truncamiento, con total correcto,
identidades únicas y estado conocido. De otro modo no demuestra altas ni retiradas.
Una versión desconocida no demuestra una actualización. Un error o dato ausente no
equivale a un valor anterior eliminado. Tras una categoría no disponible, la siguiente
lectura establece referencia; se necesitan dos lecturas comparables para detectar
el cambio. Lecturas repetidas, atrasadas o futuras no generan cambios ordenados.

## Permisos y privacidad

Se utiliza el permiso de consulta de cada categoría ya aprobado en Conector; Central
no amplía lo que el sitio comparte. Al recibir una categoría **denied**, la misma
transacción sustituye el inventario y elimina los detalles guardados de sus cambios,
incluidos los revisados. No se genera un falso evento de retirada. Hasta recibir esa
denegación Central conserva los datos anteriores; no puede retirar exportaciones ya
descargadas. Los datos no disponibles por error no se interpretan como revocación.

Leer y revisar exige `nwm.monitor` y acceso al sitio en las ACL de Joomla. Conocer
el ID de un cambio de otro sitio no concede acceso. Marcar revisado registra actor y
fecha de Central, sin modificar Joomla supervisado ni conceder mantenimiento.

## Revisar y volver

La vista inicial muestra pendientes, 25 por página. **Entrar** abre únicamente el
detalle elegido, con Antes/Después y enlace al listado con su filtro y página.
**Todos los conservados** permite consultar también los revisados.

Marcar revisado requiere confirmación y token CSRF. Solo afecta al detalle o a los
registros mostrados en esa página, ligados a su revisión exacta. Los cambios recibidos
después de abrirla quedan pendientes. Repetir el envío no cambia el autor ni la fecha
de la primera revisión. Si se retiraron registros por permiso o conservación, hay
que abrir de nuevo la vista antes de confirmar.

Se conservan hasta **1.000 cambios por sitio y 90 días**, limpiados al recibir nuevos
inventarios. Un pico puede desplazar registros pendientes; los recuentos se refieren
a datos conservados. Eliminar el sitio elimina su historial. Desinstalar Central
conserva sus tablas, igual que los demás diarios del producto.

No es una auditoría inmutable, inventario histórico completo, prueba de autorización,
escáner de archivos o malware ni garantía de que no hubo cambios entre consultas.
