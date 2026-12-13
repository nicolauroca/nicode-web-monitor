# Nicode Web Monitor 1.2.0-dev.3

**Desarrollo previo a beta · 13 de diciembre de 2026. No es una versión final.**

[Descarga de los paquetes](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.3): `pkg_nicodemonitor-1.2.0-dev.3.zip` y `pkg_nicodeconnector-1.2.0-dev.3.zip`, con `SHA256SUMS.txt`. Los archivos Source code no se instalan en Joomla.

- **Protecciones por sitio para Paquetes**: recuperación manual declarada, exigir copia reciente del perfil exacto o crear una copia específica antes de cada despliegue. Los perfiles se eligen por su nombre.
- Reserva y vínculo duraderos antes de contactar con el proveedor. Pérdidas de respuesta se consultan con la misma operación; no repiten inicio ni pasos inciertos. Un perfil diferente, una fecha futura o una copia caducada no habilitan instalar.
- **Páginas clave**: listado → detalle → formulario, criterios HTTP 200, tiempo y texto HTML estático; resultados y motivos por página, sin guardar cuerpos ni enviar cookies/credenciales. HTTPS verificado, origen del sitio, sin redirecciones ni rutas de administración/API.
- **Consentimiento independiente en Conector**, denegado de entrada. La autorización de portada o de OSV no permite leer otras páginas.
- Páginas posteriores a la verificación técnica pueden detener el lote. Los resultados previos a instalar no sirven y el piloto sigue exigiendo confirmación funcional. Cambiar política o criterios invalida el plan anterior.
- Corrección de identificadores de trabajos tras confirmar transacciones, reserva de copias ligada a los trabajos antes de efectos y rotación de campañas/colas para que las inciertas no acaparen todas las pasadas.
- Navegación móvil legible y enlaces al resultado de la copia concreta; cancelación de reservas sin efecto y conservación de las copias ya iniciadas.

Actualizar Central en el gestor y Conector en los sitios supervisados; ambos pueden coexistir en un mismo Joomla. Antes de cambiar de prerelease, finalizar/cancelar pendientes y revisar los inciertos con la versión que los creó. Después crear lotes nuevos y configurar los nuevos consentimientos: no se promete reanudar planes de anteriores versiones de desarrollo.

Las políticas nuevas se aplican al flujo **Paquetes**; los flujos separados de ofertas y Joomla core conservan sus propios controles. Las copias necesitan Akeeba Backup Professional preparado, permiso aceptado y perfil aprobado localmente. Su protocolo está probado con proveedor simulado: **faltan Akeeba Pro real, destino externo y restauración funcional completa**. No se ofrece rollback automático ni publicación automática del sitio al terminar. Las páginas no renderizan JavaScript ni prueban pagos/formularios.

[Guía de protección](deployment-protection.md), [verificación actual](verification.txt) y [pendientes reales de producto](product-roadmap.md). Continúan pendientes auditoría independiente, matriz real de hosting y otros bloques de paridad con las plataformas comerciales.

La normativa portátil Nicode Studio permanece en 1.0.0, independiente de esta aplicación.
