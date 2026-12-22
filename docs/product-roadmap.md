# Cierre de producto — Nicode Web Monitor

**1.2.0-dev.21 · desarrollo previo a beta · 22 de diciembre de 2026.** El encargo abarca todos los bloques. Una implementación no convierte por sí sola el producto en una versión final ni acredita una auditoría independiente.

| Bloque | Implementado en esta línea | Condición de cierre pendiente |
| --- | --- | --- |
| Actualizaciones | Autorización guiada por capacidad; proveedores registrados, colecciones, descarga, checksums y requisitos; revisión ligada al permiso; paquetes simples/compuestos; selección de varias ofertas/sitios, preparación por turnos, aprobación exacta y piloto; cola local de extensiones y Joomla con ejecutor independiente. | Ensayos de proveedores comerciales/licencias y matriz real de hosting. Las dependencias desconocidas y proveedores sin integridad quedan bloqueados. Las ofertas del propio Central también utilizan cola/CLI, con cancelación local incluso tras revocar el permiso del Central. |
| Políticas recurrentes | Credencial y consentimiento local independientes, ventanas con zona/caducidad, extensiones elegidas y parches/menores estables, una extensión por periodo, copia/páginas obligatorias y parada ante incertidumbre; control offline por CLI sin sobrescribir configuración concurrente. | Ensayos comerciales, matriz real de cron/hosting y carga prolongada. La regla no autoriza versiones mayores, desarrollo ni core; las sustituciones de identidad requieren nueva autorización. |
| Distribución a la cartera | ZIP aprobado por root, permiso separado, todos o determinados sitios, requisitos por destino, dependencias/conflictos, piloto y CLI; verificación fresca y cancelación previa; copia reciente/específica y páginas HTTP/texto posteriores por sitio. | Ensayos comerciales de paquetes/scripts, matriz de hosting y carga real. La recuperación y revisión funcional siguen siendo precondiciones del operador. Falta validar la copia previa con Akeeba Pro real y ampliar pruebas de negocio; las comprobaciones HTTP/texto no las sustituyen. |
| Copias y recuperación | Integración Akeeba v3 con cuenta API restringida y perfiles aprobados; copias recurrentes por perfil, aviso de atraso y cola sin solapar inciertos; destino/conservación delegados en el perfil; captura nativa experimental y recuperación aislada de Joomla demostrada localmente. | Akeeba Professional real, destino externo y restauración de su archivo; más casos funcionales de recuperación. La cuenta usa ACL Joomla reales y el protocolo se prueba con proveedor simulado; no se atribuye la recuperación nativa al producto comercial. |
| Disponibilidad y avisos | Sonda pública separada y consentida, HTTP/TLS/tiempos, cobertura y huecos desconocidos, umbrales, incidentes, recuperación, silencios, SMTP y webhooks firmados; observador externo. | Cron, observador en otra máquina y recepción real en buzón/canal externo del propietario. |
| Carteras y equipos | Clientes, etiquetas, grupos de servidor, directorio ordenado/paginado, búsqueda entre sitios, cambios entre inventarios con revisión exacta y ACL nativa por sitio aplicada en servidor. | Ensayos de carga con una cartera grande y revisión de administración delegada con equipos reales. |
| Seguridad operativa | Dieciocho ámbitos de acceso Nicode separados, renovación/revocación guiadas, registro de actividad, incertidumbre duradera y consulta exacta de avisos Joomla en OSV con consentimiento. | Auditoría independiente. VEL para terceros y OSV para núcleo tienen cobertura declarada y limitada; ningún feed acredita ausencia de vulnerabilidades. |
| Informes e integraciones | PDF de servidor, HTML/CSV, diseñador por bloques, marca/logotipo, plantillas privadas, snapshot aprobado por programación, edición/pausa/revisión manual y retirada; SMTP TLS nativo y webhooks HMAC. | SMTP probado con receptor TLS local, PDF recibido y rechazo de CA no fiable. Falta validar la recepción en el proveedor/buzón externo del usuario; eso no sustituye la función ya implementada. |
| Ciclo de extensiones | Activar/desactivar/retirar con permiso local independiente, selección fija entre hasta veinte sitios, un objetivo por sitio/lote, propiedad de paquetes, dependencias declaradas, protecciones, Jobs y CLI/verificación fresca. | Validación comercial/hosting y dependencias no declaradas. No admite núcleo, acceso/autenticación ni retirada de Central/Conector; ver [contrato](extension-lifecycle.md). |
| Seguridad de archivos y extensiones | Referencia local revisada, añadidos/terceros, recurrencia diaria/semanal, indicadores, ClamAV opcional, incidentes y feed oficial VEL con revisión de identidad/versiones. | Matriz real de hosting y ClamAV, carga, auditoría independiente; VEL depende de la cobertura/fecha de su editor. [Contrato](security-monitoring.md). |
| Integridad del núcleo | Referencia oficial exacta, SHA-256, lectura CLI por lotes, permiso propio, cobertura y diferencias; consulta desde Central incluido self-monitoring. | Hosting/carga. El bloque Seguridad amplía esta función con referencia local, recurrencia, terceros/añadidos y malware; conserva consentimiento propio. |
| Mantenimiento ampliado | Cachés y opciones operativas permitidas localmente; revisión de valores y detección de concurrencia; cola, programación, lotes, exclusión por servidor, pausa/cancelación y revalidación de permisos. | Ensayos prolongados y operativa de recuperación con fallos de hosting. No hay consola remota genérica. |
| Calidad web | Lighthouse/PageSpeed, CrUX actual/histórico, WPT/GTmetrix, móvil/escritorio, perfiles, páginas, cola CLI, programación, alertas, historial, importación y documentos propios. Permisos locales y claves cifradas; incertidumbre sin replay. | Lighthouse real y pruebas nativas/UI locales; validar cuentas reales CrUX/WPT/GTmetrix y PSI con cuota propia, así como hosting/carga. No equivale a auditoría manual WCAG, seguridad o pruebas funcionales. |
| Acceso y actividad administrativa | Cuenta local no-superusuario con MFA nativo, pases de un uso, sesión corta, revocación y mismo Joomla; actividad consentida, privacidad, historial, recogida recurrente y avisos. | Ampliar matriz de manejadores de sesión/hosting, eventos nativos y auditoría independiente. No es OIDC/SAML ni auditoría completa. [Contrato](administrator-access.md). |
| Usuarios de los sitios | Consulta y CRUD frontend autorizados localmente, scopes/datos/grupos separados, revisión exacta, CLI y verificación independiente; bloquea cuentas privilegiadas y elimina solo cuentas bloqueadas sin autoría Joomla. | Ampliar hosting/sesiones y plugins de usuarios reales; no es directorio externo ni gestión de superusuarios. [Contrato](remote-users.md). |
| Clonado privado | UI progresiva, permisos/credenciales por rol, perfiles locales con DB/carpeta nuevas, captura cifrada y transferencia directa, revisiones separadas, cron, configuración/acceso propios y verificación independiente; recuperación local, retención y mismo Joomla. | Ampliar Linux/hosting/DB y carga; revisión local de datos/secretos de terceros antes de servir. No sobrescribe ni publica webs. [Contrato](cloning.md). |
| Archivos y editor remoto | Carpetas propias elegidas localmente; lectura/escritura separadas, revisión, copia AEAD, CLI/verificación y restauración exacta. Recuperación local tras retirar Central, incertidumbre sin replay y cron común. | Ampliar Linux/hosting, tipos de sistema de archivos y carga. Texto existente de hasta 128 KiB; núcleo/configuración, enlaces y binarios excluidos. [Contrato](remote-files.md). |
| API de gestión | Claves independientes y caducables, selección fija de sitios/scopes, recursos fechados, planes idempotentes, confirmación exacta, admisión transaccional a Jobs y revocación antes de efectos. | Matriz de proxies/hosting, carga y auditoría independiente; ampliar endpoints solo mediante nuevos contratos. No es administración genérica de Joomla. [Contrato](management-api.md). |
| Análisis de código de paquetes | Motor léxico propio sin ejecutar PHP, señales PHP/JS/SQL, cobertura acotada, ZIP hijos, avisos paginados y aprobación root separada del archivo exacto. | Ampliar corpus/proveedores y revisión independiente; no es PHPStan/PHPCS ni detección universal de malware. [Contrato](package-code-review.md). |
| Integración MCP | Puente local stdio con SDK oficial, URL/clave fijadas por el operador, lectura por defecto, planes/confirmación/cancelación y recuperación de identidades. | Compatibilidad y aprobación en clientes concretos, carga y revisión independiente. No abre un endpoint MCP público. [Contrato](mcp.md). |
| Distribución y calidad | Paquetes independientes, ZIP reproducibles, versión centralizada, feeds Joomla con hashes y canales separados; UI nativa y documentación actualizada. | Matriz real PHP/servidores/DB, accesibilidad y carga ampliadas, congelación de contrato beta y política de soporte definitivo. |

