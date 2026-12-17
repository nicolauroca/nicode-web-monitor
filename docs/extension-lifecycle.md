# Activar, desactivar y desinstalar extensiones

**1.2.0-dev.13 · desarrollo previo a beta.** Recorrido completo desde Central, con
alcance local explícito y ejecutor independiente. [Pruebas y límites](verification.txt).

## Preparar el sitio

1. En Conector → Mantenimiento, autoriza la capacidad **Activar, desactivar y
   desinstalar extensiones elegidas**. Central debe aceptar esa credencial desde
   la conexión del sitio. No se reutiliza el secreto de inventario o actualizaciones.
2. En **Elegir acciones sobre extensiones**, selecciona las acciones y extensiones
   concretas. Solo un superusuario local concede este alcance. Las opciones sin
   marcar quedan denegadas. Confirma la revisión de dependencias del fabricante.
3. Prepara la ventana manual con almacenamiento privado, sitio offline, exclusión
   de otros escritores y recuperación comprobada. Las duraciones disponibles son
   15/60/240 minutos. Offline por sí solo no detiene cron ni administradores.

Cambiar el alcance, el actor o la credencial invalida las preparaciones anteriores.
No se amplía esta autorización desde Central. Esta capacidad no requiere ZIP para
cambiar estados o retirar extensiones; los instaladores y las pruebas sí lo usan.

## Seleccionar y revisar en Central

Extensiones → **Activar, desactivar o desinstalar extensiones**. Consulta los permisos
de cada sitio mediante su botón. Navegar solo lee la información guardada. El catálogo
caduca a los quince minutos y no constituye permiso de ejecución por sí mismo.

Selecciona la acción y busca por extensión o sitio. Puedes marcar destinos o usar
**todas las coincidencias**, calculadas de nuevo en el servidor y filtradas por ACL.
Máximo veinte sitios por lote, un objetivo principal por sitio. Finaliza ese cambio
antes de preparar otro en el mismo Joomla; evita aprobar baselines que el primer
cambio dejaría obsoletos. Un paquete constituye un objetivo con todos sus hijos.

El lote fija los destinos. **Preparar siguiente destino** obtiene un plan sin efectos;
la tarea de trabajos también prepara uno por turno. Cada enlace abre su plan en una
página independiente: nombres, tipos, versiones, estado anterior y cambio solicitado.
No se muestran secretos, rutas privadas ni huellas como parámetros de uso habitual.
Una negativa conocida conserva su causa y el paso local necesario en el detalle del
plan. Los destinos cancelados explícitamente quedan fuera al aprobar los restantes;
no se reactivan ni reciben envíos. La aprobación vuelve a ligar todo el lote exacto.

Se comprueban identidad/propiedad, versiones y estados instalados, configuración,
referencias de módulos/menús/plantillas, manifiestos y entorno Joomla/PHP/DB. El
Conector repite esas condiciones al encolar y justo antes de reservar efectos.

## Copia, confirmación y ejecución

Se aplica la política compartida de protecciones del sitio: recuperación manual
declarada, copia reciente o copia específica, y páginas posteriores si se exigen.
Cada plan tiene enlace a esa configuración y botones separados para avanzar copia
o páginas. Modificar las condiciones invalida la aprobación anterior.

**Confirmar y encolar planes revisados** exige una confirmación nueva y liga todas
las revisiones y protecciones exactas. No ejecuta en esa petición. Jobs revalida el
autor y las ACL, conserva exclusión por grupo de servidor y envía la cola local.
El cron del Conector cambia el estado con el modelo nativo de Joomla o desinstala
con su instalador. Una segunda invocación verifica el resultado en otro proceso.
No se hace HTTP al propio Central para ejecutar acciones sobre sí mismo.

La desinstalación puede borrar datos y ejecutar scripts del fabricante. No hay
rollback automático. Mantén recuperación comprobada, revisa el resultado funcional
y vuelve a publicar la web explícitamente cuando corresponda. Este flujo no cambia
el modo offline ni reanima procesos externos por su cuenta.

## Propiedad, dependencias y exclusiones

- Activar/desactivar: plugins, componentes, módulos y plantillas admitidos.
  No se ofrece un cambio si el estado ya coincide. No modifica individualmente
  las publicaciones de cada instancia de módulo ni sus posiciones.
- Desinstalar: también bibliotecas y paquetes con identidad canónica. Un hijo se
  retira mediante su paquete, aunque el fabricante permitiera retirarlo suelto.
  La lista del manifiesto del padre debe coincidir exactamente con sus hijos.
- Se bloquean núcleo protegido/bloqueado, extensiones descubiertas sin instalar,
  plugins de acceso/autenticación, Central, Conector y sus ejecutores/paquetes.
  No se bloquean por marca otros productos independientes de Nicode Studio.
- Una plantilla predeterminada, asignada a menús o con plantillas hijas no se
  desactiva ni se retira. Paquetes con hijos excluidos o de tipo no admitido se bloquean.
- Se comprueban requisitos declarados en `nicodeLifecycle/requires/extension`,
  con atributos `type`, `element`, `folder` y `client` (`0` o `1`). Una dependencia
  ausente/inactiva impide activar su consumidor. Retirar o desactivar una extensión
  requerida por otros se bloquea; no se desinstalan consumidores implícitamente.
  Un bloque `dependencies` con contrato desconocido detiene la preparación.

Joomla no permite inferir todas las relaciones funcionales de código de terceros.
Estas comprobaciones no acreditan dependencias no declaradas, integraciones externas
ni resultados de negocio. La revisión local del fabricante sigue siendo necesaria.
La propiedad padre/hijo sigue el [contrato nativo de paquetes Joomla](https://manual.joomla.org/docs/next/building-extensions/install-update/installation/package/).

## Cancelación y resultados inciertos

Se persiste la preparación/envío antes de cada POST. Perder su respuesta no autoriza
a repetirlo. **Consultar el resultado existente** solo lee la misma operación; puede
recuperar una preparación o cola cuyo acuse se perdió.

Cancelar solo procede antes de reservar efectos y deja un recibo duradero. Si nunca
existió permiso preparado, Conector puede sellar su ausencia como cancelada, bajo el
mismo bloqueo que preparar: una petición tardía ya no puede crear ese permiso. Si
existía preparación pero se perdió su respuesta, consultarla antes de cancelar.

El root local puede cancelar desde Conector → Ciclo de extensiones → Operaciones
pendientes, aunque se hayan revocado las credenciales remotas. En automonitorización,
root puede leer ese recibo desde Central sin restaurar la autoridad remota.
Una nueva ventana no permite cambiar de carpeta ni abandonar un gate todavía
reservado: resolver su operación o cancelarla antes de efectos.

Un script iniciado sin resultado confirmado conserva diario y gate. No se cancela
como no ejecutado, no se reintenta y no se libera por tiempo. Requiere recuperación
local. El verificador CLI puede finalizar un resultado técnico conocido aun tras
revocar la credencial; nunca usa esa excepción para iniciar nuevos efectos.

Límites de trabajo: 5.000 registros de extensiones, 1.000 manifiestos/16 MiB agregados,
512 KiB por manifiesto y 10.000 referencias por tabla. Máximo 200 operaciones privadas
por instalación; no se purgan automáticamente diarios ni incertidumbres. La revisión
actual no acredita carga de una cartera grande ni scripts comerciales universales.
