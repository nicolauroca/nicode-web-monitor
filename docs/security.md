# Seguridad: alcance y revisión vigente

Nicode Web Monitor **1.1.1-dev.16**, 13 de diciembre de 2026. Desarrollo previo
a beta; esta revisión interna no es una auditoría independiente ni certifica
ausencia de vulnerabilidades. La evidencia ejecutada está en [verification.txt](verification.txt).

## Modelo de confianza

Central guarda credenciales reutilizables para los sitios. Se cifran con una clave
derivada del secret de Joomla y se ligan al sitio/propósito; el cifrado no protege
contra un atacante que controle la aplicación Central o su configuración completa.
Una intrusión en Central puede exponer los datos permitidos y aprovechar las
capacidades de mantenimiento habilitadas y sus precondiciones locales.

El Conector concede lectura por categorías y mantenimiento por capacidades
independientes. Su inventario remoto se trata como entrada no confiable en Central.
No hay aislamiento por cliente/equipo ni ACL por sitio: los permisos actuales son
los de cada componente Joomla. No presentar Central como un servicio multicliente
con separación de datos entre clientes.

La supervisión del mismo Joomla usa un camino local autenticado, no una excepción
HTTP a la política de destinos públicos. Los dos paquetes y propietarios siguen
siendo independientes.

## Protecciones revisadas en el código

| Límite | Protección actual | Alcance |
| --- | --- | --- |
| Transporte | HTTPS, certificado/dominio comprobados, sin redirecciones ni proxies heredados | Requiere TLS y entorno PHP/proxy correctamente configurados |
| Destino de red | URL canónica, validación de todos los resultados DNS y dirección pública fijada | SSRF/DNS rebinding; no permite intranet desde el formulario |
| Vinculación | Código aleatorio de 256 bits, hash, diez minutos, permisos y recibo ligado a la petición | Quien obtiene el código vigente puede intentar usarlo; no compartirlo |
| Autenticación | Credenciales por sitio/capacidad; hashes en Conector, cifrado autenticado en Central | No son contraseñas de usuario; deben poder revocarse |
| Escrituras administrativas | POST, CSRF y ACL; confirmación en servidor para revocar o ejecutar mantenimiento | No confiar en ocultar botones o validar solo en JavaScript |
| Inventario | Allowlist, límites, consentimiento local, escape al mostrarlo | No se ejecuta PHP/HTML recibido como inventario |
| Mantenimiento | Credenciales distintas, preparación local, exclusión compartida y conciliación | Operaciones experimentales; una confirmación no acredita recuperación |

Se han revisado estos límites para decidir el endurecimiento de esta entrega.
No se afirma que se haya auditado de extremo a extremo cada motor de actualización,
proveedor, extensión de terceros o sistema de alojamiento.

## Cambios aplicados

### Separación completa de la credencial de copias

La revisión encontró una comprobación incompleta: copias rechazaba la credencial
de inventario, pero no todas las de mantenimiento. El Conector ahora deshabilita
copias si su hash coincide con inventario, extensiones o Joomla, antes de invocar
el proveedor. Central también rechaza registrar para copias el secreto ya usado
en extensiones. Se prueban las tres colisiones y el caso válido con proveedor
sintético. No se atribuye una intrusión o explotación observada a este hallazgo.

### Revocación completa desde el Conector

Conector → Accesos incluye **Revocar todos los accesos**, con explicación breve,
aviso visible y checkbox obligatorio. Requiere permisos core.manage y core.admin
del Conector, POST y token CSRF. No admite invitados ni cuentas bloqueadas.

Se vacían juntos los hashes de inventario, copias, extensiones y Joomla y se elimina
la credencial pendiente. Las dos escrituras se confirman en una transacción; un
fallo revierte ambas. Se conserva la política de consulta y la configuración local.
Puede utilizarse aunque el inventario ya esté desconectado y queden credenciales
avanzadas. Para recuperar acceso se necesita vinculación nueva y renovar los
secretos avanzados; no restaurar una credencial que se sospeche comprometida.

La desconexión ordinaria continúa retirando solo inventario. El callback de
desinstalación del componente Conector ahora retira las cuatro credenciales, para
no dejar mantenimiento remoto autorizado si el motor permanece instalado.

