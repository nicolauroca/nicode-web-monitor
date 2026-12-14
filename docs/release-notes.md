# Nicode Web Monitor 1.2.0-dev.9

**Desarrollo previo a beta · 14 de diciembre de 2026. No es una versión final.**

[Descarga de los paquetes](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.9): `pkg_nicodemonitor-1.2.0-dev.9.zip` y `pkg_nicodeconnector-1.2.0-dev.9.zip`, con `SHA256SUMS.txt`. Los archivos Source code no se instalan en Joomla.

- **Activar, desactivar y desinstalar desde Central:** nuevo permiso y credencial independientes. El root local elige acciones e identidades; las opciones sin marcar quedan denegadas.
- **Selección fija entre sitios:** hasta veinte destinos, un objetivo principal por sitio/lote; marcados o todas las coincidencias autorizadas recientes. Preparar no cambia extensiones. Cada plan abre una página independiente con estados, versiones y todos los hijos afectados.
- **Propietarios y dependencias:** hijos se retiran mediante su paquete, con coincidencia exacta del manifiesto. Se bloquean núcleo, acceso/autenticación, el propio producto, plantillas en uso y dependencias declaradas incompatibles o de contrato desconocido. Las dependencias no declaradas requieren revisión del fabricante.
- **Protección y ejecución independientes:** revisión ligada a las condiciones de copia/páginas del sitio, confirmación específica, Jobs con exclusión por servidor y CLI local. Joomla cambia estados o desinstala con sus mecanismos nativos; otra invocación verifica el resultado.
- **Errores sin repetición:** preparación/envío se reservan antes del POST. Una respuesta perdida se consulta; la ausencia de permiso solo se cancela con un sello duradero que impide una preparación tardía. Un script iniciado sin resultado confirmado conserva diario y gate.
- **Revocación y recuperación local:** retirar el acceso bloquea efectos nuevos. Root puede cancelar no iniciados y verificar resultados conocidos sin restaurar autoridad remota. Verificar no vuelve a ejecutar scripts ni libera resultados inciertos.
- **Navegación y avisos:** Extensiones → selección → lote → plan/resultado, con enlaces de vuelta. Las confirmaciones de retirada avisan de scripts y posible pérdida de datos. Se distingue recuperación manual declarada de copia comprobada y de páginas sin condición automática.

Este recorrido necesita cron del Conector y de Central, ventana offline, exclusión real de otros escritores y recuperación comprobada. No modifica offline por su cuenta. No hay rollback automático ni garantía funcional de scripts de terceros. [Contrato y límites](extension-lifecycle.md), [verificación ejecutada](verification.txt).

Antes de cambiar de prerelease, finaliza/cancela pendientes y revisa inciertos con la versión que los creó. Las tablas se conservan; no se promete reanudar planes de anteriores versiones de desarrollo. Central y Conector pueden coexistir y monitorizar el mismo Joomla.

La [comparativa](competitive-analysis.md) incorpora el ciclo remoto como implementado dentro de este alcance. Continúan pendientes integridad/malware, feed mantenido de vulnerabilidades de extensiones, SSO, API pública, Lighthouse y otros bloques de la [hoja de cierre](product-roadmap.md). Akeeba Professional real, destino externo, restauración comercial, hosting/carga y auditoría independiente siguen pendientes; la normativa portátil Studio permanece en 1.0.0.
