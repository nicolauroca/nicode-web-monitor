# Seguridad — modelo vigente

**1.2.0-dev.22, desarrollo previo a beta.** Hay controles y pruebas internas; no una auditoría independiente ni una garantía de seguridad absoluta. [Evidencia actual](verification.txt) y [criterios de cierre](product-roadmap.md).

**Revocar todos** incluye las dos credenciales de clonado. El contador y la retirada usan el catálogo canónico de ámbitos; no se mantienen listas parciales independientes.

## Autoridad y separación

El administrador local conserva la autoridad sobre su Joomla. Solo un superusuario puede conceder mantenimiento o preparar cuentas/proveedores. Inventario y las diecisiete capacidades independientes tienen credenciales Nicode separadas; aceptar una no concede las demás. El token API de Akeeba es distinto y permanece cifrado localmente.

Las cuentas ordinarias de Central necesitan acceso al componente y pertenencia explícita al asset del sitio, además de la acción correspondiente. Se comprueba en servidor para directorio, consultas, historiales, acciones, tareas y exportaciones. Las denegaciones heredadas Joomla tienen prioridad. Los superusuarios conservan autoridad global; administrar el componente no se presenta como un rol aislado de cliente.

Instalar/distribuir paquetes o actualizar extensiones/Joomla ejecuta código: conceder esas capacidades equivale a delegar una autoridad elevada sobre el sitio. La conexión de inventario no la concede implícitamente.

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

La preparación usa proveedores registrados para una identidad exacta y exige integridad y requisitos compatibles. No se aceptan rutas o URLs arbitrarias desde Central. Distribución solo acepta
el endpoint HTTPS fijo del Central vinculado y un ZIP aprobado por root. Las licencias permanecen en el sitio. Un checksum acredita correspondencia con el proveedor consultado; no demuestra que su código sea inocuo.

Los proveedores TUF de Joomla se verifican con la biblioteca nativa y la raíz
ya instalada. El transporte conserva TLS y destinos públicos fijados, límites y
presupuesto global. La caché verificada se persiste con bloqueo y comparación
concurrente en InnoDB. Un proveedor TUF registrado tiene prioridad sobre XML:
fallar su verificación bloquea la consulta. Tamaño y digest del paquete se
contrastan con el target autenticado antes de preparar. Esto no acredita que el
código distribuido carezca de vulnerabilidades. Ver [contrato](core-updates-tuf.md).

La revisión de extensiones queda ligada al permiso exacto; el plan de Joomla, a su fingerprint. Cambiar permiso, baseline, caducidad u otras precondiciones impide instalar. MaintenanceGate y los diarios reservan antes de efectos. Una respuesta incierta nunca habilita reintento automático.

Joomla se instala mediante un ejecutor local independiente y se verifica en otro proceso. Una cancelación solo procede antes de reservar instalación y se registra de forma duradera. No hay rollback automático. El snapshot de DB del adaptador de core no sustituye una copia recuperable completa.

SafeConfiguration solo permite caching, cachetime, gzip, debug y offline. Exige revisión vigente y reemplazo atómico; esta acción no consulta ni modifica claves o DB. No hay shell. El editor de archivos tiene contrato, carpetas y permisos independientes; los textos compartidos pueden contener secretos, por lo que su propietario debe revisar el alcance. Ver [Archivos](remote-files.md). Las acciones operativas respetan la exclusión frente a otro mantenimiento.

La cuenta API de Akeeba requiere 10.5+ y permisos restringidos: iniciar/consultar, perfiles aprobados, sin descarga/configuración ni login interactivo. Joomla exige `core.api` además de `core.manage`: se concede solo en `com_akeebabackup`, nunca globalmente ni para otros componentes. La renovación explícita comprueba que la cuenta sigue siendo exclusiva y repone ese permiso acotado. Se evita el Secret Word y las API antiguas de permiso global. La provisión usa usuarios/ACL Joomla reales; el protocolo utiliza proveedor simulado y falta runtime comercial real.

## Revocación

Revocar todos retira los dieciocho hashes Nicode y el estado de conexión/grants pendientes, bloquea la cuenta API creada por Nicode y conserva diarios/gates. Se mantiene la política de categorías y el canal de distribución. Desinstalar Conector bloquea también esa cuenta y retira credenciales; no reutilizar una credencial sospechosa.

