# Nicode Web Monitor 1.1.1-dev.14 — Desarrollo

**Prerelease de desarrollo. No es una versión definitiva, estable ni una beta final.**

La franja común separa ahora la identidad de Web Monitor de la firma del estudio.

- Izquierda: icono propio de Web Monitor (monitor con señal), nombre y sección.
  Central y Conector comparten el icono porque forman parte del mismo producto.
- Extremo derecho: firma Nicode Studio con su isotipo original y nombre, sin
  sustituir el icono del producto ni añadir enlaces comerciales.
- En móvil se mantiene el símbolo del estudio con nombre accesible y se oculta
  la etiqueta visual de la firma. Los enlaces siguen en el menú compacto.
- Se conservan la altura de 56 px, ancho completo y navegación principal en la
  barra nativa de Joomla. Los recursos se sirven desde la propia instalación.
- Norma reutilizable actualizada en
  [docs/brand/administrator-shell.md](https://github.com/nicolauroca/nicode-web-monitor/blob/main/docs/brand/administrator-shell.md).
  Cada paquete conserva su propia copia de los recursos.

Esta entrega cambia presentación y recursos. Conexión, autoseguimiento, permisos,
credenciales independientes y confirmaciones de mantenimiento conservan su comportamiento.

## Instalar

En Central: **pkg_nicodemonitor-1.1.1-dev.14.zip**.
En cada sitio: **pkg_nicodeconnector-1.1.1-dev.14.zip**.
Si Central también se supervisa, instalar ambos en ese Joomla. Actualizar los dos
paquetes completos, sin desinstalar ni borrar tablas. «Source code» no es instalable.

Se mantiene el requisito de Sodium nativo. Copias y actualizaciones siguen siendo
experimentales y requieren preparación local, permisos, credenciales independientes
y confirmación explícita. Pruebas ejecutadas y límites: docs/verification.txt.
