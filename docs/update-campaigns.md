# Actualizaciones por selección

**1.2.0-dev.13 · desarrollo previo a beta.** Las ofertas se obtienen del inventario
compartido; cada paquete se comprueba después con el proveedor registrado del sitio.

## Recorrido

Toolbar Joomla → Actualizaciones → Seleccionar ofertas → lote → oferta/plan →
aprobar piloto → comprobar funcionamiento → continuar con el resto.

La búsqueda filtra por sitio o extensión antes de crear el lote. Puedes marcar
ofertas concretas o crear el lote con todas las coincidencias, hasta cien, también
sin JavaScript. El servidor reconstruye la selección actual autorizada.

La selección puede reunir varias extensiones del mismo Joomla y ofertas de distintos
sitios, incluido el Joomla que aloja Central. Admite entre una y cien ofertas por
lote, hasta mil candidatas recientes y diez lotes activos por autor. La lista muestra
los últimos cien lotes visibles, paginados. Joomla core conserva su herramienta.

Crear el lote fija sitios, identidad de vinculación, extensiones y versiones exactas;
no descarga ni instala. El inventario recibido debe tener menos de veinticuatro horas. Las ofertas
en caché pueden ser anteriores: la preparación comprueba el proveedor vigente. Una clave de formulario solo identifica esa selección actual: no permite
introducir versiones, URL, credenciales o destinos arbitrarios.

## Preparación y aprobación

«Preparar ofertas seleccionadas» autoriza a la tarea de trabajos/informes a consultar
los proveedores y preparar un paquete por turno. No autoriza instalación. También
se puede entrar en una oferta y prepararla/revisarla individualmente. Un resultado
incierto de preparación detiene el paso automático; la recuperación consulta las
preparaciones existentes y solo adopta una coincidencia inequívoca. No repite el POST
para averiguar qué ocurrió. Una lista truncada o ambigua exige revisión.

Desde una oferta aún no enviada se puede consultar la versión vigente compatible
del proveedor. Reemplazarla exige consentimiento y otra preparación/aprobación; una
respuesta ambigua o sin integridad no cambia la selección.

Cada plan tiene su hash de proveedor y su snapshot de protección de copia/páginas.
Completa esas condiciones desde el enlace del plan. La aprobación global vuelve a
comprobar todos los planes y rechaza paquetes cuyos hijos se solapen con otra oferta.
Cambiar selección, revisión, permiso, política o criterios invalida el formulario.
Un plan caducado requiere una preparación nueva y otra aprobación; sus diarios se
conservan. Las copias ya iniciadas conservan su operación y se completan desde Copias.

La tarea encola una oferta cada vez mediante Jobs. El piloto necesita instalación
verificada y páginas posteriores exigidas; después queda esperando confirmación
funcional del operador. Continuar autoriza el resto de los planes ya revisados.
El lote no autoriza versiones futuras. Las políticas recurrentes tienen su
consentimiento y recorrido propios en automatic-updates.md.

## Pausa, cancelación e incertidumbre

Pausar también pausa el trabajo que todavía no se ha enviado. Reanudar conserva el
mismo trabajo y exige que sus condiciones sigan vigentes. Volver a revisión retira
la programación no enviada; no transforma una operación incierta en preparada.

Cancelar retira siguientes envíos. No deshace efectos ni interrumpe instaladores o
copias. Una cola local de extensión todavía no reservada puede cancelarse de forma
duradera; una instalación ya reservada solo admite consulta. Un resultado incierto,
una cola enviada o páginas pendientes conservan la exclusión del sitio aunque se
cancele el resto del lote. No se puede crear otro lote para esquivar ese estado.

La reconciliación explícita consulta la misma operación; nunca reenvía instalación.
Al verificar el resultado, el lote pausado sigue pausado y el cancelado sigue
cancelado. Los autores y ACL por sitio se vuelven a comprobar al preparar y ejecutar.
Eliminar un sitio o cambiar su identidad impide nuevas escrituras del lote.

## Mismo Joomla que Central

Proveedor y revisión se consultan en proceso, con permiso/credencial local comprobados.
Confirmar crea una cola privada. El cron del Conector ejecuta el instalador en otro
proceso; la petición administrator nunca sustituye su propio código. La consulta de
resultado tampoco usa HTTP a sí mismo. Una cola local activa tampoco se puede
ejecutar por el endpoint HTTP: exige CLI independiente. No permite elegir modo local desde un payload.

Conector → Ventana → Extensiones en cola local permite al superusuario cancelar
antes de efectos aunque se haya revocado el acceso del Central. El superusuario
local de Central puede consultar y reconciliar ese resultado conservando el lote
pausado/cancelado, sin restaurar la credencial. No habilita preparar ni ejecutar.
La cancelación duradera se comprueba también en los endpoints directos de
extensiones simples y paquetes compuestos; sus diarios de ejecución prevalecen.

La cola fija la revisión y el permiso exactos. El ejecutor vuelve a exigir autoridad
local, ZIP/baseline, entorno Joomla/PHP/DB, offline y caducidad; una rotación de permiso
bloquea el trabajo anterior. Reserva y cancelación comparten bloqueo para evitar
instalar después de una cancelación confirmada. Una reserva incierta no se repite.

## Ventanas y límites

En Conector → Avanzado → Ventana de mantenimiento, el superusuario puede elegir
quince minutos, una hora o cuatro horas para extensiones y distribución. Joomla core
conserva quince minutos. Central no amplía esos plazos. Mantén otros escritores
parados y recuperación disponible durante la ventana autorizada. El número de ofertas
no garantiza que quepan en cualquier frecuencia de cron: revisa duración y progreso.

Los paquetes quedan ligados al contexto Joomla/PHP/DB observado al prepararlos. Una
variación bloquea antes del instalador y requiere nueva preparación compatible. Se
mantienen proveedores registrados, HTTPS/pinning, integridad y límites de archivo;
licencias inaccesibles, dependencias desconocidas o ausencia de checksum bloquean.

La tarea reparte turnos entre lotes, distribución, trabajos e informes. La preparación
usa presupuesto de red acotado y no inicia una segunda preparación en el mismo turno.
No se garantiza compatibilidad funcional de código de terceros, ni rollback automático.
Los ensayos ejecutados y límites comerciales/de hosting están en verification.txt.
