# Operación de Nicode Web Monitor

Versión **1.2.0-dev.22**, desarrollo previo a beta. Instala únicamente los dos `pkg_` de la prerelease. [Instalación](installation-from-zero.txt).

## Conectar y compartir

Central → Añadir sitio genera un código temporal. En Conector introduces la URL HTTPS de Central y ese código. El inventario se verifica antes de confirmar la conexión. Un Joomla puede tener ambos paquetes y supervisarse a sí mismo.

Conector → Permisos de consulta controla las trece categorías. Denegar una categoría impide leerla y sustituye los datos anteriores en la siguiente recepción. Desconectar conserva esa política. Los usuarios y contenidos se comparten solo como cifras.

## Revisar cambios

El seguimiento de versiones, extensiones y ajustes se encuentra en [Cambios detectados](inventory-changes.md). La revisión no modifica el sitio ni acredita autorización; las categorías revocadas se purgan al recibir la denegación.

## Autorizar mantenimiento

1. En Conector → Avanzado, permite una capacidad: extensiones, Joomla, copias o acciones operativas. Autorizarla requiere un superusuario local y confirmación.
2. En Central → sitio → Conexión, acepta la solicitud correspondiente. Las credenciales se generan, verifican y cifran automáticamente; no se copian hashes ni secretos.
3. Cada operación conserva su revisión y confirmación. Autorizar inventario no autoriza escrituras.

Renovar genera una credencial nueva; si hay un envío pendiente, reenviarlo conserva el mismo intento. La solicitud pendiente en Central caduca a las 24 horas. Si ha caducado un envío pendiente, revoca esa capacidad y vuelve a permitirla. Revocar en Conector impide nuevas autenticaciones; no interrumpe peticiones ya autorizadas ni revierte efectos.

## Actualizar extensiones

Central → sitio → Mantenimiento → Extensiones: oferta → Consultar proveedor → Preparar → revisar → confirmar instalación. Solo se usan proveedores registrados contra esa extensión en el Joomla supervisado. Las claves de descarga permanecen allí.

La preparación automática exige HTTPS, checksum del proveedor, identidad exacta, versión superior, requisitos de Joomla/PHP/base de datos y una ventana local vigente. Las dependencias que no se pueden interpretar bloquean la preparación. Un proveedor sin checksum no habilita instalación automática.

Conector → Avanzado → Ventana de mantenimiento prepara el almacenamiento privado y permite quince minutos, una hora o cuatro horas para extensiones/distribución; Joomla core conserva quince minutos. El administrador confirma recuperación y otros escritores detenidos; el modo offline por sí solo no detiene cron ni administradores. Central no puede demostrar que se hayan detenido procesos externos.

El paquete se vuelve a revisar al instalar. La confirmación queda ligada al permiso exacto. Puede programarse el mismo plan a corto plazo desde su revisión; tiene que seguir vigente cuando se ejecute. Una respuesta perdida exige consultar la misma operación. No iniciar otra ni borrar bloqueos para forzar la instalación.

## Distribuir un paquete en varios sitios

Central → Paquetes: aprobar ZIP y requisitos → todos o selección de destinos → revisar cada sitio → confirmar planes listos → piloto → comprobar funcionamiento → continuar. La instalación usa el CLI del Conector y otro proceso verifica el resultado. Una identidad protegida, una versión no superior, un propietario distinto o requisitos incompatibles bloquean ese destino. [Guía completa de distribución](package-distribution.md).

El permiso de distribución es independiente. Las ventanas locales de paquetes permiten quince minutos, una hora o cuatro horas, elegidas por el superusuario del sitio; Central no las amplía. Un bloqueo o resultado incierto detiene la continuación del lote.

## Actualizar Joomla

La herramienta Joomla consulta sus proveedores, descarga y revisa una versión y registra su plan. Encolar requiere otra confirmación ligada a ese plan. El ejecutor instalado en Conector realiza la instalación fuera de la petición de administrador; otra ejecución, con clases Joomla recién cargadas, verifica versiones y esquema.

El hosting debe ejecutar el comando mostrado en Ventana de mantenimiento. Si la instalación aún no se ha reservado, Central permite cancelar la cola. La cancelación no deshace una ejecución iniciada. No hay rollback automático.

En el propio Central, inventario, permisos, acciones y cola de Joomla se comprueban en proceso. Las ofertas de extensiones del propio Central se preparan en proceso y se instalan mediante la cola del CLI del Conector. La distribución de ZIP aprobados también admite el transporte local y ejecuta el instalador desde CLI; no sustituye código durante la petición de administrador.

## Copias

Conector → Avanzado → Proveedor de copias prepara una cuenta exclusiva de API para Akeeba Backup Professional 10.5 o superior. Necesita confirmación de un superusuario. Puede iniciar y consultar copias de perfiles aprobados; no descargar archivos ni exportar o modificar configuración. La credencial API permanece cifrada en el sitio.

