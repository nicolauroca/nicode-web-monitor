# Planificación y revisión de actualizaciones

Nicode Web Monitor **1.1.1-dev.16 — desarrollo previo a beta**.

## Recorrido del usuario

Central → Sitios → ficha → Mantenimiento → Extensiones.

1. **Actualizaciones detectadas** muestra las ofertas compartidas en la última
   observación. Buscar recorre toda la lista; se muestran 25 filas por página.
   Entrar en una oferta sustituye el catálogo por su detalle y conserva el filtro.
2. **Consultar preparaciones del Conector** obtiene candidatos con la credencial
   independiente de actualizaciones. No pide referencias técnicas al usuario.
   Todavía requiere un paquete de confianza preparado por un operador local.
3. **Revisar esta preparación** comprueba ZIP/hash, manifiesto, identidad, versión
   instalada, permiso local, caducidad y reserva compartida. No instala ni crea una
   reserva de mantenimiento remota. Registra la revisión en el diario de Central.
4. La ficha de operación muestra versiones, extensiones incluidas y condiciones.
   La recuperación y los procesos detenidos son declaraciones del operador local;
   no se presentan como una restauración o parada de escritores comprobadas.
5. **Confirmar y ejecutar actualización** necesita checkbox nuevo, permiso, CSRF
   y la huella exacta del permiso revisado. Se comprueban de nuevo las condiciones
   en el sitio antes de invocar el instalador.
6. Resultado confirmado o estado **Sin confirmar**. Un efecto incierto solo permite
   consultar estado y revisar efectos; no volver a enviar la instalación.

Ofertas, autorización avanzada, preparaciones, operaciones y detalle de operación
tienen direcciones y enlaces de retorno propios. Funcionan sin JavaScript. No hay
peticiones a otros sitios al abrir páginas GET de Central.

## Qué acredita cada dato

Inventario y consulta de proveedores tienen fechas independientes. Para describir
el catálogo como observado recientemente, ambas y la recepción deben tener menos
de 24 horas, sin fechas futuras incoherentes, y existir proveedores habilitados.
Se utiliza el proveedor más antiguo; consultar uno no rejuvenece los demás.

Las ofertas idénticas se deduplican. Versiones desconocidas siguen sin confirmar;
ofertas distintas para una extensión se marcan ambiguas, sin elegir silenciosamente
el destino. Ofertas iguales o anteriores a la instalada se descartan. Lista vacía,
parcial, denegada o antigua nunca equivale a «todo actualizado».

La coincidencia con una preparación exige ID, tipo, elemento y versiones exactos.
No acredita licencias, compatibilidad con otras extensiones ni confianza en el autor.
El checksum identifica bytes; no sustituye la revisión de origen del paquete.

## Contrato de extensión y seguridad

Ruta existente `task=update_extension`, HTTPS y Bearer exclusivo de actualizaciones:

- GET `site_id,action=preparations`: metadatos de hasta 50 preparaciones. Explora
  como máximo 200 entradas locales; indica lista parcial. No instala ni hace la
  verificación completa del ZIP de cada candidato.
- GET `site_id,operation,action=review`: revisión completa. Devuelve `prepared`,
  plan acotado y `review` con huella SHA-256 del permiso, caducidad, identidad,
  hijos, offline observado y disponibilidad orientativa del gate compartido.
- GET `site_id,operation,action=status`: recibo de una operación ya iniciada.
- POST JSON `site_id,operation,action=update,confirmed=true,review_hash`: ejecuta
  exclusivamente la preparación revisada. Faltas/extras ambiguos se rechazan.

La revisión se sanea tanto en Conector como en Central; no lleva rutas, URLs de
descarga ni secretos. La lista se muestra durante cinco minutos desde la sesión Joomla del
administrador, ligada al sitio: una única lista de hasta 50 candidatos por sesión.
Consultar otro sitio sustituye esa lista, sin acumular cachés de toda la cartera.
Se borra antes de una nueva consulta. Fallar la
consulta no conserva una lista antigua como si fuera reciente.

Central guarda incertidumbre y el plan aprobado antes de enviar efectos. Una
revisión nueva fallida invalida la anterior. Formularios antiguos, permisos
renovados/modificados, caducidad, online o gate pendiente bloquean la ejecución.
Conector compara la huella del permiso y repite la validación del paquete/estado;
el gate sigue siendo la exclusión autoritativa al ejecutar. Una revisión no
reserva la futura ventana ni elimina las carreras con escritores externos.

La reconciliación exige el mismo plan aprobado. Una respuesta con otro plan deja
la operación sin confirmar. Los diarios conservan actor, estados y digest, sin
credenciales. El protocolo de core conserva su contrato separado experimental.

## Límites vigentes

Preparación de ZIP, directorios privados, parada de escritores, recuperación y
credencial de mantenimiento siguen a cargo del operador local según
[maintenance.txt](maintenance.txt). No se descargan paquetes desde URLs arbitrarias,
no se refrescan proveedores al recoger inventario y no se habilitan lotes.

El propio Central puede seguir monitorizado mediante inventario local. Esta
conexión no ejecuta mantenimiento remoto; ofrece enlaces a actualizadores nativos.
El ejecutor independiente para mantener el propio Central sigue pendiente.
