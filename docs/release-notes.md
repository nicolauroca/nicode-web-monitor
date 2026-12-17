# Nicode Web Monitor 1.2.0-dev.15

**Desarrollo previo a beta · 17 de diciembre de 2026. No es una versión final.**

[Descargas](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.15): `pkg_nicodemonitor-1.2.0-dev.15.zip` y `pkg_nicodeconnector-1.2.0-dev.15.zip`, con `SHA256SUMS.txt`.

- **MCP:** puente local stdio con el SDK oficial Python; cinco herramientas de lectura por defecto y tres de mantenimiento cuando el operador lo habilita expresamente. No abre otro servicio público en Joomla.
- **Permisos y seguridad:** usa las claves independientes de Central, sus sitios/scopes/caducidad y los permisos locales de cada Conector. URL fijada, DNS público validado y TLS verificado; sin URLs arbitrarias, shell, proxies o redirecciones.
- **Planes y aprobación:** preparación sin efectos, confirmación exacta separada, cancelación y resultados de la cola nativa. El cliente debe solicitar autorización del operador; una anotación MCP no acredita por sí sola consentimiento humano.
- **Respuestas perdidas:** consulta API por identidad y huella de intención. Un reintento de «ahora» recupera la fecha original; no repite automáticamente POST ni duplica trabajos.
- **Documentación:** guía MCP, OpenAPI ampliado y comparativa actualizados. Central y Conector siguen funcionando en el mismo Joomla.

[Preparación de MCP](mcp.md), [API](management-api.md), [verificación ejecutada](verification.txt) y [comparativa](competitive-analysis.md). El puente se ejecuta desde el código de esta etiqueta en un entorno Python privado; no requiere un tercer instalable Joomla.

Las funciones anteriores siguen incluidas. Copia/restauración comercial Akeeba Pro, servicios externos reales, matriz de hosting/carga y auditoría independiente siguen pendientes según la [hoja de cierre](product-roadmap.md). Las restantes funcionalidades tienen trabajo propio; no se declara cerrado el producto.

Finaliza/cancela operaciones pendientes y revisa inciertos con la versión que los creó antes de cambiar de prerelease. No se promete reanudar planes de anteriores versiones de desarrollo. Normativa portátil Studio 1.0.0 sin cambios.
