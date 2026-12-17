# Seguridad de archivos y extensiones

**1.2.0-dev.17 · desarrollo previo a beta.** Central → Seguridad → sitio. El
Conector conserva la decisión sobre cada lectura y el reconocimiento remoto.
Este bloque amplía la comparación oficial de [integridad del núcleo](core-integrity.md).

## Preparación

1. En Conector → Seguridad → Permisos y preparación, un superusuario local elige
   núcleo, extensiones/plantillas, archivos sin propietario y análisis de malware.
   Los archivos subidos no ejecutables y el reconocimiento desde Central están
   desactivados inicialmente. Los ejecutables dentro de imágenes/subidas se
   consideran dentro del alcance autorizado de archivos añadidos o de terceros.
2. Confirma una carpeta privada fuera de **cualquier** web publicada. No uses
   enlaces, una carpeta de otro sitio ni almacenamiento público. Se rechazan
   rutas dentro/por encima de este Joomla, enlaces y segmentos de navegación.
3. En Avanzado, entrega el permiso independiente de Seguridad. Acéptalo en Central
   desde los accesos del sitio. El inventario y los otros permisos no autorizan
   estas lecturas. El Joomla central puede supervisarse a sí mismo sin HTTP a sí mismo.
4. Copia el comando de Seguridad → Ejecutor y firmas al cron del alojamiento,
   cada minuto, con el PHP CLI de esa web y una sola instancia por sitio:

   ```sh
   php /ruta/joomla/administrator/components/com_nicodeconnector/cli/security.php
   ```

Central prepara el alcance consultando el Conector; la pantalla de confirmación
no inicia la lectura. Confirmar registra la solicitud y la pone en cola local.
Consultar recupera el mismo intento. Una respuesta perdida queda incierta y no
provoca otro envío de inicio ni de reconocimiento. Cancelar guarda una orden
duradera; un lote que ya está leyendo puede terminar antes de recogerla.

## Resultados y referencias legítimas

- Núcleo: SHA-256 y tamaño contra el ZIP oficial de la versión exacta, obtenido y
  validado mediante el mismo contrato de referencia oficial de integridad. No se
  extrae ni ejecuta código de ese ZIP.
- Terceros: identidad/versiones del registro de extensiones y ubicación habitual
  para agrupar archivos. La agrupación es una orientación; no es un manifiesto
  verificado de todos los archivos del proveedor.
- Sin referencia: archivos de terceros pendientes de revisión y archivos añadidos
  tienen estados propios. No se considera legítima una primera instalación por
  el mero hecho de existir cuando empieza el análisis.
- Referencia local: un administrador revisa un grupo, introduce motivo/procedencia
  y confirma. El CLI relee los archivos observados y solo guarda sus hashes si
  siguen coincidiendo, con revisión de permisos, versión y referencia concurrente.
  Se conserva auditoría privada. Una versión diferente requiere otra revisión.
  Esto acredita una decisión del operador, **no autenticidad del fabricante**.
- Grupos con señales de malware, lecturas inseguras o cobertura incompleta no se
  pueden reconocer. Reconocer no borra una alerta: hace falta una nueva observación.

El reconocimiento local está disponible para un superusuario del Conector. Desde
Central requiere permiso local `remote_review`, ACL `nwm.securityreview`, permiso
de administración del componente y confirmación de los bytes observados. No hay
editor, reparación, borrado ni cuarentena automática.

Los resultados tienen pantallas independientes, filtros y paginación de archivos.
Se pueden descargar como JSON normalizado sin contenido de archivos ni rutas
privadas. Central conserva hasta 100 resultados por sitio durante 90 días; los
intentos pendientes no se purgan. El Conector conserva los últimos 20 recibos,
la referencia local y hasta 200 reconocimientos en su auditoría privada.

## Malware y ClamAV

El análisis estático reconoce patrones limitados de ejecución/decodificación en
PHP, indicadores en JavaScript y código PHP en imágenes, sin ejecutar el archivo.
Solo examina el primer MiB; el resultado muestra cuántas lecturas fueron completas
o parciales. Puede producir falsos positivos y no sustituye un antivirus.

El alojamiento puede instalar **ClamAV** y facilitar la ruta absoluta de `clamscan`
y una carpeta privada de bases oficiales. Joomla no instala servicios ni modifica
el antivirus del sistema. Se necesitan `proc_open` en PHP CLI, permisos y memoria
suficiente. `freshclam` debe actualizar las bases mediante el cron del alojamiento.
La interfaz muestra motor, fecha de base y antigüedad; más de siete días se trata
como firmas antiguas. Un problema de lectura o motor nunca se muestra como limpio.

