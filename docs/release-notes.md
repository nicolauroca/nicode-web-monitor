# Nicode Web Monitor 1.1.1-dev.16 — Desarrollo

**Prerelease de desarrollo. No es una versión definitiva, estable ni una beta final.**

Central incorpora el primer bloque de mantenimiento guiado: explorar ofertas,
descubrir paquetes preparados, revisar sus condiciones y confirmar el plan exacto.

- Catálogo fechado con búsqueda de todas las ofertas y páginas de 25 filas;
  diferencia ofertas antiguas, ambiguas, desconocidas y consulta denegada.
- Páginas independientes para oferta, autorización, preparaciones y operación,
  con migas y regreso. Formularios nativos, también sin JavaScript.
- Descubrimiento autenticado de paquetes preparados: no hay que copiar el ID.
- Revisión completa de paquete, identidad, versión instalada, permiso y reserva
  compartida antes de mostrar confirmación; incluye los hijos de los paquetes.
- Ejecución ligada a la huella exacta del permiso revisado. Un permiso modificado,
  vencido, estado online o mantenimiento pendiente bloquea el envío.
- Revisiones nuevas fallidas invalidan la aprobación anterior. Estado incierto
  duradero, consulta sin reinstalar y reconciliación del mismo plan aprobado.
- La conexión local del propio Central conserva inventario y herramientas nativas.
- Hoja de cierre del producto en docs/product-roadmap.md, con requisitos pendientes
  y separación explícita entre capacidades actuales y propuestas.

La preparación local del ZIP, credencial independiente, directorios privados,
parada de escritores y recuperación siguen siendo necesarias. No se descargan
actualizaciones de proveedores automáticamente. Una declaración del operador no
se presenta como una restauración probada. Core y copias siguen experimentales.

## Instalar

En Central: **pkg_nicodemonitor-1.1.1-dev.16.zip**.
En cada sitio: **pkg_nicodeconnector-1.1.1-dev.16.zip**.
Si Central también se supervisa, instalar ambos allí. Actualizar los dos paquetes
completos, sin desinstalar ni borrar tablas. «Source code» no es instalable Joomla.
La normativa portátil Nicode Studio mantiene su versión independiente 1.0.0.

Pruebas ejecutadas y límites: docs/verification.txt.
Contrato y recorrido: docs/update-planning.md.
