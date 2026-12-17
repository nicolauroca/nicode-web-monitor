# Informes de Nicode Web Monitor

**1.2.0-dev.13 · desarrollo previo a beta.** El generador PDF va incluido en Central;
el alojamiento no necesita Chrome, Python, Composer ni un servicio externo.

## Recorridos

Informes ofrece páginas separadas para descargar, diseñar plantillas, crear envíos
y revisar programaciones. La ficha de un sitio también permite descargar su
informe. Elige periodo, formato y una plantilla propia o la predeterminada.

Los formatos son PDF A4 generado en servidor, HTML autónomo y CSV UTF-8. El informe
de cartera utiliza los sitios autorizados del cliente seleccionado, hasta cien;
cada lectura aplica otra vez la ACL de Joomla. Las plantillas no conceden acceso
a datos. El CSV protege frente a fórmulas de hoja de cálculo.

## Diseño

Cada cuenta puede guardar hasta veinticinco plantillas privadas. Se configuran
título, organización, cliente, introducción, nota final, presentación amplia o
compacta, acento de la paleta y orden de hasta cinco bloques sin repetir:
versiones, disponibilidad, actividad/incidencias, actualizaciones pendientes y
última observación de calidad web. Los cuatro habituales son el diseño inicial.

El logotipo se incluye en el documento: PNG/JPEG, máximo 256 KiB, 2048 × 1024 px
y 1.048.576 píxeles. El logotipo necesita GD y se decodifica y vuelve a codificar, sin metadatos de la
imagen original. No se admiten URL de imágenes, SVG del usuario, HTML, CSS ni
opciones del motor. El texto se escapa. La vista previa usa datos de muestra, no
guarda la plantilla y no envía correo. Las revisiones impiden sobrescribir desde
una pestaña antigua. Eliminar exige confirmación y la revisión vigente.

Los textos de cobertura y fechas permanecen visibles en cualquier diseño. La
marca del cliente complementa la firma discreta del producto y Nicode Studio;
la interfaz administrator conserva su identidad corporativa habitual.

## Programación

Crear un envío requiere administración de Central, destinatario y autorización
explícita. Admite PDF, HTML y CSV con frecuencia diaria, semanal o cada treinta
días. Se guarda el diseño completo aprobado: editar/eliminar la plantilla no
modifica una programación existente. Los sitios y permisos del autor se vuelven
a comprobar al generar cada informe. Preparar una plantilla no envía nada.

El primer envío queda al final del intervalo. La tarea de trabajos/informes y
el cron del hosting deben estar activos. Se exige SMTP con TLS. Se reserva cada
periodo antes de efectos y no se repite una entrega incierta. La programación queda pausada ante
incertidumbre y se pueden revisar manualmente el intento exacto y los registros
SMTP, sin acreditar recepción ni reenviar ese periodo. Tras la revisión se puede
reanudar, editar con nueva autorización o eliminar una programación pausada. Los
cambios concurrentes bloquean la edición antigua. «Aceptado por SMTP»
describe el transporte, no acredita llegada al buzón. Un fallo de generación
anterior a SMTP se identifica aparte como «No se pudo generar».

## Seguridad y dependencia

Dompdf 3.1.6 y sus dependencias están fijados en
`tools/report-pdf/composer.lock`, con licencias en el runtime. PHP-Scoper 0.19.0
los aísla en `Nicode\WebMonitor\PdfVendor`; los parches de nombres dinámicos y
fuentes están en la configuración de compilación. Composer no se carga en Joomla.
`administrator/pdf/provenance.json` identifica versiones, revisiones y archivos.

El motor tiene desactivados acceso remoto, PHP embebido y JavaScript. Solo se
leen fuentes empaquetadas y recursos de datos validados; los temporales se crean
en una carpeta aleatoria privada de PHP, fuera del webroot, y se retiran al acabar.
Nunca colocar la caché de fuentes dentro del componente o del directorio público.
DOM/mbstring y un temporal privado escribible son necesarios; GD permite tratar
las imágenes que lo requieren. Los ejemplos de reconstrucción son herramientas
para desarrolladores y no pasos de instalación del usuario.

## Alcance de los datos

Las versiones y pendientes son la última observación, no un historial completo.
La disponibilidad se calcula durante cobertura observada; los intervalos sin
datos se muestran separados. El periodo puede superar la retención de cien
consultas. Ninguna ausencia o dato desconocido se convierte en éxito. No es una
auditoría de seguridad ni una prueba de restauración o funcionamiento de negocio.

Los diseños y programaciones usan el contrato vigente de esta línea de desarrollo. No se promete
reanudar programaciones de versiones de desarrollo anteriores ni se introduce
una capa de migración. Los resultados ejecutados y límites de validación se
mantienen en [verificación](verification.txt).

## Calidad web

El diseñador admite un quinto bloque optativo «Última observación de calidad web»;
los cuatro bloques habituales siguen seleccionados por defecto. Identifica página,
ámbito, fuente/dispositivo, fecha y estado, rendimiento de laboratorio y evaluación
CrUX cuando corresponda. Sin nwm.quality en ese sitio, los campos quedan desconocidos.
Es una última observación fechada, no un promedio del periodo ni de todo el sitio.

Los informes detallados de Calidad web tienen exportaciones JSON normalizado, CSV,
HTML y PDF propios. Elegir hasta veinte informes; PDF hasta cinco. Se pueden usar
plantillas privadas del mismo autor para título, cliente, logotipo y colores.
Máximo cien recomendaciones por informe en HTML/PDF; JSON conserva todas las
normalizadas. Nunca se descarga HTML/PDF ejecutable del proveedor ni su PDF de pago.
