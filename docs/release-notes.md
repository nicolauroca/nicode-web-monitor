# Nicode Web Monitor 1.2.0-dev.18

**Desarrollo previo a beta · 17 de diciembre de 2026. No es una versión final.**

[Descargas](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.18): `pkg_nicodemonitor-1.2.0-dev.18.zip` y `pkg_nicodeconnector-1.2.0-dev.18.zip`, con `SHA256SUMS.txt`.

- **Editor remoto:** sitio → carpeta → archivo → editor → revisión → confirmación → resultado. Texto UTF-8, carpetas propias elegidas localmente y PHP opcional; núcleo/configuración excluidos.
- **Autoridad separada:** credenciales y ACL de consulta y edición; propietario local y permisos por sitio. Lectura directa, rutas en navegación cifrada y borrador privado de sesión.
- **Guardado y recuperación:** original/propuesta AEAD en Conector, revisión exacta y ventana manual offline. Staging privado en el mismo volumen, un reemplazo CLI y verificación en otro proceso. Restaurar prepara otro plan; no pisa cambios posteriores.
- **Recuperación local:** superusuario puede consultar copias previas aunque Central esté desconectada o sus permisos revocados. Incertidumbre duradera, revisión local y reserva compartida; sin repetir ni revertir automáticamente.
- **Operación más sencilla:** el cron de mantenimiento existente procesa también usuarios y archivos. Seguimiento automático en Central y mensajes específicos por flujo.

[Contrato del editor](remote-files.md), [verificación ejecutada](verification.txt) y [comparativa](competitive-analysis.md). Usuarios, API/MCP y las funciones anteriores siguen incluidas; sus claves no obtienen acceso automático a estos nuevos datos o acciones.

Finaliza/cancela operaciones pendientes y revisa inciertos antes de cambiar de prerelease. No se promete compatibilidad entre versiones de desarrollo. Normativa portátil Studio 1.0.0 sin cambios.

La [hoja de cierre](product-roadmap.md) conserva el trabajo funcional y las validaciones externas pendientes. Esta entrega no cierra el producto ni lo convierte en beta final.
