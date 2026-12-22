# Comparativa de gestión Joomla y pendientes de Nicode

**Nicode Web Monitor 1.2.0-dev.21 · desarrollo previo a beta · estado propio: 22/12/2026; revisión general de fuentes: 13/12/2026; Watchful Free/Premium, planes de mySites.guru y descarga de YourSites consultados de nuevo: 22/12/2026.**

Comparación con las funciones publicadas por sus fabricantes. No hemos contratado
ni ensayado estos servicios. En Nicode se distingue código implementado de validación
externa pendiente: [evidencia vigente](verification.txt). No se asigna un porcentaje
de paridad ni se deduce seguridad o fiabilidad a partir del número de funciones.

## Capacidades que ya tiene Nicode

La comparación debe incluir la base implementada y las diferencias pendientes.
Una selección de carencias no representa por sí sola el estado del producto.
**Sí** significa que existe la capacidad con el alcance indicado; la columna de
validación distingue pruebas locales, proveedor simulado y ensayos externos
pendientes. No convertir una validación pendiente en «No implementado», ni
presentar «Sí» como garantía de madurez o compatibilidad universal.

| Capacidad de Nicode dev.21 | Implementación | Alcance y validación |
| --- | --- | --- |
| Central autoalojado y conexión guiada | Sí | Dos paquetes independientes; URL/código temporal, sin copiar secretos. Alta y revocación ensayadas en Joomla real. |
| Supervisar el mismo Joomla que aloja Central | Sí | Ambos paquetes coexisten; inventario en proceso y mantenimiento local autorizado. Ensayos de self-monitoring y ciclo de paquetes. |
| Inventario con consentimiento por categoría | Sí | Trece categorías, incluidas Joomla, PHP, DB, extensiones y configuración; denegación local y purga al recibirla. Usuarios/contenidos solo agregados. |
| Resumen de salud y versiones | Sí | Semáforos de Joomla/PHP, soporte, actualizaciones, señales de configuración y almacenamiento; fechas, cobertura y desconocidos explícitos. No es un escaneo de malware. |
| Organización y búsqueda de la cartera | Sí | Clientes, etiquetas, grupos de servidor, filtros/ordenación/paginación y búsqueda de extensiones entre sitios autorizados. Falta carga real grande. |
| Permisos de equipo y acceso por sitio | Sí | ACL Joomla en servidor y dieciocho ámbitos de credenciales separados, autorización/renovación/revocación guiadas. El acceso temporal con MFA tiene otro permiso propio. |
| Historial de cambios entre inventarios | Sí | Diferencias Antes/Después, revisión exacta y categorías revocadas purgadas. No genera avisos de archivos ni identifica autores remotos. |
| Actualizar extensiones desde Central | Sí | Ofertas de proveedores registrados, selección de varias extensiones/sitios, preparación por turnos, aprobación de planes exactos y piloto. El propio Central usa cola/CLI. Pendientes ensayos comerciales y de hosting. |
| Actualizar Joomla desde Central | Parcial | Preparar/encolar, ejecutor CLI, cancelación y verificación independiente ensayados con XML y ZIP oficial fijado. Falta leer los proveedores TUF que registran los Joomla actuales; las pruebas de instalación no acreditan ese recorrido de ofertas. Requiere cron del sitio. |
| Instalar/actualizar ZIP en todos o determinados sitios | Sí | Selección fija, requisitos por destino, piloto y continuación confirmada; instalador/CLI reales ensayados. No es un catálogo universal de proveedores. |
| Protecciones de las actualizaciones | Sí | Requisitos Joomla/PHP/DB, integridad, dependencias/conflictos declarados, política de copia previa y páginas posteriores en paquetes, ofertas, Joomla y ciclo remoto. Akeeba Pro real pendiente; HTTP/texto no prueba negocio. |
| Cola y programación de operaciones aprobadas | Sí | Lotes, pausa/cancelación previa, revalidación de autoridad, exclusión por servidor e incertidumbre sin repetición automática. No autoriza futuras versiones por política. |
| Políticas recurrentes de versiones futuras | Sí | Permiso y credencial independientes; subconjunto de extensiones, parches/menores estables, ventanas locales con zona/caducidad, una extensión por periodo, copia y páginas obligatorias. Instalador/CLI/HTTPS locales reales; validación comercial/hosting pendiente. |
| Activar, desactivar y desinstalar extensiones | Sí | Permiso/credencial local independientes, selección entre sitios, planes exactos, propiedad de paquetes, dependencias declaradas y verificación CLI. Un objetivo principal por sitio/lote, hasta veinte sitios; núcleo/acceso/propio producto excluidos. Contrato y límites en extension-lifecycle.md. |
| Integridad de archivos del núcleo | Sí | Referencia oficial de la versión exacta, SHA-256, lectura CLI por lotes y permiso propio; diferencias, cobertura, revocación y fecha. Su permiso se limita al núcleo. Seguridad añade terceros/añadidos y malware con otro permiso. Ensayo oficial real y UI/HTTPS documentados. |
| Cachés y configuración operativa remotas | Sí | Limpiar cachés y cambiar opciones permitidas localmente, con revisión concurrente y confirmación. Sin edición libre de configuración. |
| Disponibilidad, TLS y tiempo de respuesta | Sí | Sonda pública separada de inventario, consentimiento, umbrales, cobertura y caducidad de certificado. TLS real local ensayado; no mide Lighthouse/Core Web Vitals. |
| Calidad web: Lighthouse y equivalentes | Sí | Cuatro categorías de Lighthouse, móvil/escritorio, PSI, CrUX actual e histórico, WebPageTest y GTmetrix; permisos independientes, claves cifradas, cola CLI sin repetir POST incierto, páginas, programación, alertas, comparaciones y JSON/CSV/HTML/PDF. Lighthouse real ensayado; APIs comerciales y CrUX con respuestas controladas, cuentas reales pendientes. [Contrato y límites](web-quality.md). |
| Incidentes y canales de aviso | Sí | Apertura/recuperación, silencios, SMTP TLS y webhooks firmados. Entrega reservada sin repetir resultados inciertos; recepción externa pendiente. |
| Copias de proveedor y planes recurrentes | Sí, integración implementada | Perfiles locales aprobados, pasos, múltiples perfiles, programación, pausa y atraso. Cuenta/ACL Joomla reales y proveedor simulado; Akeeba Pro real y copia externa pendientes. |
| Informes y exportaciones | Sí | PDF/HTML/CSV, diseñador por bloques con marca/logotipo, plantillas privadas y programación con snapshot. SMTP nativo TLS ensayado contra receptor local; recepción en el proveedor externo del usuario pendiente. |
| Seguridad recurrente de archivos y terceros | Sí | Lectura CLI, referencia legítima revisada, añadidos/terceros, alertas separadas, ClamAV opcional y VEL oficial. Antivirus depende del alojamiento y de sus firmas; el feed no cubre todas las extensiones. [Contrato y evidencia](security-monitoring.md). |
| Acceso temporal al administrador con MFA | Sí | Cuenta local existente no-superusuario, MFA nativo obligatorio, pase de un uso, duración acotada y revocación de su sesión. No es federación OIDC/SAML. [Contrato y pruebas](administrator-access.md). |
| Actividad administrativa y alertas | Sí | Eventos nativos consentidos, permisos de nombres/origen, historial paginado, límites/huecos y avisos sin duplicados. No es auditoría completa ni autoría de archivos. [Contrato](administrator-access.md). |
| API pública de gestión | Sí | Credenciales propias, scopes/sitios/caducidad, lectura y operaciones fijadas sobre Jobs; preparación, confirmación exacta e idempotencia. No expone toda la administración de Joomla. [Contrato](management-api.md). |
| Integración MCP | Sí | SDK oficial, stdio local y lectura por defecto; planes/confirmación separada con scopes y revisión nativa. Contratos y protocolos oficiales probados; cada cliente debe exigir aprobación. [Contrato](mcp.md). |
| Clonado privado | Sí | Origen/receptor independientes, perfiles locales con DB/carpeta nuevas, dos revisiones, captura cifrada, cron/verificación y recuperación. Mismo Joomla y HTTPS/sin JS ensayados. [Contrato](cloning.md). |
| Archivos y editor remoto | Sí | Carpetas propias elegidas localmente; lectura/escritura separadas, revisión, copia cifrada, CLI/verificación y restauración exacta. Excluye núcleo/configuración, enlaces y binarios; PHP necesita inclusión local. [Contrato](remote-files.md). |
| Usuarios de los sitios | Sí | Consulta y CRUD frontend por grupos/datos/acciones locales; credenciales de lectura y gestión, revisión exacta, CLI y verificación, sesiones y recuperación sin replay. No administra cuentas privilegiadas ni contraseñas conocidas. [Contrato](remote-users.md). |
| Análisis estático de ZIP antes de distribuir | Sí | Motor propio sin ejecución, señales PHP/JS/SQL, revisión paginada, cobertura, bloqueo crítico/incompleto y aprobación root de bytes exactos. No equivale a PHPStan ni a ausencia de malware. [Contrato](package-code-review.md). |
| Consulta de avisos de seguridad de Joomla | Sí, alcance limitado | OSV por versión exacta con consentimiento. No cubre un feed completo de vulnerabilidades de extensiones. |
| Supervisión del programador de Central | Sí, herramienta implementada | Credencial de lectura y script de observador externo; falta despliegue/recepción real desde otra máquina. |
| Interfaz administrator y distribución del producto | Sí | Ancho disponible, toolbar Joomla, navegación por niveles, barra Studio, móvil, dos paquetes y feeds propios. Pruebas Atum con/sin JS y ZIP reproducibles; accesibilidad completa y matriz de hosting pendientes. |