La desconexión ordinaria retira solo inventario y conserva las políticas locales y mantenimiento. Revocar impide nuevas autenticaciones; no cancela una petición ya autorizada, no deshace efectos y no borra una reserva incierta. Los ejecutores de core y distribución vuelven a exigir autorización local vigente.

Los cambios de parámetros del Conector comparten un bloqueo. El formulario del plugin no lleva secretos/identidad ocultos que puedan restaurar credenciales con un formulario antiguo.

## Privacidad, alertas y límites

Trece categorías con denegación previa al lector. Usuarios/contenidos solo agregados. Las nuevas recepciones sustituyen categorías revocadas y eliminan los detalles de sus cambios en Central dentro de la misma transacción; la denegación debe recibirse para aplicarse. No retira exportaciones ya descargadas.

Sondas públicas y OSV necesitan permiso local específico reciente. Puede haber un intervalo de hasta quince minutos, más un minuto de tolerancia de reloj, antes de conocer una revocación si no se recibe otro inventario. OSV recibe únicamente versión e identidad exacta del paquete Joomla. Su cobertura limitada no demuestra ausencia de vulnerabilidades de terceros.

Webhooks usan HTTPS público, HMAC sobre timestamp y cuerpo y un identificador de evento estable. El receptor debe validar firma, antigüedad y repeticiones. No se siguen redirecciones. SMTP requiere TLS explícito; accepted indica aceptación del transporte. Una entrega incierta no se repite sola.

CSV protege prefijos de fórmulas y limita el contenido a resúmenes fechados autorizados. Audit guarda actor/sitio/acción/resultado, no payloads ni credenciales. La autoridad de DB puede modificar ese registro: no es inmutable ni una auditoría externa.

Quedan ensayos adversarios y revisión independiente, matriz real de hosting, carga, recuperación y controles del propio servidor: actualizaciones, usuarios/MFA, TLS, correo, backups externos, cron y permisos privados. El observador de Central necesita otro servidor. Solo se usan instalaciones desechables para fixtures; nunca se versionan secretos, inventarios, dumps ni entornos.


La distribución usa una sexta credencial y ACL nwm.deploy. Solo root aprueba archivos ejecutables y sus requisitos. Los enlaces de descarga se limitan al destino y caducan; se retiran al confirmar la preparación. El Conector rechaza cualquier origen que no sea su Central vinculado. El plan incluye baseline de todas las extensiones y no autoriza adopción de hijos ajenos, retrocesos ni ejecución bajo una autorización local renovada. El instalador solo corre en CLI, con reserva previa y verificación posterior fresca. Un resultado incierto conserva la exclusión. Las dependencias no declaradas y el comportamiento de scripts no pueden demostrarse compatibles mediante metadatos: el piloto requiere revisión funcional.

## Protecciones de despliegue y páginas

La política por sitio añade restricciones a Paquetes, ofertas de extensiones y Joomla core gestionados por Nicode: copia reciente del perfil exacto o copia específica antes de instalar, y páginas posteriores si se exigen. La política y criterios quedan ligados al plan; cambios, permisos revocados o consentimiento caducado bloquean la continuación. Las reservas se enlazan duraderamente antes de contactar con el proveedor. No repetir inicio ni un paso incierto; se lee la misma operación. Cancelar solo retira reservas sin petición remota; una copia iniciada conserva su resultado y pasos.

Las páginas requieren el consentimiento independiente page_checks, denegado de entrada. La sonda de portada no lo concede. GET sin cookies/credenciales, origen fijo del sitio, TLS/pinning, sin redirecciones, rutas canónicas sin parámetros ni administrador/API, 512 KiB y diez segundos. Se evalúa HTML estático; no se ejecutan scripts ni se guardan cuerpos. La ausencia de evidencia completa no habilita instalar/continuar. El piloto sigue requiriendo comprobación funcional. La confirmación de core/ofertas liga también la política capturada; la comprobación previa nunca instala. Los estados de trabajos distinguen instalación incierta, instalación técnica y páginas posteriores. Las herramientas nativas que se abren fuera de Nicode conservan sus controles propios. [Guía](deployment-protection.md).

## Documentos y programaciones

