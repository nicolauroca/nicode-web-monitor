# Nicode Web Monitor 1.2.0-dev.17

**Desarrollo previo a beta · 17 de diciembre de 2026. No es una versión final.**

[Descargas](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.17): `pkg_nicodemonitor-1.2.0-dev.17.zip` y `pkg_nicodeconnector-1.2.0-dev.17.zip`, con `SHA256SUMS.txt`.

- **Usuarios frontend:** consulta, búsqueda, creación bloqueada, edición de nombre/correo, grupos permitidos, bloqueo/habilitación, cambio obligatorio de contraseña y eliminación de cuentas admitidas.
- **Autoridad local:** credenciales distintas de consulta y modificación; grupos, datos y acciones elegidos por el propietario. Cuentas administrativas/API y grupos fuera de alcance protegidos. ACL por sitio y función.
- **Recorrido guiado:** lista → cuenta → cambio → revisión Antes/Después → confirmación separada → ejecutor CLI → verificación independiente. Cancelación duradera y recuperación del mismo intento; no se repiten efectos inciertos.
- **Privacidad y seguridad:** planes AEAD en Conector; Central conserva metadatos/huellas sin directorio ni datos del plan. Búsqueda/borrador cifrados en sesión; sesiones obsoletas cerradas, sin fabricar comprobaciones MFA.
- **Coordinación:** reserva compartida con instalaciones/copias, conservación de incertidumbre, revisión local y consulta automática de resultados. El mismo Joomla puede ser Central y destino.

[Contrato de usuarios](remote-users.md), [verificación ejecutada](verification.txt) y [comparativa](competitive-analysis.md). API/MCP y las funciones anteriores siguen incluidas; sus claves no obtienen acceso automático a estos nuevos datos o acciones.

Finaliza/cancela operaciones pendientes y revisa inciertos antes de cambiar de prerelease. No se promete compatibilidad entre versiones de desarrollo. Normativa portátil Studio 1.0.0 sin cambios.

La [hoja de cierre](product-roadmap.md) conserva el trabajo funcional y las validaciones externas pendientes. Esta entrega no cierra el producto ni lo convierte en beta final.
