# Cierre de producto — Nicode Web Monitor

Revisión: 13 de diciembre de 2026. **Desarrollo previo a beta**, versión 1.1.1-dev.16.
Este documento fija el orden de trabajo y las condiciones de cierre. No presenta
funciones propuestas como disponibles ni compromete fechas.

## Objetivo

Gestionar Joomla desde Joomla, con instalación guiada, permisos controlados por
cada sitio y tareas comprensibles. Central puede supervisarse a sí mismo. La
normativa corporativa conserva su versión independiente; esta hoja no la modifica.

## Orden y condiciones de cierre

| Bloque | Estado real | Para cerrarlo |
| --- | --- | --- |
| 1. Actualizaciones guiadas | Catálogo de ofertas fechadas, descubrimiento de preparaciones, revisión completa y ejecución ligada al permiso revisado. Preparación y credenciales aún técnicas/locales. | Autorizar desde Conector mediante asistente; refresco explícito de proveedores con capacidad propia; elegir y descargar desde proveedores del sitio con TLS/destinos validados, licencias locales, integridad, compatibilidad y dependencias. Completar extensiones y después Joomla core. |
| 2. Copias y recuperación | Capturas experimentales; una captura no acredita restauración. | Integrar proveedor consolidado, programación, copia previa a actualización, antigüedad, conservación y almacenamiento externo; restaurar archivos/base de datos en instalaciones aisladas y documentar el resultado. |
| 3. Disponibilidad y avisos | Consulta autenticada de inventario y correo de cambios; no uptime público. | Sonda pública separada, HTTP/TLS, respuesta y certificados, incidentes/recuperación y reglas; observador externo para la caída de Central; cron real y entrega a buzón externo. |
| 4. Carteras y equipos | Fichas y filtros; ACL por componente. Catálogo de ofertas paginado/buscable. | Clientes, etiquetas, grupos, directorio paginado/ordenado, búsqueda de extensiones entre sitios y autorización por cliente/sitio comprobada en servidor. |
| 5. Seguridad operativa | Credenciales por capacidad, consentimiento, TLS/pinning, revocación y diarios. Revisión interna. | Rotación guiada, registro de seguridad, gestión de incidentes, revisión independiente y pruebas adversarias; fuentes mantenidas de vulnerabilidades con rangos/fechas y cobertura explícita. |
| 6. Informes e integraciones | Sin informes profesionales generales. | Exportaciones filtradas, informes por periodo y cliente, resúmenes programados, canales adicionales y webhooks firmados con límites/consentimiento. |
| 7. Mantenimiento ampliado | Configuración y tareas en lectura; no consola remota. | Acciones concretas de caché/offline/ajustes con permisos propios, valores antes/después, detección de cambios concurrentes y verificación. Programación/lotes solo después de estabilizar cada acción individual. |
| 8. Distribución y validación | ZIP reproducibles y prereleases; matriz de laboratorio limitada. | Actualizador Joomla de ambos paquetes, canales estable/desarrollo, política de soporte/compatibilidad futura, instalación limpia, actualización desde beta, matriz de hosting/PHP/DB, accesibilidad, carga, recuperación y documentación completa. |

Ningún bloque está cerrado por mejorar solo su aspecto. Cada capacidad necesita
interfaz, contrato, autorización local, errores recuperables, pruebas y documentación.
La compatibilidad con antiguas versiones de desarrollo no se exige. El contrato de
actualización se fija al congelar la beta final.

## Primera entrega de esta hoja

La versión dev.16 cierra el recorrido de **revisión de paquetes ya preparados**:
catálogo → oferta → preparación descubierta → revisión → confirmación → resultado.
Las ofertas de inventario no autorizan escrituras. Un permiso cambiado o vencido,
otra versión instalada o un resultado incierto impiden una nueva instalación a
ciegas. El mantenimiento del propio Central remite a sus herramientas nativas.

Faltan la preparación/descarga automática y la configuración sencilla de permisos
de mantenimiento. No se presenta esta entrega como actualización de cualquier
extensión en un clic. Detalles en [Planificación y revisión](update-planning.md)
y evidencia de esta versión en [Verificación](verification.txt).

## Referencias de mercado

Consulta de páginas oficiales el 13 de diciembre de 2026: [mySites.guru](https://mysites.guru/features/),
[Watchful](https://watchful.net/watchful-features/) y [Panopticon](https://www.akeeba.com/products/panopticon.html).
Las funciones anunciadas fundamentan prioridades; no acreditan resultados de
pruebas propias sobre esos servicios. La comparación detallada se mantiene en
[competitive-analysis.md](competitive-analysis.md).