El ejecutor crea copias temporales privadas de archivos ya acotados, sin shell y
con argumentos fijos. Usa bases oficiales, sin bytecode, análisis de correo ni
descompresión de archivos. Ese alcance **no cubre amenazas dentro de archivos
comprimidos**, otras webs del hosting ni procesos/memoria/base de datos. Borra
solo sus temporales, nunca archivos del sitio. Documentación del proveedor:
[escaneo](https://docs.clamav.net/manual/Usage/Scanning.html) y
[firmas](https://docs.clamav.net/manual/Usage/SignatureManagement.html).

## Feed mantenido de vulnerabilidades

En Central → Seguridad → Feed, root habilita la fuente oficial
[Joomla Vulnerable Extensions List](https://extensions.joomla.org/vulnerable-extensions/json-feed/)
(GNU/GPL). Primero se consulta `/vel-verify`; si cambia el hash, se descarga
`/vel-feed`, se valida según su algoritmo publicado y se normaliza. HTTPS verificado,
destinos públicos fijados, sin URL de proveedor introducida por el usuario. El hash
procede del mismo proveedor: no se presenta como firma criptográfica independiente.
Se conserva el último catálogo ante errores, indicando que la consulta no está vigente.
Consulta automática como máximo horaria; el botón manual respeta cinco minutos.

No se envían dominios, versiones, inventarios ni credenciales al proveedor VEL.
La correlación ocurre en Central. El Conector debe permitir expresamente los
avisos de extensiones y compartir la categoría Extensiones; solo entonces añade
nombre de manifiesto, fabricante y dominio de fabricante, sin URL completa/email.
Una correlación renueva el inventario; no usa como autoridad un permiso de más
de 15 minutos. La retirada oculta el resultado almacenado al renovarse el inventario
o caducar esa confirmación. El consentimiento OSV del núcleo sigue separado.

Identidad exacta significa nombre de manifiesto, tipo, grupo de plugin cuando
procede, y fabricante/dominio coincidentes; duplicados ambiguos necesitan revisión.
Solo se ordenan rangos numéricos de versión compatibles. Nombres parecidos, rangos
incompletos, versiones no estándar o huecos producen candidatos, no afirmaciones de
riesgo ni de ausencia de riesgo. Un aviso «resuelto» no corrige una versión antigua
que siga instalada. No figurar en VEL **no significa estar libre de vulnerabilidades**.

La revisión manual necesita administración, ACL de revisión, motivo y confirmación;
se liga a la versión exacta y edición del aviso y caduca a los 30 días. Cambiar
versión/aviso invalida la decisión. Después se renueva la correlación.

La publicación del proveedor y la consulta son fechas diferentes. La respuesta
oficial contrastada en esta revisión contenía 463 avisos y declaraba publicación
31/07/2026; una consulta actual no convierte ese contenido en cobertura reciente.
El proveedor mantiene su feed, pero no se promete exhaustividad ni tiempo real.
[Condiciones de VEL](https://extensions.joomla.org/vulnerable-extensions/about/).

## Recurrencia, alertas y límites

Central → sitio → Seguridad → Comprobaciones recurrentes permite frecuencia diaria
o semanal, zona horaria, hora y día. Conserva el autor y el alcance revisado. La
tarea nativa «Operaciones» de Central solicita y consulta; el cron del Conector
realiza las lecturas. Una ocurrencia se reserva antes de solicitarla y solo una
vez por periodo, incluso durante la hora repetida de invierno. Cambiar alcance
o perder autoridad pausa la política. Un trabajo pendiente no se sustituye.
Los avisos VEL usan un turno separado y también una reserva por periodo.

Cuatro tipos de incidente distinguen cambios de archivos, indicadores estáticos,
firmas de antivirus y vulnerabilidades de terceros. Usan los canales SMTP TLS o
webhook HMAC ya configurados en Incidencias del sitio, con reserva de entrega y
sin reenvío automático de resultados inciertos. No se envían archivos ni sus bytes.
Una lectura parcial, permiso reducido, categoría desactivada, firmas antiguas o
feed desconocido no resuelve una incidencia previa. Los avisos de vulnerabilidad
solo se recuperan con evidencia de corrección, revisión válida o retirada confirmada.

Límites: 30.000 archivos; 16 MiB por archivo; hasta 150 por turno; recorrido de
2 segundos entre lecturas; ClamAV hasta 120 segundos por lote y 32 MiB de staging;
300 hallazgos con prioridad para detecciones/cambios importantes; 200 grupos;
10.000 entradas por carpeta, profundidad 32 y 20.000 carpetas. Los contadores
incluyen los archivos cuyo detalle no cabe. Superar límites impide acreditar
cobertura completa y reconocer referencias. Se excluyen secretos/configuraciones,
copias, dumps, cachés, temporales, logs, dependencias de desarrollo y enlaces.

El ejecutor coopera con el bloqueo de mantenimiento Nicode sin apropiarse del
instalador. No detiene editores, despliegues ni otros escritores ajenos a Nicode:
programa los análisis fuera de ellos. El recorrido no es una instantánea atómica
del sistema de archivos ni acredita que no se haya comprometido el servidor.

[Verificación vigente](verification.txt), [modelo de confianza](security.md) y
[criterios de cierre](product-roadmap.md).
