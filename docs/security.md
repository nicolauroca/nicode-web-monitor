# Seguridad — modelo vigente

**1.2.0-dev.1, desarrollo previo a beta.** Hay controles y pruebas internas; no una auditoría independiente ni una garantía de seguridad absoluta. [Evidencia actual](verification.txt) y [criterios de cierre](product-roadmap.md).

## Autoridad y separación

El administrador local conserva la autoridad sobre su Joomla. Solo un superusuario puede conceder mantenimiento o preparar cuentas/proveedores. Inventario, extensiones, Joomla, copias y acciones tienen credenciales Nicode separadas; aceptar una no concede las demás. El token API de Akeeba es distinto y permanece cifrado localmente.

Las cuentas ordinarias de Central necesitan acceso al componente y pertenencia explícita al asset del sitio, además de la acción correspondiente. Se comprueba en servidor para directorio, consultas, historiales, acciones, tareas y exportaciones. Las denegaciones heredadas Joomla tienen prioridad. Los superusuarios conservan autoridad global; administrar el componente no se presenta como un rol aislado de cliente.

Actualizar extensiones o Joomla ejecuta código de sus paquetes: conceder esas capacidades equivale a delegar una autoridad elevada sobre el sitio. La conexión de inventario no la concede implícitamente.

## Conexión y transporte

- Código de vinculación de 256 bits y diez minutos; hash en DB, ligado a un administrador. Central verifica inventario antes del alta. La repetición exacta recupera su recibo.
- Grants de mantenimiento verificados contra el Conector y pendientes hasta aceptación en Central. Secretos cifrados y ligados a identidad/finalidad. Pendientes de aceptación caducan a las 24 horas.
- HTTPS con verificación de certificado y nombre, destinos públicos validados, pinning y límites de cuerpo/cabeceras/tiempo. No hay interruptor de TLS inseguro ni proxy implícito.
- SafeHttp valida cada salto de redirección; POST no se redirige. Authorization y X-Joomla-Token se retiran al cambiar de origen. Vinculación e inventario conservan sus contratos de redirección estrictos.
- Presupuestos HTTP persistentes por ámbito/origen y global, basados en REMOTE_ADDR, sin confiar en cabeceras proxy. Contadores acotados, 429/Retry-After y fallo cerrado. No son protección DDoS ni sustituyen el firewall del hosting.
- Entradas remotas, inventarios, nombres y respuestas se validan y escapan. No se muestran cuerpos de error, cabeceras, rutas o secretos remotos.

El propio Central usa inventario y grants en proceso con comprobación de identidad y credencial. Un payload HTTP no puede elegir el transporte local.

## Escrituras y recuperación

POST, CSRF, permisos de componente/sitio y confirmación explícita. Los campos ocultos no son una medida de autorización por sí solos. Las tareas vuelven a comprobar los permisos actuales del autor y ejecutor.

La preparación usa proveedores registrados para una identidad exacta y exige integridad y requisitos compatibles. No se aceptan rutas o URLs arbitrarias desde Central. Las licencias permanecen en el sitio. Un checksum acredita correspondencia con el proveedor consultado; no demuestra que su código sea inocuo.

La revisión de extensiones queda ligada al permiso exacto; el plan de Joomla, a su fingerprint. Cambiar permiso, baseline, caducidad u otras precondiciones impide instalar. MaintenanceGate y los diarios reservan antes de efectos. Una respuesta incierta nunca habilita reintento automático.

Joomla se instala mediante un ejecutor local independiente y se verifica en otro proceso. Una cancelación solo procede antes de reservar instalación y se registra de forma duradera. No hay rollback automático. El snapshot de DB del adaptador de core no sustituye una copia recuperable completa.

SafeConfiguration solo permite caching, cachetime, gzip, debug y offline. Exige revisión vigente y reemplazo atómico. No hay shell, edición libre de archivos ni consulta/modificación de claves o DB. Las acciones operativas respetan la exclusión frente a otro mantenimiento.

La cuenta API de Akeeba requiere 10.5+ y permisos restringidos: iniciar/consultar, perfiles aprobados, sin descarga/configuración ni login interactivo. Se evita el Secret Word y las API antiguas de permiso global. Provisión y protocolo están probados con simulador; falta runtime comercial real.

## Revocación

Revocar todos retira los cinco hashes Nicode y el estado de conexión/grants pendientes, bloquea la cuenta API creada por Nicode y conserva diarios/gates. Se mantiene la política de categorías y el canal de distribución. Desinstalar Conector bloquea también esa cuenta y retira credenciales; no reutilizar una credencial sospechosa.

La desconexión ordinaria retira solo inventario y conserva las políticas locales y mantenimiento. Revocar impide nuevas autenticaciones; no cancela una petición ya autorizada, no deshace efectos y no borra una reserva incierta. El ejecutor de core vuelve a exigir autorización local vigente.

Los cambios de parámetros del Conector comparten un bloqueo. El formulario del plugin no lleva secretos/identidad ocultos que puedan restaurar credenciales con un formulario antiguo.

## Privacidad, alertas y límites

Trece categorías con denegación previa al lector. Usuarios/contenidos solo agregados. Las nuevas recepciones sustituyen categorías revocadas; denegar no recupera lo ya recibido por otra instalación.

Sondas públicas y OSV necesitan permiso local específico reciente. Puede haber un intervalo de hasta quince minutos, más un minuto de tolerancia de reloj, antes de conocer una revocación si no se recibe otro inventario. OSV recibe únicamente versión e identidad exacta del paquete Joomla. Su cobertura limitada no demuestra ausencia de vulnerabilidades de terceros.

Webhooks usan HTTPS público, HMAC sobre timestamp y cuerpo y un identificador de evento estable. El receptor debe validar firma, antigüedad y repeticiones. No se siguen redirecciones. SMTP requiere TLS explícito; accepted indica aceptación del transporte. Una entrega incierta no se repite sola.

CSV protege prefijos de fórmulas y limita el contenido a resúmenes fechados autorizados. Audit guarda actor/sitio/acción/resultado, no payloads ni credenciales. La autoridad de DB puede modificar ese registro: no es inmutable ni una auditoría externa.

Quedan ensayos adversarios y revisión independiente, matriz real de hosting, carga, recuperación y controles del propio servidor: actualizaciones, usuarios/MFA, TLS, correo, backups externos, cron y permisos privados. El observador de Central necesita otro servidor. Solo se usan instalaciones desechables para fixtures; nunca se versionan secretos, inventarios, dumps ni entornos.
