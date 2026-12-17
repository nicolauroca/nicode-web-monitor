# API de gestión de Central

**Nicode Web Monitor 1.2.0-dev.19 · desarrollo previo a beta · API v1.**
El contrato es una lista cerrada de recursos y operaciones. Un cliente externo
no puede elegir una tarea PHP, URL de destino, comando del sistema ni credencial
del Conector. Se mantienen los permisos y las protecciones locales de cada sitio.

## Autorizar una integración

Un superusuario abre **Central → API → Nueva integración**. Elige nombre, cuenta
responsable, sitios concretos, funciones y caducidad de 1, 7, 30 o 90 días. Todo
empieza sin seleccionar. La cuenta necesita `core.manage` y **Usar API de gestión**
(`nwm.api`) en Central, además del ACL de cada función y la pertenencia a cada
sitio. Conviene usar una cuenta de servicio con los permisos mínimos.

La clave privada se muestra una sola vez. Su registro permanente conserva solo
el hash. El salto hasta esa pantalla usa una entrega cifrada en la sesión,
ligada al administrador y a la clave; se retira en la primera lectura y solo
se admite durante cinco minutos. No permite recuperar la clave más adelante.
Guárdala en el gestor de secretos de la integración. Para sustituirla, crea otra
clave y revoca la anterior. Bloquear la cuenta, exigirle restablecer contraseña,
retirarle permisos, caducar o revocar la clave impide nuevos pasos. Los sitios
añadidos después no se autorizan automáticamente. Hasta 50 claves activas y 100
sitios explícitos por clave; cada operación admite hasta 20 destinos. Hasta 100
planes nuevos por hora/clave, 40 trabajos API sin resolver por clave y 200 globales.
La fecha programada no puede superar la caducidad de la clave ni la revisión
nativa de una actualización/cambio de extensión.

La clave delega autoridad para el software que la custodie. No usa una sesión de
navegador ni sustituye un segundo factor interactivo. Sus escrituras requieren
revisión del plan y una segunda confirmación explícita de la integración. No
concedas scopes de escritura a una aplicación que solo necesite informes.

## Transporte y autenticación

La dirección parte de la URL pública HTTPS de Central, incluido su subdirectorio:

```text
https://central.example/index.php?option=com_nicodewebmonitor&task=api&route=v1/sites
Authorization: Bearer <CLAVE_PRIVADA>
Accept: application/json
```

La clave se acepta únicamente en esa cabecera. Nunca en URL, cuerpo, cookies o
`X-Joomla-Token`. El servidor debe conservar `Authorization` e `Idempotency-Key`
al transmitir a PHP y reconocer HTTPS de forma fiable. Las cabeceras de proxy no
habilitan confianza por sí solas. No se habilita CORS: las peticiones con `Origin`
se rechazan. Esta es una integración de servidor o aplicación local, no una clave
para insertar en JavaScript público.

