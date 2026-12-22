# Actualizaciones recurrentes de extensiones

**1.2.0-dev.22 · desarrollo previo a beta.** Los ensayos ejecutados y sus límites
están en [verificación vigente](verification.txt); no equivalen a validación comercial
ni a una auditoría independiente.

## Dos autorizaciones

Conector → Avanzado → Actualizaciones recurrentes. El superusuario concede primero
las capacidades independientes de actualización manual y recurrente; Central debe
aceptar ambas desde la conexión. La automatización tiene credencial y ACL propias
(`nwm.autoupdate`), además de exigir acceso a actualizaciones, copias y monitorización.
Un token de inventario o de actualización manual no habilita los endpoints automáticos.

El propietario local configura extensiones concretas, regla de versiones, días,
hora, zona horaria, duración de una o cuatro horas y caducidad de 7/30/90 días.
Confirma que ha configurado la exclusión de cron/administradores/otros escritores
durante esas ventanas y que mantiene recuperación comprobada. Offline no los detiene.
Esta declaración se hace localmente, nunca desde un parámetro de Central.

Central → Actualizaciones → Políticas recurrentes → sitio. Consultar autorización
local guarda su revisión sin activar instalaciones. El operador selecciona un
subconjunto de hasta 25 extensiones y una regla igual o más restrictiva. Las no
seleccionadas quedan excluidas. Activar exige confirmación específica sobre código
futuro y protege las condiciones actuales de copia y páginas. Editar alcance exige
otra aprobación; cambiar el permiso local exige consultarlo y aprobarlo de nuevo.

## Alcance de versiones y ventanas

Solo versiones estables numéricas de tres partes. Parches conserva mayor y menor;
menores conserva la mayor. Versiones mayores, desarrollo y formatos desconocidos
necesitan revisión manual. Para hijos de un paquete se autoriza el paquete propietario.
Identidad, cliente y propiedad de la extensión deben seguir coincidiendo.

Cada ventana autoriza como máximo una extensión de la selección, en orden por su
identidad instalada. Los restantes destinos se valoran en ventanas futuras. Esto es
un modo conservador por sitio, distinto de ejecutar un lote de cien planes ya revisados.
Joomla core conserva el recorrido de preparación/aprobación/CLI y no se automatiza
por esta política. Los cambios de horario por DST no duplican periodos; una hora de
inicio inexistente se omite. Una ventana que cruza medianoche pertenece al día de inicio.

El cron del Conector declara disponible el periodo sin poner la web offline.
Central consulta proveedores registrados e integridad y reserva una oferta exacta.
Solo entonces el CLI local activa offline. Preparar descarga/comprueba, no instala.
No se ejecuta una preparación ni una instalación otra vez para recuperar su respuesta.

## Copia, instalación y resultado

La política de protección de Central debe exigir copia reciente o específica y
páginas posteriores; una declaración manual de copia no autoriza automatización.
El permiso de páginas debe estar confirmado por inventario reciente. Plan, revisión,
entorno Joomla/PHP/DB, permiso local y protección se comprueban antes de instalar.
Cambiar condiciones pausa la política. Se usan proveedores registrados, HTTPS,
pinning, límites, requisitos e integridad del recorrido habitual.

Jobs conserva exclusión por servidor, autor y estado incierto antes del envío.
El Conector solo encola; instala su ejecutor CLI independiente, también en el propio
Joomla de Central. El endpoint manual no ejecuta un permiso automático, ni siquiera
antes de encolarlo. Una credencial revocada bloquea antes del instalador.

Tras éxito técnico, el CLI recupera únicamente el estado online que cambió él mismo,
si la configuración sigue exactamente intacta. Si ya estaba offline, permanece así.
Un cambio de configuración antes de los efectos bloquea el instalador. Otro cambio
durante la instalación impide sobrescribirla y exige revisión local. Un
instalador incierto conserva gate/diario y no vuelve a publicarse automáticamente.
Las páginas se comprueban después desde Central; un fallo no habilita otra instalación
ni otro periodo hasta resolverlo. HTTP/texto no acredita funciones de negocio ni
compatibilidad de scripts. No hay rollback automático.

## Pausa y recuperación

Pausar retira siguientes envíos y pausa trabajos todavía no enviados; no interrumpe
un instalador reservado. Reanudar conserva el alcance y exige confirmación vigente.
Un periodo incierto necesita consulta explícita de la misma operación. Reconciliar
no reactiva una política pausada. Los trabajos anteriores no recuperan autoridad al
volver a aprobar una política: su revisión queda invalidada.

Conector muestra su ventana pendiente aun tras retirar el consentimiento. El
superusuario puede cancelar antes de reservar instalación y recuperar el estado
anterior solo si la configuración sigue intacta. No se cancela como no ejecutado
un diario existente. «Revisar ventana pendiente» abre una tarea separada: tras
revisar Joomla, su configuración y el resultado, «Cerrar periodo revisado» conserva
exactamente la configuración actual. Exige confirmación y rechaza cambios desde que
se abrió el formulario. Solo cierra si no hubo preparación, existe cancelación durable
o el diario confirma instalación correcta. No reactiva la política de Central.
Un instalador incierto o un gate ajeno siguen bloqueados: resolver la instalación y
la recuperación localmente; no borrar diarios ni liberar reservas desconocidas.
Si se interrumpe el proceso entre el cierre duradero del periodo y la liberación de
su propia reserva, el siguiente CLI vuelve a mostrarlo pendiente de revisión. Cerrar
exige el mismo resultado terminal conocido y conserva la configuración; no toma una
reserva de otra operación ni vuelve a instalar.

Para operar hacen falta cron externos de Central y Conector. Una ventana de una
hora no garantiza que todas las consultas, copia y comprobaciones quepan con
cualquier frecuencia de cron. Caducidad o respuesta desconocida detienen el flujo.
Cambiar prerelease requiere cerrar pendientes con la revisión que los creó; no hay
compatibilidad prometida entre planes de desarrollo.

El carril de Central reparte hasta 25 sitios por turno con un presupuesto agregado de
15 segundos, y calcula el siguiente horario localmente fuera de ventana. Un sitio
bloqueado no detiene los demás. No equivale a carga real probada de mil instalaciones.
Una instalación o copia en Jobs conserva la reserva de su grupo de servidor entre
turnos hasta confirmar resultado y páginas. «Consultar resultado» en Trabajos solo
lee la misma operación; no habilita repetirla. Las sondas de inventario no se convierten
en escritura por esta reserva. Si Joomla sustituye el ID/propiedad de una extensión,
la autorización anterior no se traslada implícitamente: revisar y autorizar su identidad
actual antes del siguiente periodo. Los avisos públicos mantienen sus criterios;
configura silencios cuando proceda para periodos offline previstos.