Revocar impide nuevas autenticaciones. No interrumpe una petición que ya superó
la autenticación, no cancela la cola CLI y no deshace cambios. Los diarios,
directorios y propietarios de mantenimiento se conservan para revisar efectos.
Revocar el Conector de este Joomla no elimina los sitios que su Central supervise.

### Presupuesto de peticiones HTTP

| Ruta / capacidad | Por bucket de origen y minuto | Global por instalación y minuto |
| --- | ---: | ---: |
| Vinculación pública en Central | 30 | 240 |
| Inventario HTTP en Conector | 120 | 600 |
| Mantenimiento HTTP en Conector, compartido entre herramientas | 600 | 1.200 |

Son ventanas fijas de sesenta segundos. Se usa exclusivamente REMOTE_ADDR del
servidor, sin confiar en Forwarded/X-Forwarded-For. La dirección normalizada pasa
por HMAC con el secret local a uno de 256 buckets. No se guardan IPs, tokens ni
claves elegidas por el visitante. Las colisiones, NAT y proxies pueden compartir
presupuesto. El bucket global tiene slot cero. Máximo 257 filas en Central y 514
en Conector; el crecimiento no depende del número de visitantes. Las tablas
pertenecen a sus extensiones y no se comparten entre propietarios.

El incremento es atómico en MySQL/MariaDB. Las peticiones concurrentes no pueden
aumentar el cupo; ante carreras se puede admitir alguna menos. Un reloj anterior
no reinicia un contador más nuevo. Un origen agotado deja de consumir el global.
No se leen inventarios, crean altas o ejecutan acciones al rechazar por presupuesto.
Un fallo del control devuelve 503 y no continúa con el trabajo protegido.

Al superar el cupo se devuelve 429 con Retry-After y JSON privado no cacheable.
El cliente de vinculación explica que hay que esperar y repetir el mismo intento
mientras siga vigente. El cliente de inventario muestra el límite como fallo de
consulta, no como una observación reciente. No hay reintento automático de efectos.
Un rechazo durante mantenimiento exige consultar estado antes de decidir continuar.

Esto limita trabajo de la aplicación después de arrancar Joomla. No sustituye
límites del servidor, WAF, protección de red ni defensa frente a DDoS. Un atacante
distribuido puede agotar el cupo global y afectar consultas legítimas. La colección
local interna no atraviesa el presupuesto HTTP; no es una ruta seleccionable por JSON.

## Revisión ligada al permiso preparado

Extensiones incorpora descubrimiento de metadatos y revisión completa de paquetes
locales antes de confirmar. Ambas lecturas requieren la credencial independiente
de actualizaciones y no instalan ni reservan el gate remoto. Central invalida
una revisión anterior si falla una nueva; solo ejecuta con el hash que mostró el
formulario, offline observado, gate disponible y permiso vigente. Conector vuelve
a comprobar paquete, identidad, versión y hash del permiso antes de efectos.
Se conserva el plan aprobado junto al marcador duradero de incertidumbre y la
reconciliación rechaza otro plan. Una captura recuperable y escritores detenidos
siguen siendo declaraciones locales, no pruebas que esta lectura pueda acreditar.
Contrato, cotas y límites: [update-planning.md](update-planning.md).

## Validación que sigue pendiente antes de producción

- Revisión independiente y pruebas adversarias sobre una matriz de PHP, motores
  de base de datos, servidores, proxies y hostings representativos.
- Revisión completa de preparación, fuentes de paquetes, licencias, ejecución,
  recuperación y fallos de actualización de extensiones/core. No habilitar lotes
  o cambios de configuración mediante un ejecutor genérico.
- Auditoría de accesos, aviso de eventos de seguridad, caducidad y rotación guiada
  de credenciales. No hay todavía un registro de seguridad inmutable externo.
- Revisión de dependencias y avisos vigentes de Joomla/PHP/libsodium/cURL en cada
  despliegue; esta entrega no contiene un escáner CVE ni acredita sus versiones.
- Protección operativa de Central: MFA para administradores, mínimo privilegio,
  actualizaciones, copias verificadas, logs sin secretos y respuesta a incidentes.
  El componente no puede asegurar estos controles del alojamiento por sí solo.

Referencia de revisión: [OWASP ASVS](https://asvs.owasp.org/) y
[OWASP REST Security Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/REST_Security_Cheat_Sheet.html).
Son criterios de trabajo, no una afirmación de conformidad.