## Diferencias funcionales que siguen abiertas

La lectura de proveedores TUF de Joomla core está pendiente. Las instalaciones
actuales5.4/6 los registran por defecto; el lector actual admite XML. Es prioritario
integrar la verificación nativa y mantener transporte/requisitos antes de dar por
completo el recorrido de ofertas oficiales. Las pruebas reales de instalación
de un ZIP fijado no cubren la obtención de esas ofertas.

La automatización de versiones futuras de Joomla core desde Central no está
implementada; la política recurrente actual solo incluye extensiones. Watchful
documenta ambas. No convertir la confirmación de una versión exacta en autorización
futura: ampliar este alcance requiere consentimiento local, reglas de versión,
copias, exclusión de escritores, recuperación y un contrato propio.

Google Analytics 4 en informes no está implementado. Watchful lo declara en Free
y Premium; ver la [comparativa](competitive-analysis.md). Lighthouse/CrUX no
sustituyen datos de tráfico y conversiones. Su integración necesita selección de
propiedades, consentimiento, credenciales, cuotas y un contrato propio antes de
incorporar esos datos a informes o programaciones.

No está implementada la federación OIDC/SAML. La API v1 de gestión tiene contrato propio de lectura y cola autorizada; ver [API](management-api.md). El acceso temporal al administrador con MFA y la actividad/alertas administrativas ya tienen recorrido propio; ver [contrato](administrator-access.md). Seguridad incluye archivos añadidos/terceros, referencia legítima, alertas recurrentes, indicadores y ClamAV opcional, y el feed oficial VEL; no equivale a auditoría de intrusión, antivirus universal ni cobertura completa de amenazas. No confundir distribución de un ZIP con un catálogo comercial validado ni con compatibilidad universal. [Benchmark de cuatro soluciones](competitive-analysis.md).

