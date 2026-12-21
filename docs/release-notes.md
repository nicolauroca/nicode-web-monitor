# Nicode Web Monitor 1.2.0-dev.20

**Desarrollo previo a beta · 21 de diciembre de 2026. No es una versión final.**

[Descargas](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.20): `pkg_nicodemonitor-1.2.0-dev.20.zip` y `pkg_nicodeconnector-1.2.0-dev.20.zip`, con `SHA256SUMS.txt`.

- **Revocación completa corregida:** «Revocar todos» retira los 18 ámbitos, incluidas las dos credenciales de clonado que dev.19 omitía. Las credenciales anteriores se rechazan tanto en HTTP como en el motor.
- **Emergencia siempre accesible:** si se retira inventario y solo permanecen permisos de clonado, Accesos sigue disponible para revocarlos. El contador, la retirada y el uninstall usan el mismo catálogo canónico.
- **Pruebas ampliadas:** rollback, retirada de todos los hashes, rechazo de credenciales antiguas, navegación con/sin JavaScript, TLS y el caso de solo permisos de clonado. Nuevo ejecutor reproducible para matrices de PHP con Joomla desechables independientes.
- **Comparativa más precisa:** las páginas posteriores se comparan como comprobaciones HTTP/texto. No se confunden con pruebas de negocio ni renderizado CSS/JavaScript.

Clonado privado, usuarios, editor, API/MCP y las capacidades anteriores continúan incluidas. La corrección conserva diarios, reservas y copias parciales; no repite ni revierte efectos automáticamente.

[Verificación vigente](verification.txt), [seguridad](security.md), [clonado](cloning.md) y [comparativa](competitive-analysis.md). Antes de actualizar, cancela/finaliza intentos y cierra los inciertos desde el Conector. No hay compatibilidad prometida entre versiones de desarrollo. Normativa Studio 1.0.0 sin cambios.

La [hoja de cierre](product-roadmap.md) conserva las implementaciones y validaciones pendientes. Esta entrega no declara terminado el producto.