Los diseños son privados por autor, con cuota serializada y revisión obligatoria
para editar/borrar. No conceden acceso a un sitio. Exportar y ejecutar una
programación vuelve a evaluar el acceso del autor a los sitios actuales. Cambiar
el diseño, destinatario, formato o intervalo de una programación exige nueva
autorización explícita. El diseño aprobado se guarda completo: cambiar o eliminar
su plantilla original no cambia lo que se envía.

El PDF usa Dompdf 3.1.6 con dependencias fijadas y aisladas bajo un espacio de
nombres propio. No se carga Composer dentro de Joomla ni hay descargas al generar.
Los recursos incorporan licencias, revisiones y hashes de procedencia. No acepta
HTML/CSS de usuario, URL de imágenes ni opciones del motor; desactiva recursos
remotos, PHP y JavaScript. PNG/JPEG acotados se decodifican con GD y se vuelven a
codificar para retirar metadatos. Texto y valores remotos se escapan; CSV neutraliza
fórmulas. Fuentes empaquetadas y temporales aleatorios privados fuera del webroot;
la limpieza solo recorre la carpeta creada por la operación, sin seguir enlaces.

La reserva del periodo precede al envío SMTP. Una entrega incierta queda pausada
y fuera de la selección del ejecutor aunque se interrumpa la persistencia de esa
pausa. Revisar exige el intento exacto y no marca entrega ni reenvía ese periodo.
Los ensayos del transporte nativo usan un receptor TLS local, incluida CA no fiable
y pérdida de confirmación después de DATA; no acreditan un buzón externo.

## Lotes de ofertas y cola local

La selección se reconstruye desde observaciones autorizadas; no acepta versiones,
URL o credenciales libres. Cada destino conserva identidad, plan, revisión y
protección propios. La preparación por turnos necesita consentimiento independiente
de la instalación. Una respuesta de preparación perdida pasa a consulta; coincidencias
ambiguas/truncadas no permiten adopción ni repetición automática del POST.

La aprobación rechaza paquetes solapados y revalida planes, permisos, política y
copias. Un piloto verificado necesita comprobación funcional antes de continuar.
Jobs vuelve a comprobar al autor y serializa por servidor. Cancelar el resto conserva
exclusión por cola/incertidumbre/páginas pendientes. La reconciliación solo lee y no
reactiva lotes cancelados. El contexto Joomla/PHP/DB preparado debe coincidir al instalar.

Las extensiones del mismo Central se instalan por CLI, nunca durante su petición
administrator. Cola privada con revisión/permiso exactos y bloqueo compartido con
cancelación. El superusuario local del Conector puede cancelar antes de reservar
instalación incluso después de revocar el permiso del Central. Esto no resuelve ni
borra una instalación ya iniciada. No se reactivan credenciales para cancelar.

La cancelación duradera se comprueba antes de efectos en todos los puntos de entrada
de extensiones, incluidos los endpoints directos simples/compuestos y dentro del
gate. Los diarios de una instalación ya reservada prevalecen. El superusuario del
mismo Joomla puede leer/reconciliar su resultado local aunque el permiso de Central
esté revocado; se exige la identidad local y ACL del sitio. Esa excepción es solo
lectura: preparar y ejecutar siguen exigiendo el permiso/credencial vigentes.
Una cola local aún activa también bloquea ejecución por HTTP, incluso con permiso
válido y revisión exacta. La condición de CLI se comprueba de nuevo dentro del gate;
la consulta de diarios y cancelaciones no dispara el instalador.

## Autoridad sobre versiones futuras

La capacidad autoupdates tiene secreto y ACL nwm.autoupdate independientes. El root
local fija identidades (sin núcleo protegido/locked ni hijos ajenos), regla de versión,
horario y caducidad. Su consentimiento liga ambos hashes manual/automático; rotarlos
invalida la autorización. Central solo elige un subconjunto y una regla más restrictiva.
Nunca versiones mayores ni formatos prerelease/desconocidos por este recorrido.