El [clonado privado](cloning.md) ya dispone de recorrido de producto, con pruebas de UI, HTTPS y recuperación. El [editor de archivos](remote-files.md) tiene contrato propio de consulta, edición y restauración. MCP tiene ahora un puente local con contrato propio. El inventario
de usuarios sigue siendo agregado; su gestión frontend tiene canal propio. La
recuperación nativa y la copia privada independiente están ensayadas en laboratorio; no acreditan una restauración comercial. PostgreSQL y otros CMS
quedan fuera del soporte actual y requieren definir alcance. No introducir esas
capacidades reutilizando sin más permisos de inventario o mantenimiento.

Los huecos funcionales requieren implementación; no todos dependen de licencias
o validación externa. Los ensayos con Akeeba Pro, entrega externa, hosting, carga y
auditoría independiente son condiciones de calidad separadas.

## Orden de cierre actual

1. Demostrar copia externa/restauración real con Akeeba Pro, entrega de avisos y
   observador externo; completar matriz de hosting/carga y auditoría independiente.
2. Completar ensayos de hosting/carga de Seguridad: reconocimiento legítimo, añadidos/terceros, recurrencia, ClamAV y VEL ya están implementados dentro del contrato de [Seguridad](security-monitoring.md).
3. API v1 con contrato y consentimiento propios, y acceso temporal con MFA, ya implementados. Completar las capacidades adicionales descritas en la comparativa; no ampliar la autoridad de claves existentes. Calidad web está implementada; completar validación real de cuentas CrUX/WPT/GTmetrix, cuotas, hosting y carga.
4. Ampliar Linux, DB, cron y hosting sobre el soporte Joomla 5.4/6 y PHP 8.3+.
   Instalación, UI, actualización real y recuperación de Joomla 5 ya están ensayadas.
5. Implementar la integración Google Analytics 4 con consentimiento e informes propios.

La [comparativa revisada](competitive-analysis.md) separa Free/Premium y prestaciones
no confirmadas. Panopticon queda como referencia funcional archivada: el fabricante
anunció su fin de vida el 8 de diciembre de 2026; no se presenta como alternativa
mantenida. Esto no altera el estado de Akeeba Backup Professional, que es otro producto.

## Qué significa final

Todos los recorridos necesitan pasar interfaz, contrato, ACL/consentimiento, errores y recuperación. Antes de beta final hay que resolver los defectos que aparezcan en los ensayos pendientes; no basta con enumerar funciones. Antes de estable se requieren recuperación demostrada, matriz soportada y revisión independiente de seguridad.

La compatibilidad con versiones anteriores de desarrollo no es requisito. La normativa Nicode Studio conserva su versión documental independiente 1.0.0. [Guía de operación](operational-guide.md), [verificación vigente](verification.txt) y [seguridad](security.md).

Lotes y preparación por turnos siguen su [contrato](update-campaigns.md). Las
[políticas recurrentes](automatic-updates.md) tienen autorización independiente y
recorrido propio. El encargo global continúa abierto; este bloque no lo convierte
en beta final.
