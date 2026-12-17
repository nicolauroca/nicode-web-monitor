# Nicode Web Monitor 1.2.0-dev.19

**Desarrollo previo a beta · 17 de diciembre de 2026. No es una versión final.**

[Descargas](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.19): `pkg_nicodemonitor-1.2.0-dev.19.zip` y `pkg_nicodeconnector-1.2.0-dev.19.zip`, con `SHA256SUMS.txt`.

- **Clonado privado desde Central:** elegir origen, ejecutor y perfil, revisar captura y contenido, confirmar creación y consultar su resultado. Lista compacta y ficha independiente; mismo Joomla para ambos roles.
- **Autoridad local:** permisos/credenciales separados de origen y receptor. El propietario prepara carpeta/DB nuevas y cuenta restringida; Central selecciona nombres sin recibir claves, rutas ni contraseña inicial.
- **Transferencia protegida:** receptor atestado directamente por HTTPS, exportación cifrada para él, bloques autenticados y concesiones temporales. Las claves de API/MCP y otros permisos no se amplían.
- **Ejecución y recuperación:** cron común, reserva compartida, importación única y verificación independiente. Cancelación duradera, efectos parciales conservados para revisión y recuperación local incluso con el motor desactivado; conservación acotada de artefactos.
- **Copia independiente:** configuración, secreto y administrador nuevos; usuarios originales bloqueados/anonimizados, sesiones y accesos nativos retirados. Offline y correo desactivado; revisión del propietario antes de servir.
- **Protección del propio Conector:** sus instaladores bloquean el cambio mientras haya clonado pendiente o una exportación con concesión vigente. Corregido el catch que podía repetir mutaciones de consentimiento de archivos después de una excepción.

[Guía de clonado](cloning.md), [pruebas ejecutadas](verification.txt) y [comparativa](competitive-analysis.md). Usuarios, editor, API/MCP, seguridad, calidad web y las capacidades anteriores continúan incluidas.

No sobrescribe ni publica webs. Los secretos de extensiones de terceros requieren revisión local; no es anonimización universal ni restauración comercial de Akeeba. Ver límites y entornos admitidos en la guía.

Finaliza/cancela operaciones y revisa inciertos antes de cambiar de prerelease. No se promete compatibilidad entre versiones de desarrollo. Normativa portátil Studio 1.0.0 sin cambios.

La [hoja de cierre](product-roadmap.md) conserva los huecos y las validaciones pendientes. Esta entrega no cierra el producto ni lo convierte en beta final.
