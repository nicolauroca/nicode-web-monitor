# Referencias de mercado y criterio de cobertura

**Nicode Web Monitor 1.2.0-dev.4 · desarrollo previo a beta · consulta: 13/12/2026.** Prestaciones declaradas por sus fabricantes; no hemos contratado ni ensayado estos servicios. La seguridad y la compatibilidad no se acreditan contando funciones.

| Referencia | Oferta gratuita | Oferta de pago / alcance relevante |
| --- | --- | --- |
| mySites.guru | Auditoría inicial gratuita; no equivale a monitorización permanente gratuita | Actualizaciones, instalador masivo, automatización, auditoría de archivos, copias, disponibilidad, equipos, acceso administrativo e informes. [Funciones oficiales](https://mysites.guru/features/) y [oferta](https://mysites.guru/) |
| Watchful | Plan Free permanente: actualizaciones individuales y por lotes, instalación remota, programación de copias, aviso de copias antiguas e informes PDF con marca | Premium añade automatización de actualizaciones, perfiles adicionales de copias, disponibilidad/TLS, informes programados, SSO y API. [Comparación oficial Free/Premium](https://watchful.net/pricing/) |
| Akeeba Panopticon | Aplicación PHP libre y autoalojada; no es un componente Central de Joomla. Actualizaciones manuales/automáticas, equipos e integración de copias; instalación masiva e integridad de core incorporadas en su línea 2 | Las integraciones comerciales, como Akeeba Backup Professional, requieren su propia licencia. [Producto](https://www.akeeba.com/products/panopticon.html), [arquitectura y conectores](https://github.com/akeeba/panopticon), [publicaciones](https://github.com/akeeba/panopticon/releases) |
| YourSites | No consta un plan gratuito permanente equivalente en su catálogo consultado | Componente de Joomla que centraliza sitios: instala/desinstala extensiones por lotes, actualiza core/extensiones, programa copias y comprueba páginas tras actualizar. [Funciones](https://www.yoursites.net/features), [planes](https://www.yoursites.net/pricing), [compatibilidad declarada](https://www.yoursites.net/downloads/download-yoursites) |

El autoalojamiento y una Central dentro de Joomla **no son exclusivos de Nicode**. Panopticon y YourSites deben formar parte del benchmark, además de los dos servicios inicialmente comparados. No confundir la licencia del gestor con las licencias y requisitos de sus proveedores de copias/extensiones.

| Mínimo funcional de gestión de una cartera Joomla | Nicode implementado | Cierre pendiente |
| --- | --- | --- |
| Inventario, versiones y prioridades | Trece categorías consentidas, Joomla/PHP, actualizaciones, configuración/disco, fecha de observación y cambios revisables entre inventarios | Matriz de hosting y observación prolongada; actualmente los paquetes Nicode requieren Joomla 6 |
| Actualizar core y extensiones | Fuentes registradas, checksum/requisitos, revisión y confirmación; cola de Joomla con CLI y verificación fresca | Licencias/proveedores reales y políticas recurrentes de actualización desatendida |
| Instalar/actualizar paquetes en uno, varios o todos | ZIP aprobado por root, selección fija, requisitos por destino, dependencias/conflictos declarados, piloto, CLI, copia previa/requisito de copia reciente y comprobaciones HTTP/texto posteriores vinculadas al plan | Catálogo comercial curado, desinstalación masiva y pruebas funcionales completas de negocio |
| Copias recurrentes y aviso de atraso | Perfil local aprobado, frecuencia, periodos transaccionales, no solapamiento incierto, finalización estable y alerta por todos los perfiles activos | Akeeba Pro real, destino externo y restauración funcional completa; no hay restauración automática |
| Disponibilidad, TLS y avisos | Sonda consentida, tiempos HTTP, cobertura desconocida, incidentes, recuperación, silencios, SMTP y webhooks firmados | Observador en otra máquina y recepción externa prolongada; el tiempo HTTP no es Lighthouse |
| Seguridad y diagnóstico | Seis ámbitos separados, ACL por sitio, revocación, incertidumbre duradera y OSV exacto para Joomla | Escáner profundo de malware/integridad, fuente mantenida de vulnerabilidades de terceros y auditoría independiente |
| Equipos e informes | Clientes/tags/servidores, ACL, búsqueda entre sitios, CSV, HTML imprimible, envíos programados y actividad | Diseñador de informes/white-label completo, PDF de servidor, SSO y API pública de gestión |

Distribuir un ZIP no demuestra que todos sus scripts sean compatibles. Requisitos ausentes, desconocidos o contradictorios bloquean; se exige evidencia del fabricante y prueba funcional del piloto. No desactivar TLS, firewall ni controles del hosting para imitar una función de otro producto.

Esta entrega añade seguimiento de cambios entre inventarios, con revisión por sitio y purga al recibir permisos revocados. Conserva las políticas de copia previa y páginas posteriores que detienen lotes. **No acredita paridad completa con las versiones comerciales ni cierra los pendientes de la tabla.** [Guía de distribución](package-distribution.md), [criterios de beta](product-roadmap.md) y [evidencia actual](verification.txt).