La declaración recurrente de exclusión de escritores y recuperación solo se configura
localmente. Central no puede ampliarla ni activar offline desde HTTP. La oferta debe
estar confirmada por un proveedor registrado antes de pedir la apertura del CLI.
La configuración y reserva se escriben de forma duradera antes de efectos. El CLI
restaura únicamente el estado propio si el hash sigue intacto; un cambio concurrente,
diario incierto o gate retenido obliga a revisión local. No publicar automáticamente
un Joomla que ya estaba offline. La revisión de negocio sigue siendo responsabilidad
del operador; copia comprobada y páginas son requisitos adicionales, no una garantía.
Un cambio del archivo de configuración antes de los efectos también bloquea el
instalador. El cierre local revisado exige root, CSRF, confirmación y el hash actual
del archivo. Conserva su contenido y solo admite ausencia de preparación, cancelación
durable o instalación confirmada. Puede liberar exclusivamente su propia reserva con
resultado terminal conocido. Nunca libera un diario incierto ni una reserva ajena;
tampoco reactiva una política de Central.

La aprobación recurrente de Central liga selección, revisión local y protección. Cada
periodo tiene una sola operación, sin reenvíos para recuperar respuestas. Jobs revalida
actor, ACL, epoch y protecciones antes de enviar; después solo consulta el mismo recibo.
Pausar no interrumpe instaladores; reaprobar no revive trabajos viejos. Un estado
incierto o postchecking mantiene la reserva del grupo de servidor entre turnos.
Si el autor pierde sus permisos después del envío, se deniega la consulta automática
sin convertir su reserva pendiente en un trabajo revocado ya resuelto. Otro operador
autorizado debe consultar el resultado; los nuevos envíos del grupo siguen bloqueados.
La revocación local bloquea inmediatamente efectos nuevos; Central reflejará el cambio
al consultarlo o en su siguiente turno elegible, sin sondear fuera del horario aprobado.

## Ciclo remoto de extensiones

La capacidad lifecycle tiene secreto propio, ACL nwm.lifecycle y alcance root local
de acciones/identidades. Se revalidan actor, revisión, hash, caducidad, baseline,
configuración, dependencias y entorno al encolar y antes de reservar efectos.
NativeLifecycle solo usa rutas instaladas canónicas; no acepta código, SQL o ruta
elegibles por payload. Desinstalar sí ejecuta scripts ya instalados del fabricante.
Cada POST queda reservado antes de enviar. La cancelación de ausencia usa el mismo
lock que preparar y deja un sello que deniega peticiones tardías. started sin resultado
confirmado conserva el gate y no se repite. Revocar después de efectos no impide
verificar su resultado: se exceptúan de la comparación posterior solo los parámetros
de nuestro plano de control, nunca identidades/versiones/estados ni la revalidación
anterior a efectos. Root local puede cancelar no iniciados y leer pruebas propias
sin restaurar acceso remoto. [Contrato y límites](extension-lifecycle.md).

Integridad tiene un ámbito propio, independiente de inventario y de instalar código. Solo rutas del ZIP oficial exacto; SHA256 de asset oficial sobre HTTPS/pinning, sin URL/ruta elegible por usuario. El ZIP no se extrae/ejecuta. Resultados contienen rutas relativas y tipos, nunca contenidos. Fallos, revocación e interrupciones no acreditan coincidencia. No hay reparación ni garantía contra un PHP/servidor comprometidos; core-integrity.md fija límites y confianza.

## Análisis de calidad y servicios externos

Seis consentimientos locales separados y ACL nwm.quality por sitio; configurar
claves requiere root global. Claves cifradas con CredentialVault, nunca rellenadas
en formularios, inventario, exportaciones ni mensajes de error. PSI necesita su
parámetro key documentado; se envía por TLS y no se conserva la URL de API.

Solo rutas HTTPS públicas del sitio, sin query, fragmento, HTTP auth, cookies,
cabeceras de usuario ni scripts; endpoints oficiales fijos. Validación pública y
pinning DNS/TLS conservados; redirecciones de recursos GTmetrix acotadas con retirada
de Authorization al cambiar de origen. Se conserva JSON allowlisted, no HTML, DOM,
capturas ni trazas de terceros. Una recomendación nunca ejecuta cambios remotos.

Una aprobación de diez minutos tiene identidad idempotente y selección fija.
Presupuesto reservado e inicio durable antes del POST. Pérdida de respuesta o caída
de proceso: incertidumbre, sin replay y política pausada. Los identificadores
conocidos permiten solo GET de la misma prueba. Revocación/cancelación concurrente
no se deshace por una respuesta tardía. Un identificador adjuntado manualmente no
habilita comparaciones con condiciones supuestamente verificadas.

