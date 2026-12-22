# Documentación vigente — Nicode Web Monitor

Entrega de desarrollo: **1.2.0-dev.22**.
No es una beta final ni una versión de producción.
Central y Conector admiten Joomla 5.4 y Joomla 6 con PHP 8.3 o posterior.
El cambio de Joomla 5 a 6 permanece bloqueado; esta compatibilidad no lo autoriza.
La compatibilidad con anteriores versiones de desarrollo no forma parte del contrato actual.

- [Guía de operación de todas las capacidades](operational-guide.md): recorridos, permisos, colas, proveedores y límites.
- [Instalación y conexión](installation-from-zero.txt): los dos paquetes, el código
  temporal y la combinación de central y sitio supervisado en un mismo Joomla.
- [Arquitectura](architecture.txt): responsabilidades, paquetes, datos y permisos.
- [Marca y aplicación visual](brand/README.md): manual Nicode Studio, recursos originales y reglas del producto.
- [Normativa transversal portátil de Nicode Studio](nicode-studio/NICODE-STUDIO-NORMA.md): referencia fija, independiente del producto, versión 1.0.0.
- [Compartir la normativa con otros proyectos/agentes](nicode-studio/EMPEZAR-AQUI.md): ZIP, Markdown e instrucciones de adopción.
- [Administración común](brand/administrator-shell.md): toolbar nativo, ancho completo e identidades separadas de producto y estudio.
- [Usabilidad y navegación comunes](brand/administrator-ux.md): pantallas por objetivo, detalle progresivo, retorno, formularios y estados.
- [Interfaz del Central](central-ui.txt): organización, estados, inventario y mantenimiento.
- [Interfaz del Conector](connector-ui.txt): diseño, estados, accesibilidad y límites.
- [Prioridades y diagnóstico](site-health.txt): semáforos, referencias, criterios y tiempo de consulta.
- [Capacidades actuales y comparativa](competitive-analysis.md): funciones implementadas con alcance/validación, tabla Free/Premium, mySites.guru, YourSites, Panopticon archivado y pendientes.
- [Cambios detectados](inventory-changes.md): diferencias entre consultas, cobertura, privacidad y revisión exacta.
- [Inventario y permisos por sitio](inventory-and-sharing.txt): categorías, consentimiento y detalle guardado.
- [Protocolo de conexión](connector-contract.txt): vinculación, inventario y TLS.
- [API de gestión](management-api.md): claves delegadas, permisos/sitios, planes y confirmación, cola nativa, revocación y [OpenAPI](management-api.openapi.json).
- [Integración MCP](mcp.md): puente local stdio, SDK oficial, lectura por defecto y mantenimiento con revisión separada.
- [Archivos y editor remoto](remote-files.md): carpetas locales, lectura/escritura separadas, revisión, copia previa y restauración.
- [Clonado privado](cloning.md): permisos de origen/receptor, perfiles locales, dos revisiones, cron, copia independiente y recuperación.
- [Gestión remota de usuarios](remote-users.md): grupos/datos/acciones locales, consulta y cambios separados, revisión, CLI y recuperación.
- [Acceso temporal y actividad administrativa](administrator-access.md): cuenta local con MFA, pases, revocación, privacidad, historial y avisos.
- [Seguridad y revisión vigente](security.md): modelo de confianza, revocación, límites HTTP y pendientes antes de producción.
- [Comprobaciones automáticas](automatic-monitoring.txt): preparación, estados,
  ejecución en el hosting y correo.
- [Acciones desde Central](central-actions.md): catálogo, prioridades, permisos y confirmaciones.
- [Informes y diseñador](reports.md): plantillas privadas, marca del cliente, PDF/HTML/CSV, programación y límites de datos.
- [Planificación y revisión de actualizaciones](update-planning.md): ofertas, preparaciones, revisión y confirmación ligada al plan.
- [Actualizaciones oficiales de Joomla con TUF](core-updates-tuf.md): confianza nativa, ofertas, preparación y confirmación separada.
- [Actualizaciones recurrentes](automatic-updates.md): consentimiento independiente, ventanas locales, versiones futuras y recuperación.
- [Calidad web](web-quality.md): Lighthouse/PageSpeed, CrUX actual e histórico, WebPageTest, GTmetrix, permisos, ejecutor, informes y alertas.
- [Seguridad de archivos y extensiones](security-monitoring.md): recurrencia, referencias legítimas, añadidos/terceros, indicadores, ClamAV opcional y feed VEL.
- [Integridad del núcleo](core-integrity.md): referencia oficial exacta, lectura CLI, diferencias y cobertura.
- [Ciclo remoto de extensiones](extension-lifecycle.md): activar, desactivar y desinstalar por selección, permisos locales, paquetes, CLI y recuperación.
- [Actualizaciones por selección](update-campaigns.md): varias ofertas/sitios, preparación, revisión, piloto y cola local del propio Central.
- [Análisis de código de ZIP](package-code-review.md): revisión independiente, avisos paginados, cobertura y aprobación root del archivo exacto.
- [Distribución de paquetes](package-distribution.md): instalar o actualizar en todos los sitios o una selección, requisitos, piloto, CLI y resultados por destino.
- [Copias previas y páginas clave](deployment-protection.md): consentimiento independiente, políticas por sitio, comprobación posterior y resolución de estados.
- [Hoja de cierre de producto](product-roadmap.md): bloques pendientes y condiciones para beta/estable.
- [Mantenimiento experimental](maintenance.txt): copias, extensiones y Joomla core.
- [Recuperación](recovery.txt): límites de las capturas y restauración aislada.
- [Pruebas](testing.txt): comandos, requisitos y separación de los ensayos.
- [Verificación actual](verification.txt): lo ejecutado en esta revisión y sus límites.
- [Notas de la prerelease](release-notes.md): desarrollo, descargas y pasos de actualización.
- [Contexto de desarrollo](development-context.txt): decisiones y trabajo pendiente.

Estos documentos describen el código actual. Se han retirado las guías de alta
manual y los informes históricos que describían estados ya superados. Su contenido
continúa disponible en el historial de Git; no debe usarse como guía de instalación
ni atribuirse como validación de los paquetes actuales.
