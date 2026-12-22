# Nicode Web Monitor

Monitorización y mantenimiento de varios Joomla desde un Joomla central. Software libre, GPL-2.0-or-later, desarrollo público.

**1.2.0-dev.21 · desarrollo previo a beta.** No es definitiva ni garantiza compatibilidad con anteriores versiones de desarrollo. [Validación y límites](docs/verification.txt).

## Instalar y conectar

Descarga los dos `pkg_` de la [prerelease](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.21). Los archivos «Source code» de GitHub no son instaladores Joomla.

1. Instala `pkg_nicodemonitor-1.2.0-dev.21.zip` en Central.
2. Instala `pkg_nicodeconnector-1.2.0-dev.21.zip` en cada sitio.
3. En Central → Añadir sitio, genera un código.
4. En Conector, introduce URL HTTPS de Central y código; conecta.

Identidad y credenciales se generan y verifican automáticamente. Un Joomla puede tener ambos paquetes y supervisarse a sí mismo: su inventario se consulta en proceso, sin DNS ni HTTP a su propia web.

Joomla 5.4 o Joomla 6, PHP 8.3+, MySQL/MariaDB, Sodium, cURL y HTTPS válido. Preparar actualizaciones necesita también ZIP. El instalador comprueba requisitos antes de instalar hijos. [Instalación y diagnóstico](docs/installation-from-zero.txt).

## Capacidades

- Trece categorías con permiso local, inventario fechado y prioridades Joomla/PHP/actualizaciones.
- Clonado privado entre sitios conectados, perfiles locales con carpeta/DB nuevas, captura cifrada, revisión y creación verificada. [Recorrido](docs/cloning.md).
- Editor de archivos con carpetas propias, consulta/escritura separadas, revisión, copia cifrada y restauración confirmada. [Recorrido](docs/remote-files.md).
- Cambios de versiones, extensiones y ajustes entre inventarios, con detalle Antes/Después y revisión por sitio.
- Directorio de ancho completo, clientes, etiquetas, grupos de servidor, filtros y paginación.
- Permisos Joomla por sitio, búsqueda de extensiones entre sitios y registro de actividad.
- Acceso temporal al administrador con cuenta local autorizada, pase de un uso, MFA nativo y revocación específica de su sesión. [Preparación](docs/administrator-access.md).
- Actividad administrativa opcional: eventos/datos consentidos por cada sitio, historial, recogida recurrente y alertas sin duplicados.
- API de gestión con claves propias, scopes/sitios/caducidad, lectura y planes confirmados sobre la cola nativa. [Contrato y OpenAPI](docs/management-api.md).
- Autorización guiada por capacidad; proveedores registrados, integridad, revisión y confirmación de actualizaciones.
- Selección de varias ofertas/sitios, preparación por turnos y aprobación de planes exactos con piloto. Las extensiones del propio Central usan cola privada y CLI independiente.
- Preparación y cola de Joomla, cancelación previa y ejecutor independiente con verificación en otro proceso.
- Instalación/actualización de ZIP aprobados en todos los sitios o una selección: requisitos por destino, piloto y ejecutor CLI.
- Políticas recurrentes de versiones futuras: permiso independiente, extensiones elegidas, parches/menores, ventanas locales con caducidad, copia y páginas obligatorias. [Recorrido](docs/automatic-updates.md).
- Copia previa o requisito de copia reciente y páginas posteriores en Paquetes, ofertas y Joomla core gestionados por Nicode; aprobación ligada al plan y a la política.
- Integración de Akeeba Backup Professional 10.5+ con cuenta API restringida, perfiles locales, copias recurrentes y avisos de atraso.
- Sonda pública HTTP/TLS/tiempos, cobertura, incidentes, silencios, SMTP y webhooks firmados.
- Lighthouse/PageSpeed, CrUX actual e histórico, WebPageTest y GTmetrix: móvil/escritorio, páginas, selección revisada, programación, alertas, historial, importación JSON y exportaciones. [Uso y requisitos](docs/web-quality.md).
- Opciones operativas permitidas localmente, cachés, trabajos, lotes y programación.
- Activar, desactivar y desinstalar extensiones elegidas en varios sitios, con permiso local independiente, revisión, protecciones y CLI. [Recorrido y alcance](docs/extension-lifecycle.md).
- Informes PDF/HTML/CSV por sitio o cartera, diseñador por bloques con marca del cliente y envíos programados con diseño aprobado.
- Consulta exacta de avisos Joomla en OSV con consentimiento y cobertura limitada.
- Feeds Joomla con integridad y canales independientes por paquete; observador de Central para otro servidor.

Inventario no acredita disponibilidad pública. Tiempo HTTP no mide renderizado. Una copia no acredita una restauración. Un resultado vacío de OSV no certifica seguridad. La integración comercial de copias se ha ensayado con proveedor simulado; faltan runtime real, destino externo y restauración funcional.

Las escrituras exigen permisos locales y de Central, precondiciones y confirmación. Un resultado incierto conserva sus diarios y no habilita repetir efectos a ciegas. La distribución también admite el propio Central y usa el instalador nativo desde CLI. Los ZIP de terceros deben proceder del fabricante, tener requisitos comprobados y cumplir su licencia.

[Guía de operación](docs/operational-guide.md) · [Documentación vigente](docs/README.md) · [Seguridad](docs/security.md) · [Criterios de beta y estable](docs/product-roadmap.md).

## Desarrollar

Leer [AGENTS.md](AGENTS.md), [contexto vigente](docs/development-context.txt) y [pruebas](docs/testing.txt). Construir con `python tools/build.py`; `VERSION` determina la versión. Los feeds se generan después con `python tools/build_updates.py`, usando los hashes reales de los paquetes. Los ZIP son reproducibles entre LF/CRLF.

Solo instalaciones desechables para fixtures de escritura. Nunca versionar credenciales, inventarios, dumps ni entornos generados. No presentar resultados históricos como verificación del código actual.

La [normativa transversal Nicode Studio](docs/nicode-studio/NICODE-STUDIO-NORMA.md) conserva su [entrega portátil 1.0.0](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/nicode-studio-normativa-v1.0.0): es documentación independiente, no una dependencia instalable en Joomla.

Seguridad de archivos y extensiones: comprobaciones recurrentes, referencias legítimas revisadas, archivos añadidos y terceros, indicadores estáticos y ClamAV opcional, alertas y feed oficial VEL. [Preparación, permisos y cobertura](docs/security-monitoring.md).

Integridad del núcleo desde Central: referencia oficial SHA-256 de la versión exacta, lectura CLI por lotes y permiso independiente en Conector. [Uso, cobertura y límites](docs/core-integrity.md).

La [integración MCP](docs/mcp.md) usa un puente local stdio con el SDK oficial y la API acotada de Central. Lectura por defecto; mantenimiento con habilitación y revisión separadas.

Los ZIP del catálogo pasan por [análisis estático y aprobación separada](docs/package-code-review.md) antes de elegir destinos. La cobertura incompleta o una firma crítica bloquean la distribución.

La [gestión de usuarios frontend](docs/remote-users.md) permite consulta y cambios autorizados por cada Conector, con credenciales distintas, revisión y ejecución CLI verificada. Las cuentas privilegiadas permanecen protegidas.