El timeout ampliado hasta 120 segundos está restringido a CLI creado por código;
el valor por defecto de SafeHttp permanece en 30 segundos. No hay navegador local
en el hosting, acceso a administrador por los proveedores ni capturas autenticadas.
La API comercial y su facturación deben validarse con la cuenta del operador.
La validación y el pinning descritos protegen las conexiones que realiza Central.
El navegador del servicio externo utiliza su propia red, DNS y política de
redirecciones; Central no controla esa infraestructura ni su conservación de datos.


Seguridad de archivos y extensiones: ver [el contrato vigente](security-monitoring.md). Permiso security y ACL nwm.security independientes; reconocimiento con autorización local y nwm.securityreview. CLI de lectura propio, recurrencia, referencias revisadas, añadidos/terceros, indicadores, ClamAV opcional y feed oficial VEL. No reparar ni borrar archivos, no tratar cobertura desconocida como limpia.

## Acceso temporal y actividad administrativa

[Guía y contrato](administrator-access.md): cuenta autorizada localmente, MFA nativo obligatorio, pases de un uso, sesiones acotadas y retirada específica. Actividad inicialmente desactivada, eventos/datos consentidos, ACL y credenciales independientes `access` / `adminactivity`, historial, recurrencia y avisos. No se repite una emisión incierta ni se presenta el registro como auditoría completa.

API de gestión: [contrato y OpenAPI](management-api.md). Claves propias de Central, autoridad por scope/sitio y actor, caducidad, confirmación exacta e idempotencia; Jobs revalida la delegación antes de efectos nuevos. Credenciales solo por UI root/HTTPS; no se activa la API general de Joomla.

## Puente MCP

El [puente stdio](mcp.md) usa la API delegada, fija origen/credencial por configuración y verifica TLS/DNS público. No abre puertos ni sigue redirecciones/proxies. Las respuestas son datos no fiables; no deben convertirse en instrucciones de agente. Lectura por defecto y habilitación explícita del operador para herramientas de escritura; configurar aprobación en el cliente. Las anotaciones y `confirmed=true` no prueban por sí solos consentimiento humano. Los límites efectivos permanecen en la API, ACL, scopes, revisión exacta y permisos locales de cada sitio.

## Análisis de ZIP

El [analizador de código](package-code-review.md) trabaja sobre bytes privados sin incluir PHP ni autoloaders de terceros. La carga queda pendiente; aprobación root separada y ligada a hash/motor/bytes, con aceptación adicional de avisos y bloqueo de cobertura incompleta o firma crítica. No es antivirus universal ni prueba de seguridad. Las comprobaciones de requisitos, permisos, copias, piloto y ejecución CLI se mantienen.

## Usuarios remotos

[Contrato](remote-users.md): consultas y modificaciones con credenciales distintas y opt-in por datos, grupos y acciones locales. Sin contraseñas/MFA/tokens en la API. Cuentas administrativas/API y grupos fuera de alcance protegidos. Plan Source AEAD, Central solo metadatos, HTTP no ejecuta eventos; CLI revalida actor/política/credencial/baseline y respeta el gate. Sesiones/tokens recordarme se retiran; copias de sesión obsoletas se cierran sin fabricar marcas MFA. Excepción de plugin deja incertidumbre sin replay y cierre local revisado; no se promete atomicidad de efectos externos.

Archivos y editor remoto: [contrato y recorrido](remote-files.md). Carpetas propias locales, lectura/escritura separadas, revisión exacta, copia AEAD, CLI/verificación y restauración. Cron común maintenance.php para actualizaciones, usuarios y archivos. API/MCP no obtienen estos permisos.

Clonado privado: [contrato](cloning.md). Origen/receptor con credenciales y ACL separadas, perfiles locales, atestación directa HTTPS y ciphertext autenticado por intento. Dos revisiones y fases CLI, cuenta DB restringida, configuración/acceso nuevos y verificación independiente. No sobrescribir/publicar webs ni repetir importaciones inciertas. Los secretos de terceros requieren revisión local; no es una herramienta universal de anonimización.
