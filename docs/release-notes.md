# Nicode Web Monitor 1.2.0-dev.21

**Desarrollo previo a beta · 22 de diciembre de 2026. No es una versión final.**

[Descargas](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.21): `pkg_nicodemonitor-1.2.0-dev.21.zip` y `pkg_nicodeconnector-1.2.0-dev.21.zip`, con `SHA256SUMS.txt`.

- **Joomla 5.4 y 6:** instalación, conexión, interfaz, mantenimiento y clonado ensayados. PHP 8.3+ es obligatorio también en Joomla 5.4; MySQL/MariaDB, Sodium y cURL siguen siendo requisitos.
- **Actualización dentro de la misma versión mayor:** planes, proveedores y ejecutor rechazan el salto 5→6. Dos actualizaciones oficiales5.4.11→5.4.12 ensayadas, con respuesta perdida, cola HTTPS, cron instalado y verificación independiente.
- **Diario de copias nativas:** crear, avanzar o consultar conserva la sección correcta y el sitio seleccionado.
- **Pruebas y diagnóstico:** mínimo PHP y valores vacíos de formulario explícitos; los campos ausentes no añaden avisos PHP a las respuestas JSON. Limpieza nativa sin null, fixtures ligados a los ZIP actuales y restauración completa de parámetros del ensayo de archivos.
- **Comparativa revisada:** clonado figura implementado; faltan GA4, automatización de futuras versiones de core y lectura de sus proveedores oficiales TUF. Las pruebas de instalación de un ZIP fijado no cubren ese lector. Se retiran atribuciones a terceros no corroboradas.

La revocación completa de los 18 ámbitos, las capacidades anteriores y los propietarios independientes se conservan. Un mismo Joomla puede ser Central, supervisado o ambos.

[Verificación](verification.txt), [instalación](installation-from-zero.txt), [comparativa](competitive-analysis.md) y [pendientes](product-roadmap.md). Antes de actualizar, finaliza o cancela intentos y revisa los inciertos desde Conector. No hay compatibilidad prometida entre versiones de desarrollo. Normativa Studio 1.0.0 sin cambios.

Faltan validación comercial de copias/recuperación, cuentas externas, hosting/carga y auditoría independiente. Esta entrega no declara terminado el producto.
