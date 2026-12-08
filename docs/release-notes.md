# Nicode Web Monitor 1.1.1-dev.13 — Desarrollo

**Prerelease de desarrollo. No es una versión definitiva, estable ni una beta final.**

La navegación principal utiliza ahora la barra de herramientas nativa de Joomla,
por encima de la franja compacta de Nicode Studio.

- Central: Sitios, Comprobaciones, Mantenimiento, Añadir sitio y Opciones, según
  los permisos de la cuenta. Se retira el menú principal del interior del componente.
- Conector: Conexión, Permisos de consulta y Opciones. El acceso a permisos abre
  el bloque local y no guarda ni envía cambios.
- La sección actual se identifica con aria-current y estilo nativo activo, en
  negrita y subrayado. Las fichas de sitios mantienen Sitios como sección principal.
- Joomla gestiona posición, temas y presentación móvil del toolbar. El título
  del producto permanece en la franja corporativa, sin duplicarlo en otra cabecera.
- Las pestañas por sitio, migas, filtros y acciones con avisos/confirmaciones
  permanecen dentro del componente. La franja corporativa conserva identidad,
  documentación y enlace al otro componente.
- Norma obligatoria para futuras extensiones en
  [docs/brand/administrator-shell.md](https://github.com/nicolauroca/nicode-web-monitor/blob/main/docs/brand/administrator-shell.md),
  con integración compartida y copias independientes en cada paquete.

Se conservan el ancho completo, conexión, autoseguimiento, políticas de consulta,
credenciales independientes y confirmaciones de mantenimiento.

## Instalar

En Central: **pkg_nicodemonitor-1.1.1-dev.13.zip**.
En cada sitio: **pkg_nicodeconnector-1.1.1-dev.13.zip**.
Si Central también se supervisa, instalar ambos en ese Joomla. Actualizar los dos
paquetes completos, sin desinstalar ni borrar tablas. «Source code» no es instalable.

Se mantiene el requisito de Sodium nativo. Copias y actualizaciones siguen siendo
experimentales y requieren preparación local, permisos, credenciales independientes
y confirmación explícita. Pruebas ejecutadas y límites: docs/verification.txt.
