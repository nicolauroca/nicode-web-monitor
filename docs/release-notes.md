# Nicode Web Monitor 1.2.0-dev.11

**Desarrollo previo a beta · 17 de diciembre de 2026. No es una versión final.**

[Descargas](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.11): `pkg_nicodemonitor-1.2.0-dev.11.zip` y `pkg_nicodeconnector-1.2.0-dev.11.zip`, con `SHA256SUMS.txt`. Instalar los dos paquetes, no Source code.

- **Calidad web:** Lighthouse/PageSpeed en móvil y escritorio; rendimiento, accesibilidad, buenas prácticas y SEO. CrUX directo e histórico con ventanas p75 de usuarios reales, separado de laboratorio.
- **WebPageTest y GTmetrix:** claves cifradas, catálogo de ubicaciones/navegadores de la cuenta, perfiles explícitos y límites diarios. Necesitan acceso y, según cuenta, créditos propios.
- **Control por cada Joomla:** seis permisos locales inicialmente denegados; Central confirma autoridad e inventario antes de consultar. También funciona cuando ambos paquetes están en el mismo Joomla.
- **Cola segura:** selección revisada, aprobación idempotente, CLI independiente con señal de actividad y una etapa por turno. Las solicitudes inciertas no se reenvían; se consulta la misma prueba o se concilia su identificador.
- **Informes navegables:** páginas, historial, categorías y recomendaciones en pantallas propias, comparación solo compatible, programación diaria/semanal, alertas y recuperación con evidencia reciente.
- **Documentos:** importar Lighthouse JSON; exportar JSON/CSV/HTML/PDF, diseños privados y bloque de calidad optativo en informes del cliente. Sin renderizar HTML del proveedor ni ejecutar Chrome en Joomla.

[Configuración y límites](web-quality.md), [verificación ejecutada](verification.txt) y [comparativa actualizada](competitive-analysis.md). Lighthouse real ensayado en Chrome; contratos CrUX/WPT/GTmetrix y sus flujos ensayados con respuestas controladas. No se ha validado una cuenta comercial ni su facturación. PSI anónimo devolvió cuota 429, no una auditoría correcta.

Las capacidades anteriores siguen incluidas. Copia/restauración comercial Akeeba Pro, hosting/carga y auditoría independiente continúan como condiciones de cierre en la [hoja de producto](product-roadmap.md).

Antes de cambiar de prerelease, finaliza/cancela operaciones pendientes y revisa inciertos con la versión que los creó. Las tablas se conservan; no se promete reanudar planes de anteriores versiones de desarrollo. Normativa portátil Studio 1.0.0 sin cambios.