No se necesita activar plugins Web Services ni conceder `core.login.api` o
`core.api`: este endpoint tiene credencial y ACL propios. La [API nativa de Joomla](https://manual.joomla.org/docs/next/web-services-api/)
es otra interfaz y sus tokens pueden tener un alcance diferente. Habilitar la
API de Nicode no abre la administración general de Joomla.

Respuestas JSON con `no-store`, `no-referrer` y `nosniff`. GET no instala código.
Las lecturas son observaciones fechadas: no confirman por sí solas el estado
actual del sitio. El perfil de copias se consulta en origen cuando se solicita.
La consulta de actividad conserva sus reglas de consentimiento y caducidad.

## Recursos

`route` y `page` son parámetros de consulta; `option` y `task` tienen los valores
fijos del ejemplo. La especificación [OpenAPI](management-api.openapi.json)
describe el transporte de consulta; no se exige SEF ni reescritura del servidor.

| GET `route` | Scope | Resultado |
| --- | --- | --- |
| `v1` | Clave vigente | Versión, funciones de la clave y caducidad. |
| `v1/sites` | `sites.read` | Sitios autorizados, estado de comprobación y fecha; 25 por página. |
| `v1/sites/{site}` | `sites.read` | Identidad visible y estado, sin secretos ni IP fijada de transporte. |
| `v1/sites/{site}/inventory` | `inventory.read` | Último inventario normalizado y consentido. |
| `v1/sites/{site}/changes` | `changes.read` | Diferencias permitidas, 25 por página. |
| `v1/sites/{site}/incidents` | `incidents.read` | Eventos recientes; calidad, seguridad y actividad exigen también sus scopes. |
| `v1/sites/{site}/quality` | `quality.read` | Historial de métricas y puntuaciones, sin claves de proveedores. |
| `v1/sites/{site}/security` | `security.read` | Hasta 100 entradas de historial de comprobaciones. |
| `v1/sites/{site}/activity` | `activity.read` | Historial autorizado, 20 por página; oculta datos cuando caduca el permiso. |
| `v1/sites/{site}/updates` | `updates.queue` | Preparaciones y revisión protegida de actualizaciones existentes. |
| `v1/sites/{site}/lifecycle` | `lifecycle.queue` | Planes existentes de activar/desactivar/desinstalar y su aprobación. |
| `v1/sites/{site}/backups` | `backups.create` | Perfiles de copia que permite el Conector. |
| `v1/commands/{id}` | Scope y sitios del plan | Plan, estado y trabajos de esa misma clave. |

No se comparten secretos cifrados, claves de proveedores, verificadores de acceso
temporal ni destinos de transporte privados. El permiso de inventario no autoriza
actividad administrativa ni mantenimiento. Los datos con consentimiento retirado
siguen las mismas reglas de purga/ocultación de la interfaz de Central.

## Preparar, confirmar y consultar

**POST** requiere `Content-Type: application/json`. Hasta 16 KiB, sin campos
adicionales ni estructuras abiertas de comandos. Crear el plan requiere una
cabecera `Idempotency-Key` de 16–80 caracteres ASCII: letras, números, `_` o `-`.
Conserva esa identidad hasta conocer el resultado. Repetirla con el mismo contenido
devuelve el mismo plan; con otro contenido se rechaza.

Ejemplo de cuerpo para `POST ...&route=v1/commands`:

```json
{
  "kind": "inventory",
  "sites": [12, 19],
  "payload": {},
  "scheduled_at": 1797508800
}
```

`scheduled_at` es una fecha Unix en segundos, desde ahora hasta siete días. El
ejemplo debe sustituirse por una fecha vigente. Preparar crea metadata local y
revisa autoridad/precondiciones; no encola ni inicia efectos remotos. El resultado
incluye `id`, `plan`, `review_hash`, `expires_at` y `state: prepared`. Revisa el plan
completo, destinos, acción, payload y fecha. La revisión dura como máximo 10 minutos.

| `kind` | Scope | `payload` |
| --- | --- | --- |
| `inventory` | `inventory.refresh` | `{}` |
| `cache` | `cache.clear` | `{}`; grupos de caché fijados por el producto. |
| `backup` | `backups.create` | `{"profile": 1}`; perfil aprobado localmente en cada destino. |
| `update` | `updates.queue` | `operation` y `review_hash` de una preparación existente. Un sitio por plan. |
| `lifecycle` | `lifecycle.queue` | `operation` y `review_hash` del plan protegido existente. Un sitio por plan. |

Las preparaciones de actualización/ciclo se realizan por sus recorridos nativos
de Central y se consultan por los recursos anteriores. Para `update`, la huella
es `protection.approval_hash`; para `lifecycle`, `approval_hash`. No sustituirla
por el hash del paquete o por la aprobación parcial del proveedor.

Confirmar usa **POST** `v1/commands/{id}/confirm`:

```json
{"confirmed": true, "review_hash": "<HUELLA_DEVUELTA_POR_EL_PLAN_API>"}
```

La huella de este segundo paso corresponde al plan API, que a su vez liga la
preparación nativa cuando exista. Se revalidan cuenta, clave, sitios, permisos,
credenciales y protecciones. La admisión a Jobs y el vínculo a la clave se guardan
en una transacción: no queda trabajo ejecutable si falla ese vínculo. Repetir la
confirmación devuelve el mismo resultado; no duplica trabajos.

`queued` significa aceptado en la cola, no actualización/copia completada.
La tarea **Operaciones** debe estar preparada en Central. El mantenimiento conserva
sus ejecutores CLI, ventanas, copias, requisitos, verificaciones y diarios. Central
puede ser uno de los destinos. No ejecutar instalaciones dentro de una petición API.

Consulta **GET** `v1/commands/{id}` hasta conocer cada resultado. Si se pierde una
respuesta, conserva la identidad y consulta/repite el mismo paso idempotente. Nunca
crees otro intento para repetir a ciegas una instalación o copia incierta.

## Cancelación, revocación y seguimiento

**POST** `v1/commands/{id}/cancel` con `{"confirmed": true}` cancela un plan sin
confirmar o sus trabajos pendientes/en pausa. No revierte efectos en curso.
`cancel_requested` indica que no se ha confirmado la cancelación de todo el lote;
se conservan los estados por trabajo. Otra clave de la misma cuenta no puede leer
ni confirmar ese identificador.

Revocar una integración desde su ficha impide nuevas consultas y nuevos efectos,
también de sus trabajos pendientes. El ejecutor revalida caducidad y autoridad.
Una petición ya autorizada puede terminar. Las comprobaciones posteriores de solo
lectura continúan sujetas al ACL nativo; los resultados inciertos y las copias a
medio ejecutar requieren su revisión nativa en **Mantenimiento → Trabajos**.

Cada clave tiene historial de uso sin token, cuerpo ni IP. Hasta 10.000 eventos
globales durante 30 días; últimos 50 visibles. Planes resueltos/expirados y claves
inactivas se depuran tras 30 días al usar la API o abrir su administración. Los
planes con trabajos sin resolver conservan sus referencias. La identidad de una
petición tiene ese periodo de conservación; no reutilices una identidad para
otra operación. Apagar PHP no ejecuta la limpieza.

## Errores y límites

`200` devuelve `{"ok":true,"api_version":1,"result":...}`. Errores:
`400` formato/confirmación; `401` clave inválida, caducada o revocada; `403` cuenta
o permiso; `404` recurso no disponible para esa clave; `405` método; `409` plan
cambiado/caducado, concurrencia o paso no confirmado; `429` presupuesto con
`Retry-After`. Hay un presupuesto fijo de dirección/origen y global, sin almacenar
IPs ni crear filas por cada clave suministrada. No se devuelven trazas o SQL.

Esta versión no expone carga de ZIP, Joomla core, creación de usuarios, cambios
arbitrarios de configuración, generación de pases de administrador ni gestión de
credenciales mediante API. No equivale a una API de administración general sin
límites. [Evidencia vigente](verification.txt) y [seguridad](security.md).

## Recuperación de preparaciones e integración MCP

`GET v1` incluye `server_time` (Unix, reloj de Central) y las capacidades
`request_lookup` e `intent_hash`. `GET v1/requests/{Idempotency-Key}` recupera el
mismo plan solo para la clave que lo creó, con las mismas comprobaciones actuales
de cuenta, scopes y sitios. Una identidad ausente o inválida no revela datos.

La preparación puede incluir la cabecera opcional `X-Nicode-Intent`: SHA-256
hexadecimal de una intención lógica del cliente. Se liga al hash del plan y se
devuelve en `plan.intent_hash`; vacío si no se aportó. Reutilizar la misma identidad
con otra intención devuelve `409`. No es firma, permiso ni sustituto de la revisión
exacta. Permite recuperar la misma preparación de «ahora» sin generar otra fecha.
El [puente MCP](mcp.md) usa este contrato y conserva todos los límites de la API.
