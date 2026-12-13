# Copias previas y páginas clave

**Nicode Web Monitor 1.2.0-dev.3 · desarrollo previo a beta.** Las protecciones de esta guía se aplican al flujo **Central → Paquetes**. Los flujos independientes de ofertas de extensiones y Joomla core conservan sus propios controles; no se les atribuye esta nueva política de copias automáticas.

## Preparar páginas clave

1. En Conector → Monitorización pública, permite expresamente las **lecturas de páginas públicas**. Es una decisión distinta de la sonda de portada y de OSV, denegada de entrada. Actualiza el inventario en Central para comunicarla.
2. En Central → sitio → Más herramientas → Páginas clave, añade un nombre y una ruta dentro de ese Joomla, por ejemplo `/` o `/contacto`.
3. Opcionalmente indica texto público estable y el tiempo máximo. No introduzcas credenciales ni datos personales. Guarda y entra en esa comprobación para ejecutarla o editarla; el listado mantiene una fila por criterio.
4. Comprueba el resultado, fecha y motivo. HTTP 200 y tiempo son los criterios básicos; con texto configurado se exige HTML UTF-8 y coincidencia estática, respetando mayúsculas y normalizando espacios.

No se admiten dominios, parámetros, fragmentos, rutas de administración/API, recorridos `..`, doble codificación ni scripts PHP ajenos a la ruta `index.php` de Joomla. Se permite `index.php/contacto`; no se envían formularios. HTTPS verifica certificado y destino público fijado; no hay redirecciones, cookies, Authorization ni referrer. Se leen como máximo 512 KiB y diez segundos. Solo se guardan estado, código HTTP, duración, fecha e identidad de los criterios, nunca el cuerpo.

Las peticiones solicitan revalidar caché, aunque no pueden obligar al servidor a hacerlo.

Se excluyen scripts, estilos, cabecera, plantillas y contenido explícitamente oculto al buscar texto. Esto no renderiza CSS/JavaScript ni prueba formularios, pagos, sesiones o procesos de negocio. La comprobación funcional del piloto sigue siendo necesaria.

Estas lecturas comprueban el frontend público incluso cuando Central se supervisa a sí mismo: SafeHttp resuelve y fija DNS público por petición. No utilizan el indicador de loopback de la conexión local de inventario.

Hay hasta diez criterios por sitio. La tarea de monitorización procesa una página por turno del sitio, dentro de su presupuesto. La frecuencia elegida no constituye una garantía de cobertura: depende del cron, cartera y presupuesto disponibles. Los despliegues con páginas obligatorias también avanzan sus comprobaciones posteriores de una en una. Sin consentimiento recibido en los últimos quince minutos, con reloj tolerado un minuto, no hay nuevas lecturas ni condición verde. Renueva inventario cuando corresponda.

Un criterio cambiado, una observación caducada o falta de permisos no reutilizan un éxito anterior. Una página correcta no tapa otra fallida. Las incidencias se recuperan solo cuando todas las páginas activas cuentan con resultados actuales satisfactorios.

## Preparar la protección de un sitio

Central → sitio → Más herramientas → **Protecciones de distribución**. Un administrador configura y confirma:

| Modo | Condición antes de encolar |
| --- | --- |
| Recuperación manual | El operador declara copia recuperable y procedimiento comprobado al aprobar. Central no inventa evidencia automática. |
| Copia reciente | Existe una finalización conocida del perfil elegido, dentro de la antigüedad máxima. Otro perfil, una fecha futura o consultar hoy una copia antigua no sirven. |
| Copia específica | Se reserva una operación nueva para ese destino y se completa antes de instalar. Su identidad se vincula duraderamente al lote antes de contactar con el proveedor. |

Consulta los perfiles permitidos mediante el botón y selecciónalos por su nombre. Las opciones de copia requieren permiso de copias en Central, autorización aceptada, Akeeba Backup Professional preparado y perfil aprobado localmente en Conector. La cuenta y el token del proveedor permanecen allí. El perfil administra destino, cifrado y conservación. El protocolo está probado con proveedor simulado; **falta validación con Akeeba Pro real, copia externa y restauración funcional completa**.

La antigüedad máxima puede ser quince minutos, una hora, seis horas o un día. En copia específica se exige además que la finalización corresponda a esa reserva. No se inicia otra copia si hay una reservada, en curso o sin confirmar del mismo sitio. Una respuesta perdida se consulta con la misma identidad, sin repetir inicio ni un paso incierto.

Puedes exigir también **páginas posteriores**. Primero debe existir al menos un criterio activo. El lote conserva la política y la huella de esos criterios; cambiar perfil, modo, antigüedad o páginas invalida el plan anterior. También se revalidan los permisos actuales del autor y el consentimiento del sitio.

## Ejecutar y resolver resultados

Selecciona destinos y piloto en Paquetes, revisa y confirma. Antes de encolar cada destino se cumple su condición de copia. El CLI instala y otro proceso verifica versiones, propietarios y esquema. Después se exigen las páginas configuradas con observaciones posteriores a esa verificación; las anteriores a instalar no sirven.

Si la web continúa offline, puede responder 503. Revisa y vuelve a publicarla explícitamente cuando proceda, desde el propio Joomla o mediante la acción permitida y confirmada de Central. La política no vuelve a publicarla automáticamente. Sin páginas conformes no se avanza a otro destino. El piloto aún requiere confirmación funcional; al continuar se comprueba de nuevo que sus resultados estén vigentes.

El resultado posterior satisfactorio es evidencia de ese momento, no vigilancia continua garantizada. Las sondas y alertas posteriores conservan su propio estado. Un lote grande puede superar ventanas de mantenimiento o antigüedad de las copias: se detiene, nunca amplía permisos ni renueva un plan caducado por sí solo.

Cancelar retira reservas de copia que todavía no hicieron una petición remota. Una copia iniciada no se interrumpe ni se borra: entra en Copias, consulta la misma operación y completa sus pasos cuando estén confirmados. La cancelación no es rollback. Si el resultado sigue incierto, conserva diarios y exclusiones; no fuerces otra instalación.

## Desarrollo y actualización

Antes de cambiar entre prereleases, finaliza o cancela operaciones pendientes y revisa las inciertas con la versión que las creó. No se promete reanudar planes de anteriores versiones de desarrollo. Después configura los nuevos consentimientos y crea lotes nuevos. No borrar tablas o diarios para saltarse un bloqueo.

La reserva de copias de trabajos programados también se enlaza al trabajo antes de cualquier petición. Los identificadores se devuelven explícitamente al crear trabajos; no dependen de que el controlador SQL conserve su último ID después de confirmar. Las colas rotan por turno para que un sitio inaccesible o una tarea incierta no acaparen todas las pasadas.

[Distribución](package-distribution.md), [seguridad](security.md), [verificación vigente](verification.txt) y [pendientes de producto](product-roadmap.md).