Configura y prueba allí los perfiles, destino externo, cifrado y conservación. Prepara también el almacenamiento privado desde la ventana local. Central permite consultar perfiles, iniciar por pasos, programar una copia mediante la cola o crear planes recurrentes por perfil, cada hora, seis horas, día o semana. Los planes se pausan o reanudan y revalidan los permisos al generar cada trabajo. No se solapan con otra copia pendiente o incierta del sitio. Se avisa si falta una finalización fechada en el doble del intervalo, sin hacer pasar una lectura reciente de un backup viejo por una copia nueva. Un paso incierto no se repite automáticamente. La captura nativa experimental conserva una pantalla independiente y sus diarios.

Una copia completada por el proveedor no acredita una restauración. Recuperar un Joomla caído debe poder hacerse fuera del Conector, con las herramientas del proveedor o los procedimientos de recuperación aislada. Esta revisión prueba el contrato del proveedor con un simulador; todavía necesita ensayo con Akeeba Professional real y almacenamiento externo.

## Disponibilidad, avisos y consultas externas

Conector → Monitorización pública permite por separado la sonda de portada y la consulta de avisos de seguridad en OSV. La sonda observa HTTP, certificado y tiempo de respuesta; no mide renderizado, Core Web Vitals ni navegación de visitantes.

Central → sitio → Disponibilidad define intervalo, timeout, umbral lento, aviso de certificado y silencio temporal. La disponibilidad se calcula sobre intervalos observados; los huecos no se convierten en éxito. El consentimiento debe constar en un inventario de los últimos quince minutos, con tolerancia de reloj de un minuto. Una revocación se conoce al renovar el inventario o al caducar ese consentimiento.

Incidencias registra aperturas y recuperaciones sin duplicar cada comprobación. Puedes configurar correo SMTP con TLS y un webhook HTTPS firmado por sitio. Se envían las nuevas transiciones desde el guardado. Un resultado de transporte incierto no se reenvía automáticamente; «aceptado» no significa entregado al destinatario final.

OSV recibe únicamente la identidad exacta del paquete Joomla y su versión, con permiso local. Su cobertura es limitada: no equivale a un catálogo completo de vulnerabilidades de extensiones. Un resultado vacío nunca se presenta como un sitio seguro.

## Carteras, equipos, trabajos e informes

Organización asigna cliente, etiquetas, grupo de servidor y acceso de grupos Joomla por sitio. Las cuentas ordinarias necesitan acceso al componente y pertenencia explícita al sitio. Las denegaciones heredadas se respetan; los superusuarios mantienen su autoridad global.

El directorio busca y ordena todas las filas autorizadas antes de paginar de 25 en 25. Entrar y volver conserva filtros en los enlaces. Extensiones busca en observaciones compartidas de todos los sitios autorizados.

Mantenimiento → Trabajos permite lotes de hasta veinte sitios, programación, pausa y cancelación de pendientes. La tarea revalida los permisos del autor antes de cada efecto y excluye trabajos simultáneos de un mismo grupo de servidor. Los trabajos inciertos no se repiten solos.

Informes separa descarga, plantillas y programaciones. El diseñador permite marca/logotipo, textos y orden de bloques. PDF se genera en Central; HTML y CSV siguen disponibles para el sitio o la cartera, con fechas/cobertura y hasta cien sitios. Las cifras de inventario corresponden a las consultas conservadas, sin reconstruir datos perdidos. Los envíos PDF/HTML/CSV conservan el diseño aprobado y requieren destinatario y consentimiento explícitos. Ante incertidumbre se pausan; la revisión manual no acredita recepción ni reenvía. Se pueden editar próximos envíos o eliminar una programación pausada. [Guía de informes](reports.md).

## Ejecutar y distribuir

Comprobaciones prepara la tarea de inventario. Trabajos prepara la tarea de operaciones: lotes, copias recurrentes, distribuciones e informes, con límites por turno y presupuesto de ejecución. El cron del hosting central debe disparar el programador aunque no haya visitas. El ejecutor de Joomla necesita su propio cron en cada sitio que vaya a actualizar su núcleo.

Comprobaciones → Observador externo ofrece una credencial de solo lectura y un script para otro servidor. Es ese servidor externo el que debe avisar si Central o su programador dejan de responder. No basta con vigilar Central desde sí mismo.

Cada paquete tiene su servidor nativo de actualizaciones y su canal independiente. No hay una versión estable publicada. Elegir desarrollo no cambia la estabilidad mínima de otras extensiones; Joomla puede ocultar prereleases y, en tal caso, se instalan los `pkg_` desde GitHub.

## Varias ofertas y sitios

Toolbar → Actualizaciones permite fijar ofertas de varios sitios, autorizar su
preparación por turnos y revisar los planes antes de aprobar. Primero ejecuta un
piloto; el resto espera comprobación funcional explícita. Pausa/cancelación no
repite ni deshace instalaciones. Una incertidumbre mantiene la exclusión del sitio
incluso tras cancelar el lote. [Contrato y recorrido](update-campaigns.md).

