# Nicode Web Monitor 1.2.0-dev.5

**Desarrollo previo a beta · 13 de diciembre de 2026. No es una versión final.**

[Descarga de los paquetes](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.5): `pkg_nicodemonitor-1.2.0-dev.5.zip` y `pkg_nicodeconnector-1.2.0-dev.5.zip`, con `SHA256SUMS.txt`. Los archivos Source code no se instalan en Joomla.

- **Protecciones compartidas en Paquetes, ofertas de extensiones y Joomla core gestionados por Nicode.** Copia reciente del perfil exacto o copia específica antes de instalar, con snapshot de política y criterios por operación.
- La confirmación liga el plan del proveedor y las condiciones locales. Una política, criterios, identidad o revisión cambiados bloquean formularios abiertos y trabajos pendientes. Al proveedor se envía su fingerprint original.
- **Paso de copia separado de instalar/encolar.** POST, CSRF, permisos y confirmación; una reserva o paso por envío. Las pérdidas de respuesta consultan la misma copia, sin repetir inicio ni pasos inciertos. Copiar no amplía la ventana de preparación.
- **Instalación técnica y páginas posteriores separadas.** Una acción consulta una página pendiente; también sirve la monitorización normal. No repite el instalador ni publica el sitio. El ejecutor de core sigue siendo CLI con verificación en otro proceso, incluido el propio Central.
- Fecha y último registro de páginas quedan fijados una vez al verificar. No sirven observaciones anteriores, del mismo segundo o heredadas de otra operación.
- **Cola corregida:** un recibo 202 incierto no se considera Completado. Las condiciones previas conocidas que ya no se cumplen pausan antes de efectos; con instalación aplicada y páginas pendientes el trabajo solo consulta estado. Incluye enlace a su actualización exacta.
- **Cuenta de copias:** el permiso de entrada API queda limitado a Akeeba; no se concede acceso global a la API de Joomla.
- **Ensayos reales locales:** actualización oficial Joomla 6.2.0 → 6.2.1 desde Central/CLI, 6.2.0 → 6.2.2 mediante el ejecutor instalado del Conector y restauración nativa en directorio y base distintos, con arranque y acceso a ambos componentes. No equivalen a validar Akeeba Professional ni alojamientos externos.

Las ofertas de extensiones del propio Central que abren el instalador nativo quedan fuera de este control; su distribución de ZIP por CLI sí usa el flujo protegido. Las herramientas de Joomla externas al componente conservan sus propios controles. Las copias desde Central requieren Akeeba Pro preparado y permisos/perfiles locales; siguen pendientes runtime comercial real, destino externo y restauración de su archivo. Las pruebas de protocolo utilizan proveedor simulado; la captura nativa experimental tiene el ensayo local descrito arriba.

Instala el paquete Central en el gestor y el paquete Conector en los sitios supervisados; ambos pueden coexistir en un mismo Joomla. Antes de actualizar entre prereleases, finaliza/cancela pendientes y revisa inciertos con la versión que los creó. No se promete reanudar planes dev anteriores. No se ofrece rollback automático ni publicación automática del sitio. Las páginas HTTP/texto no demuestran negocio, formularios o pagos. Esta entrega no implementa por sí sola políticas recurrentes desatendidas, SSO, API pública ni escáner de malware.

[Guía de protecciones](deployment-protection.md), [verificación vigente](verification.txt) y [pendientes de producto](product-roadmap.md). La normativa portátil Nicode Studio permanece en 1.0.0, independiente de esta aplicación.
