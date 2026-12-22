# Nicode Web Monitor 1.2.0-dev.22

**Desarrollo previo a beta · 22 de diciembre de 2026. No es una versión final.**

[Descargas](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.22): `pkg_nicodemonitor-1.2.0-dev.22.zip` y `pkg_nicodeconnector-1.2.0-dev.22.zip`, con `SHA256SUMS.txt`.

- **Actualizaciones oficiales de Joomla:** ofertas TUF mediante verificador y raíz instalados, transporte HTTPS fijado y caché verificada con protección concurrente. No hay retroceso a XML cuando la confianza TUF falla.
- **Paquete exacto:** tamaño y digest autenticados, mirrors acotados y requisitos antes de preparar. Preparar no instala: la cola exige otra confirmación; ejecuta el CLI local y verifica otro proceso.
- **Interfaz:** mensajes claros de confianza/transporte, retirada de ofertas antiguas al fallar y confirmación de cola independiente, sin marcar. Recorrido con y sin JavaScript ensayado.
- **Validación real:** actualizaciones oficiales TUF 5.4.11→5.4.12 y 6.2.1→6.2.2; rechazo de metadatos alterados, concurrencia y raíz ausente. La [comparativa](competitive-analysis.md) refleja el recorrido completo.

Joomla 5.4/6, PHP 8.3+, MySQL/MariaDB, Sodium y cURL. Solo misma versión mayor; salto 5→6 bloqueado. Central y Conector conservan propietarios independientes y pueden convivir en el mismo Joomla. Normativa Studio 1.0.0 sin cambios.

[Contrato TUF](core-updates-tuf.md), [verificación](verification.txt), [instalación](installation-from-zero.txt) y [pendientes](product-roadmap.md). Antes de actualizar, finaliza o cancela intentos y revisa los inciertos desde Conector. No hay compatibilidad prometida entre versiones de desarrollo.

Quedan GA4, automatización futura de core, validación comercial de copias/recuperación, cuentas externas, hosting/carga y auditoría independiente. Esta entrega no declara terminado el producto.