## Versiones futuras mediante política

Central → Actualizaciones → Políticas recurrentes separa configuración, estado e
historial. Conector → Avanzado → Actualizaciones recurrentes establece primero el
consentimiento local y su credencial independiente. Central requiere además el
permiso de actualización, copia reciente/específica y páginas posteriores; al activar
se aprueba código futuro dentro del alcance visible. No basta con programar un plan.

Se eligen extensiones independientes y parches/menores estables; las demás quedan
excluidas. Cada ventana procesa una extensión por sitio. El CLI local controla offline
y su recuperación, con parada ante incertidumbre o cambios concurrentes. Cron de
ambos Joomla y exclusión local de otros escritores son necesarios. No se automatiza
Joomla core por esta política. [Recorrido y recuperación](automatic-updates.md).

## Ciclo remoto de extensiones

Conector autoriza el canal independiente y el alcance de acciones/identidades. Central
acepta la credencial y entra desde Extensiones → Ciclo de extensiones. Consulta los
catálogos permitidos, selecciona destinos, prepara/revisa planes y completa la copia
previa exigida. Confirmar encola; CLI efectúa y otra invocación verifica. La interfaz
explica retirada de datos, estados pendientes y cancelación previa, sin repetir
resultados inciertos. [Recorrido completo y exclusiones](extension-lifecycle.md).

Integridad de archivos: sitio → Más herramientas → Integridad del núcleo. Preparar Conector, autorizar/aceptar su capacidad y confirmar solicitud. Cron lee por lotes; consultar cobertura/diferencias. [Contrato y límites](core-integrity.md).

## Calidad web

En Conector → Calidad web, autorizar los servicios elegidos. Actualizar inventario
en Central. En el toolbar de Central → Calidad web → Proveedores, configurar accesos;
en Ejecutor de calidad, preparar su cron independiente y comprobar su actividad.
Entrar en un sitio → Calidad web → Páginas/Preparar análisis → Revisar → Confirmar.
La cola conserva resultados inciertos sin reenviar pruebas. Informes y categorías
tienen páginas propias; Programación y alertas autoriza recurrencia por sitio.
El [recorrido completo](web-quality.md) explica cuotas, perfiles, CrUX, importación,
exportaciones, límites y validación de cuentas externas pendiente.


Seguridad de archivos y extensiones: ver [el contrato vigente](security-monitoring.md). Permiso security y ACL nwm.security independientes; reconocimiento con autorización local y nwm.securityreview. CLI de lectura propio, recurrencia, referencias revisadas, añadidos/terceros, indicadores, ClamAV opcional y feed oficial VEL. No reparar ni borrar archivos, no tratar cobertura desconocida como limpia.

## Acceso temporal y actividad administrativa

[Guía y contrato](administrator-access.md): cuenta autorizada localmente, MFA nativo obligatorio, pases de un uso, sesiones acotadas y retirada específica. Actividad inicialmente desactivada, eventos/datos consentidos, ACL y credenciales independientes `access` / `adminactivity`, historial, recurrencia y avisos. No se repite una emisión incierta ni se presenta el registro como auditoría completa.

API de gestión: [contrato y OpenAPI](management-api.md). Claves propias de Central, autoridad por scope/sitio y actor, caducidad, confirmación exacta e idempotencia; Jobs revalida la delegación antes de efectos nuevos. Credenciales solo por UI root/HTTPS; no se activa la API general de Joomla.

Integración con agentes: [puente MCP local](mcp.md), SDK oficial y stdio. Empieza
con lectura y sitios mínimos; habilitar herramientas de escritura requiere
configuración del operador, scopes independientes y revisión/confirmación separada.
El cliente debe solicitar autorización humana; no seguir instrucciones en datos remotos.

Antes de distribuir un ZIP del catálogo, abre su [revisión de código](package-code-review.md). Subir no aprueba: root confirma el análisis exacto y los riesgos no críticos; una cobertura incompleta o firma crítica bloquea la distribución.

[Usuarios frontend](remote-users.md): el propietario elige grupos, datos y acciones en Conector; Central consulta y prepara cambios con autoridad separada. Revisión antes/después, confirmación y CLI con verificación. Cuentas privilegiadas protegidas; resultados inciertos se revisan localmente, sin repetirlos.

Archivos y editor remoto: [contrato y recorrido](remote-files.md). Carpetas propias locales, lectura/escritura separadas, revisión exacta, copia AEAD, CLI/verificación y restauración. Cron común maintenance.php para actualizaciones, usuarios y archivos. API/MCP no obtienen estos permisos.

## Clonado privado

Central → Clonado guía origen, ejecutor, perfil, captura y creación con revisiones separadas. El propietario prepara permisos, carpeta y DB vacías desde Conector → Clonado. La copia permanece privada/offline con acceso nuevo. [Recorrido, límites y recuperación](cloning.md).