El detalle operativo está en [la guía de uso](operational-guide.md); los resultados
ejecutados y sus límites, en [verificación](verification.txt). La recuperación
nativa en un clon aislado y el clonado privado desde las pantallas del producto
están ensayados. El segundo tiene [contrato propio](cloning.md); no publica ni
sobrescribe una web y no acredita restauración comercial de Akeeba.

## Productos, gratuidad y estado

| Producto | Gratuito | Pago / modelo | Estado que importa al comparar |
| --- | --- | --- | --- |
| Nicode Web Monitor | Código GPL; Central autoalojado en Joomla | Hosting y proveedores comerciales pueden tener coste | Prebeta; Central y Conector admiten Joomla 5.4 y 6, PHP 8.3+. |
| mySites.guru | Auditoría inicial y prueba temporal anunciada; no consta plan permanente de gestión gratis | Servicio alojado, suscripción con todas sus herramientas | [Funciones y prueba](https://mysites.guru/features/) y [planes](https://mysites.guru/pricing/). |
| Watchful | Plan Free permanente | Premium añade automatización, monitorización y otras herramientas | [Comparación oficial Free/Premium](https://watchful.net/pricing/). |
| YourSites | No consta plan gratuito permanente equivalente | Componente de Joomla bajo suscripción | [Planes](https://www.yoursites.net/pricing), [funciones](https://www.yoursites.net/features) y [compatibilidad declarada](https://www.yoursites.net/downloads/download-yoursites). |
| Panopticon | Aplicación PHP libre autoalojada; integraciones comerciales separadas | No es un componente de Joomla | **Fin de vida anunciado el 08/12/2026 y repositorio archivado.** Referencia funcional, no alternativa mantenida acreditada. [Aviso del fabricante](https://www.akeeba.com/news/1792-software-discontinuation-notices-december-2026.html), [repositorio](https://github.com/getpanopticon/panopticon). |

## Comparativa funcional

**Sí** significa implementado en Nicode o declarado por el fabricante; no prueba
igual alcance o madurez. Las capacidades de Nicode y su validación se desglosan
arriba. **Parcial** indica límites de alcance, no la mera falta de un ensayo externo.
**NC** significa no confirmado en las fuentes consultadas, no que la función no exista.
Las columnas de terceros enlazan sus fuentes; no se presupone que una prestación
publicitada para WordPress también esté disponible para Joomla.

| Función | Nicode dev.21 | [Watchful Free](https://watchful.net/pricing/) | [Watchful Premium](https://watchful.net/pricing/) | [mySites.guru pago](https://mysites.guru/features/) | [YourSites pago](https://www.yoursites.net/features) |
| --- | --- | --- | --- | --- | --- |
| Consultar versiones y actualizar extensiones | Sí, guiadas | Sí | Sí | Sí | Sí |
| Actualizar Joomla core desde Central | Parcial: ofertas TUF pendientes; XML/ZIP fijado ensayados | Sí | Sí | Sí | Sí |
| Instalar/actualizar ZIP en sitios seleccionados | Sí, con piloto | Sí | Sí | Sí | Sí |
| Actualizaciones automáticas de extensiones por política | Sí | No | Sí | Sí | NC: sí programa consultas |
| Actualizaciones automáticas de Joomla core desde Central | No | No | Sí | No: delega en la automatización nativa de Joomla | NC |
| Copias programadas y detección de atraso | Sí; Akeeba Pro real pendiente | Sí | Sí | Sí | Sí, Akeeba Pro |
| Múltiples perfiles de copia programados | Sí; proveedor real pendiente | No | Sí | NC | NC |
| Disponibilidad pública y caducidad TLS | Sí | No | Sí | Sí | Sí |
| Páginas después de actualizar | Sí: HTTP/texto tras mantenimiento Nicode | NC | No en Auto Updater | NC para equivalente exacto | Sí: site-up HTTP |
| Integridad de archivos oficiales de Joomla | Sí | NC | NC | Sí | NC |
| Malware y archivos añadidos / terceros | Sí: indicadores + ClamAV opcional; sin auditoría de intrusión | Básico y bajo demanda | Automatizado | Sí | NC |
| Feed de vulnerabilidades de extensiones | Sí: VEL oficial, identidad/rango y desconocidos explícitos | No | Sí | Sí | NC |
| Lighthouse | Sí | No | Sí | Sí | NC |
| Diseñador PDF con marca del cliente | Sí, por bloques y con PDF de servidor | Sí | Sí | Marca sí; PDF NC | NC |
| Envío programado de informes | Sí, pendiente recepción externa | No | Sí | NC para programación equivalente | NC |
| Datos Google Analytics 4 en informes | No | Sí | Sí | NC | NC |
| Acceso directo al administrador / SSO | Sí: temporal y con MFA nativo; no federación | No | Sí | Sí | Sí |
| API pública de gestión | Sí: recursos y cola autorizada v1 | No | Sí | Sí | NC |
| Activar/desactivar plugins desde Central | Sí | No | Sí | NC | NC |
| Desinstalar extensiones en varios sitios | Sí | NC | NC | NC | Sí |
| Central como componente dentro de Joomla | Sí | No, servicio alojado | No, servicio alojado | No, servicio alojado | Sí |
| Gestionar Joomla y WordPress | Solo Joomla 5.4/6 | Ambos | Ambos | Ambos | Ambos; también ClassicPress |
| Alertas de cambios de archivos y accesos administrativos | Sí: archivos y eventos administrativos consentidos | NC para equivalente exacto | NC para equivalente exacto | Sí | NC |
| Buscar/gestionar usuarios de los sitios | Sí: cuentas frontend autorizadas; administradores protegidos | NC | NC | Sí | NC |
| Analizar código de un ZIP antes de instalar | Sí: motor léxico propio, cobertura y revisión; no PHPStan/PHPCS | NC | NC | Sí, Preflight | NC |
| Editor remoto de archivos | Sí: texto de carpetas locales autorizadas, revisión, copia y restauración | NC | NC | Sí | NC |
| Clonar sitios como función del producto | Sí: copia privada independiente desde UI, CLI y transferencia cifrada | NC | NC | NC | Sí, clonado documentado |
| Clientes Joomla con PostgreSQL | No; MySQL/MariaDB | NC | NC | NC | NC: no corroborado en la consulta actual |
| Integración MCP | Sí: puente local stdio con API acotada | NC | NC | Beta documentada | NC |

Precisiones que cambian la lectura:

- **Actualizaciones:** en Nicode hay revisión y confirmación de planes concretos;
  programar un plan no habilita automáticamente versiones futuras. Los ZIP aprobados
  admiten distribución por lotes, además de seleccionar hasta cien ofertas y
  planes exactos por destino. La política recurrente tiene consentimiento
  independiente: parches/menores, extensiones elegidas, copia/páginas y CLI local.
  Una ventana procesa una extensión por sitio; no automatiza core ni versiones mayores. Proveedores sin integridad, licencias inaccesibles
  o dependencias desconocidas siguen bloqueados. [Contrato actual](update-planning.md).
- **Páginas posteriores:** el [changelog de YourSites](https://www.yoursites.net/downloads/download-yoursites) documenta comprobación site-up después de actualizaciones y excluye CSS, JavaScript e imágenes. Nicode implementa comprobación HTTP/tiempo/texto después de sus operaciones. Se marca Sí para ese alcance concreto; ninguno de esos datos acredita pruebas de negocio o renderizado completo.
- **Protecciones:** las políticas de copia previa y páginas posteriores de Nicode
  se aplican a **Paquetes, ofertas y core gestionados por Nicode**. Las herramientas
  nativas abiertas fuera del componente no quedan interceptadas. El HTTP/texto
  estático no prueba renderizado ni negocio.
- **Watchful:** su [Auto Updater](https://watchful.net/docs/configure-automatic-updates/)
  admite automatización del núcleo y de extensiones. Nicode automatiza extensiones;
  el núcleo conserva revisión y confirmación de cada versión, por lo que esa
  diferencia figura como No en una fila separada. Watchful declara que no comprueba
  apariencia/funcionalidad después de actualizar. Esto no
  acredita superioridad global de Nicode. El [gestor de licencias Premium](https://watchful.net/watchful-features/premium-plugin-updates/)
  se anuncia para WordPress; no se generaliza a extensiones Joomla.
- **mySites.guru:** las [políticas automáticas por extensión](https://mysites.guru/blog/automatic-updates-for-any-joomla-extension/)
  y los [informes con marca](https://mysites.guru/blog/create-custom-client-white-label-reports-for-your-joomla-and-wordpress-sites/)
  están documentados. Su auditoría gratuita no desbloquea gratis todas las columnas
  de pago de forma permanente; la página de funciones anuncia además una prueba
  temporal. No se ha verificado una equivalencia exacta de cada control de Nicode.
  También documenta [gestión de usuarios](https://mysites.guru/blog/manage-users-across-every-joomla-and-wordpress-site/),
  [alertas de archivos/accesos](https://mysites.guru/blog/get-real-time-alerting-of-modified-files-admin-logins-and-much-more-with-mysites-guru/),
  [editor de archivos](https://mysites.guru/blog/web-file-manager-for-joomla-and-wordpress/)
  y [MCP en beta/API](https://mysites.guru/blog/manage-every-site-from-claude-desktop/).
  [Preflight](https://mysites.guru/preflight/) añade comprobadores de código y
  análisis estático al ZIP para suscriptores y usuarios de prueba; inspeccionar
  estructura/manifiestos y requisitos y el nuevo motor léxico propio de Nicode
  no acreditan equivalencia con todos los comprobadores de Preflight.
  Sus informes con marca no se contabilizan como PDF de servidor sin confirmación.
  Su [guía de actualizaciones](https://mysites.guru/blog/how-to-mass-upgrade-joomla-and-wordpress-sites-from-one-dashboard/)
  distingue la automatización propia de extensiones de la automatización nativa
  de Joomla core: indica que su automatización de extensiones no modifica el núcleo.
- **YourSites:** sus páginas declaran copias previas y comprobación posterior, así
  que esas funciones tampoco son exclusivas nuestras. Su [descarga vigente](https://www.yoursites.net/downloads/download-yoursites)
  declara Central compatible con Joomla 4.4/5/6 y clientes de varias ramas anteriores;
  las ramas anteriores a 5.4 siguen fuera del alcance de Nicode.
  El mismo changelog documenta clonado. La página recibida en la consulta del
  22/12/2026 no contiene la versión 1.75.0 ni una declaración de PostgreSQL;
  se retira esa atribución anterior y se marca NC. La ausencia de confirmación
  no significa que el producto carezca de la función.
- **Panopticon:** sus [publicaciones archivadas](https://github.com/getpanopticon/panopticon/releases)
  acreditan instalación masiva, integridad de core y API/MCP. Se conserva ese benchmark
  sin presentarlo como producto con soporte activo después del anuncio de fin de vida.

## Qué aporta Nicode y qué no es exclusivo

Tenemos trece categorías elegidas localmente, dieciocho ámbitos de credenciales separados,
ACL por sitio, piloto ligado al plan, requisitos e integridad antes de efectos,
reconciliación duradera de incertidumbre y revisión exacta de cambios con purga al
recibir categorías denegadas. Son decisiones verificables de nuestro diseño.

No se ha acreditado que los demás carezcan de controles equivalentes ni que Nicode
sea más seguro. Autoalojarse y ejecutar Central dentro de Joomla tampoco son
exclusivos: YourSites comparte ese modelo. El historial de cambios de inventario
no equivale a alertas de cambios de archivos, auditoría de autores o malware.

## Qué queda, por prioridad

**Primero, ofertas oficiales de Joomla:** implementar el proveedor TUF. En los
laboratorios actuales5.4/6 la fuente registrada es de tipo `tuf`, que el lector
actual omite. Es un hueco de implementación, distinto de haber probado el instalador.
Debe usar la verificación nativa, mantener la raíz de confianza y el transporte
HTTPS validado/fijado; no sustituir firmas por un checksum del mismo endpoint.

1. **Cerrar recuperación real y calidad operativa:** Akeeba Pro real, copia externa,
   restauración del archivo comercial, recepción SMTP/webhook y observador externo;
   hosting/cron, carga y revisión independiente de seguridad. Son condiciones de
   cierre, aunque la integración ya tenga código y fixtures.
2. **Validación comercial del ciclo de extensiones:** implementado con permiso independiente, revisión,
   propietarios, dependencias declaradas, CLI y recuperación. Quedan ensayos de
   scripts comerciales y de hosting; no declarar detección universal de dependencias.
3. **Seguridad de archivos y avisos:** implementada con referencias locales revisadas, recurrencia, añadidos/terceros, indicadores, ClamAV opcional y VEL. Completar hosting/carga y la revisión independiente; respetar los límites del motor y del feed.
4. **Producto para agencias:** API v1 y acceso temporal con MFA implementados. Lighthouse y los conectores de calidad ya están implementados; faltan cuentas externas reales y carga prolongada. El diseñador de
   informes PDF/HTML/CSV con marca del cliente está implementado.
5. **Cobertura soportada:** Joomla 5.4 y 6 ya tienen ensayos nativos y de interfaz.
   Ampliar Linux, motores/versiones de DB, cron y hosting. El salto de 5 a 6
   permanece bloqueado; no prometer compatibilidad universal ni con ramas abandonadas.
6. **Informes con analítica:** Google Analytics 4 está anunciado tanto en Watchful
   Free como Premium y no está integrado en Nicode. Es un hueco de implementación,
   distinto de las pruebas comerciales pendientes y de Lighthouse/CrUX.
7. **Automatización de Joomla core:** no está implementada en Nicode. Actualizar
   una versión exacta con confirmación no autoriza automáticamente versiones futuras.
   Requiere consentimiento local específico, reglas y recuperación propias antes
   de ampliar la política de extensiones.

## Separar implementación de validación

Hay trabajo de código pendiente que se puede continuar sin una licencia comercial:
las capacidades adicionales acordadas; API v1 ya implementada. Seguridad de archivos/terceros, recurrencia, malware y VEL están implementadas dentro de su contrato. No presentar todo
el retraso como dependencia de Akeeba, hosting o auditoría externa.

La recuperación nativa de Joomla se ha demostrado localmente; su evidencia
histórica permanece en Git y no se atribuye como prueba nueva de esta revisión. Continúa
pendiente validar Akeeba Pro real, su archivo en destino externo y restauración;
la entrega externa de avisos, hosting, carga y revisión independiente son pruebas
distintas de implementar funciones. No son un porcentaje de avance.

El [clonado privado](cloning.md) está implementado y ensayado; no está pendiente de desarrollo. PostgreSQL sigue fuera del soporte actual. El [editor de archivos](remote-files.md) está implementado con permisos, revisión y recuperación propios. MCP tiene un [puente propio](mcp.md) y el ZIP ya incorpora
[análisis estático propio](package-code-review.md). Para adoptarlas hacen falta contratos y consentimientos
propios al ampliar su alcance: los datos agregados de usuarios, el inventario o el permiso de actualizar
no autorizan por sí solos a editar cuentas, archivos o exponer otra API. Extender
compatibilidad a otro CMS o motor de DB exige una decisión explícita de alcance.

No están cerradas la paridad comercial ni las condiciones de beta/estable.
[Hoja de cierre](product-roadmap.md), [protecciones](deployment-protection.md),
[cambios de inventario](inventory-changes.md) y [evidencia actual](verification.txt).

Los [lotes de ofertas](update-campaigns.md) y las [políticas recurrentes](automatic-updates.md)
son recorridos distintos implementados. Preparar un lote no concede autoridad futura.
La automatización requiere consentimiento local específico y aprobación de Central;
ninguna de ellas declara compatibilidad universal ni paridad comercial cerrada.

La comparación de integridad con mySites.guru se apoya en su [guía de archivos originales](https://mysites.guru/blog/how-to-fix-a-hacked-joomla-or-wordpress-site-with-mysites-guru/) y [archivos ausentes](https://mysites.guru/tools/file-information/), contrastadas el 15/12/2026. Sus otras capacidades conservan la fecha de revisión general indicada.

## Calidad web incorporada

El «Sí» de Lighthouse incluye rendimiento, accesibilidad, buenas prácticas y SEO,
con móvil/escritorio, páginas, informes por categoría, historial, comparaciones
compatibles, programación, alertas y exportación. CrUX añade datos reales p75 y
ventanas históricas; WebPageTest y GTmetrix tienen adaptadores de API y perfiles
de la cuenta. Las fuentes permanecen separadas: estructura GTmetrix no se presenta
como buenas prácticas, TBT no es INP y origen CrUX no sustituye una URL sin muestra.

No se ha contratado ni ensayado la facturación de cuentas externas. Es una
condición de validación explícita, no una función ausente. El rechazo 429 de PSI
anónimo tampoco se cuenta como análisis correcto. No se atribuye a los competidores
una integración CrUX/WPT/GTmetrix equivalente sin documentación que lo confirme.
