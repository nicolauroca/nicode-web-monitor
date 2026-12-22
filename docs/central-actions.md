# Acciones desde Central

**1.2.0-dev.22, desarrollo previo a beta.** [Recorridos de operación](operational-guide.md) y [límites de validación](verification.txt).

| Acción | Autorización en Central | Consentimiento en Conector | Confirmación y resultado |
| --- | --- | --- | --- |
| Ver inventario guardado | Componente y pertenencia al sitio | Categorías compartidas en la observación | GET sin red; fecha y cobertura visibles |
| Renovar inventario | Acceso al sitio | Credencial de inventario vigente | POST/CSRF; guarda una nueva observación o un fallo explícito |
| Páginas clave | nwm.monitor y sitio; configurar exige administración de Central | page_checks reciente e independiente | GET público, HTTP/tiempo/texto; acciones manuales por POST/CSRF, sin cookies ni cuerpos retenidos |
| Protecciones compartidas | nwm.deploy / nwm.update / nwm.coreupdate según flujo y sitio; configurar exige administración | Copias necesitan perfil local y su ámbito; páginas requieren page_checks y monitor | Política y plan ligados a aprobación exacta en Paquetes/ofertas/core Nicode. Copia por paso separado, verificación técnica y páginas posteriores; no intercepta herramientas nativas externas |
| Sonda pública | nwm.monitor y sitio | public_monitoring reciente | Configuración local del sitio; resultado HTTP/TLS y huecos desconocidos |
| Avisos OSV | nwm.monitor y sitio | external_advisories reciente | POST explícito; identidad exacta y cobertura limitada |
| Actualizar extensión | nwm.update y sitio | Capacidad updates aceptada | Proveedor/integridad/revisión; confirmación ligada al permiso; resultado o incertidumbre |
| Actualizar varias ofertas | nwm.update y acceso a todos los sitios seleccionados | Capacidad updates por sitio | Selección fija, preparación por turnos, revisión individual, aprobación global, piloto y parada ante incertidumbre |
| Autorizar versiones futuras | nwm.autoupdate, nwm.update, nwm.backup, nwm.monitor y sitio | Capacidad autoupdates y consentimiento root local con extensiones, regla, ventana y caducidad | Aprobación recurrente separada, copia/páginas obligatorias, una extensión por periodo; CLI, pausa y reconciliación sin reinstalar |
| Ciclo de extensiones | nwm.lifecycle y sitio; autor/ACL se revalidan | Credencial lifecycle y alcance root de acciones/identidades | Selección fija, plan exacto, protecciones, confirmación global y CLI/verificación fresca. Cancelación solo antes de efectos; incertidumbre sin repetición |
| Actualizar Joomla | nwm.coreupdate y sitio | Capacidad core aceptada | Preparar → confirmar cola → CLI → verificación nueva. Proveedor oficial TUF y ZIP autenticado; actualización real 5.4/6 ensayada |
| Cancelar cola Joomla | nwm.coreupdate y sitio | Capacidad core | Solo antes de reservar instalación; recibo duradero, sin rollback |
| Distribuir/actualizar ZIP aprobado | nwm.deploy y sitio; aprobar código exige root de Central | Capacidad deployments y ventana local | Todos o selección fija → revisión individual → piloto → confirmación funcional → resto; CLI y verificación fresca |
| Copias recurrentes | nwm.backup y sitio | Capacidad backups y perfil local | Frecuencia y autorización continua explícitas; sin solapar inciertos; fecha real y aviso de atraso |
| Copia de proveedor | nwm.backup y sitio | Capacidad backups, proveedor y perfil aprobados | Confirmación de perfil/recursos; pasos secuenciados; no repetir inciertos |
| Limpiar cachés | nwm.actions y sitio | Capacidad actions + cache_clear | Checkbox y POST/CSRF; grupos fijos; bloqueo frente a mantenimiento conflictivo |
| Opciones operativas | nwm.actions y sitio | config_read y permiso de cada grupo | Consultar valores → elegir cambios → confirmar; revisión concurrente obligatoria |
| Organizar sitio/grupos | Administración de Central y sitio | No modifica el Joomla supervisado | Metadata y ACL nativa; denegaciones heredadas se respetan |
| Trabajos/lotes | Permiso de cada acción y sitio | Se comprueba de nuevo al ejecutar | Hasta veinte sitios; autor revalidado; pausa/cancelación de pendientes |
| Informes | Lectura de cada sitio | Datos ya compartidos | PDF/HTML/CSV fechados y diseño por bloques; sin secretos ni inventarios completos |
| Plantillas de informes | Acceso al componente; propietario de la plantilla | No modifica el sitio supervisado | Marca/logotipo, vista previa de muestra; revisión concurrente y confirmación de borrado |
| Informes programados | Administración de Central y lectura de cada sitio al ejecutar | Destinatario autorizado explícitamente | Diseño completo aprobado; editar exige nueva autorización; pausa, retirada y revisión exacta de inciertos sin reenviar |
| Canales de aviso | Administración de Central | Destinatario/canal autorizado explícitamente | Reserva de envío; aceptación SMTP/webhook no acredita entrega final |

La capacidad no garantiza que una operación pueda ejecutarse: también se comprueban identidad, credencial, versión, requisitos, caducidad, offline y gate cuando corresponda. Ninguna oferta en caché autoriza una escritura.

Las opciones modificables son caching, cachetime, gzip, debug y offline. Las credenciales y configuración de base de datos no se consultan ni editan. Los grupos de permisos operativos se deciden en Conector. No existe una shell o edición libre de configuración.

Las copias de Akeeba utilizan el destino, cifrado y conservación del perfil local. Central no descarga archivos ni recibe las claves de ese proveedor. Su integración necesita todavía validación con Akeeba Professional real.

Los avisos críticos se muestran junto a la confirmación. La explicación ampliada queda en la ayuda de su concepto. El catálogo, la revisión, el acceso, la cola y la recuperación conservan páginas separadas. Un fallo no se sustituye por éxito en caché.

En el propio Central se admiten inventario, permisos, opciones y preparación de ofertas en proceso. Joomla, extensiones locales y distribución de paquetes se instalan fuera de la petición, por CLI. No introducir llamadas HTTP a sí mismo para el inventario ni sustituir clases del componente durante la petición que las está ejecutando.

Integridad del núcleo: solicitar lectura por lotes, consultar o cancelar bajo nwm.integrity y grant propio. No modifica archivos/offline ni concede instalar. Ruta y alcance: [Integridad](core-integrity.md).


Seguridad de archivos y extensiones: ver [el contrato vigente](security-monitoring.md). Permiso security y ACL nwm.security independientes; reconocimiento con autorización local y nwm.securityreview. CLI de lectura propio, recurrencia, referencias revisadas, añadidos/terceros, indicadores, ClamAV opcional y feed oficial VEL. No reparar ni borrar archivos, no tratar cobertura desconocida como limpia.

## Acceso temporal y actividad administrativa

[Guía y contrato](administrator-access.md): cuenta autorizada localmente, MFA nativo obligatorio, pases de un uso, sesiones acotadas y retirada específica. Actividad inicialmente desactivada, eventos/datos consentidos, ACL y credenciales independientes `access` / `adminactivity`, historial, recurrencia y avisos. No se repite una emisión incierta ni se presenta el registro como auditoría completa.

API de gestión: [contrato y OpenAPI](management-api.md). Claves propias de Central, autoridad por scope/sitio y actor, caducidad, confirmación exacta e idempotencia; Jobs revalida la delegación antes de efectos nuevos. Credenciales solo por UI root/HTTPS; no se activa la API general de Joomla.

Archivos y editor remoto: [contrato y recorrido](remote-files.md). Carpetas propias locales, lectura/escritura separadas, revisión exacta, copia AEAD, CLI/verificación y restauración. Cron común maintenance.php para actualizaciones, usuarios y archivos. API/MCP no obtienen estos permisos.

Clonado privado: origen y receptor tienen ACL/grants propios. Dos revisiones y
confirmaciones separadas, perfiles locales con DB/carpeta nuevas, captura cifrada
y creación/verificación por el cron común. Central conserva metadatos y nunca
recibe DB/password/acceso inicial; no publica ni sobrescribe sitios. [Recorrido](cloning.md).
