# Comparativa de gestión Joomla y pendientes de Nicode

**Nicode Web Monitor 1.2.0-dev.5 · desarrollo previo a beta · revisión: 13/12/2026.**

Comparación con las funciones publicadas por sus fabricantes. No hemos contratado
ni ensayado estos servicios. En Nicode se distingue código implementado de validación
externa pendiente: [evidencia vigente](verification.txt). No se asigna un porcentaje
de paridad ni se deduce seguridad o fiabilidad a partir del número de funciones.

## Productos, gratuidad y estado

| Producto | Gratuito | Pago / modelo | Estado que importa al comparar |
| --- | --- | --- | --- |
| Nicode Web Monitor | Código GPL; Central autoalojado en Joomla | Hosting y proveedores comerciales pueden tener coste | Prebeta; Central y Conector requieren Joomla 6. |
| mySites.guru | Una auditoría inicial; no es un plan permanente de gestión gratis | Servicio alojado, suscripción con todas sus herramientas | [Funciones](https://mysites.guru/features/) y [planes](https://mysites.guru/pricing/). |
| Watchful | Plan Free permanente | Premium añade automatización, monitorización y otras herramientas | [Comparación oficial Free/Premium](https://watchful.net/pricing/). |
| YourSites | No consta plan gratuito permanente equivalente | Componente de Joomla bajo suscripción | [Planes](https://www.yoursites.net/pricing), [funciones](https://www.yoursites.net/features) y [compatibilidad declarada](https://www.yoursites.net/downloads/download-yoursites). |
| Panopticon | Aplicación PHP libre autoalojada; integraciones comerciales separadas | No es un componente de Joomla | **Fin de vida anunciado el 08/12/2026 y repositorio archivado.** Referencia funcional, no alternativa mantenida acreditada. [Aviso del fabricante](https://www.akeeba.com/news/1792-software-discontinuation-notices-december-2026.html), [repositorio](https://github.com/getpanopticon/panopticon). |

## Comparativa funcional

**Sí** significa implementado en Nicode o declarado por el fabricante; no prueba
igual alcance o madurez. **Parcial** indica límites que se explican debajo.
**NC** significa no confirmado en las fuentes consultadas, no que la función no exista.
Las columnas de terceros enlazan sus fuentes; no se presupone que una prestación
publicitada para WordPress también esté disponible para Joomla.

| Función | Nicode dev.5 | [Watchful Free](https://watchful.net/pricing/) | [Watchful Premium](https://watchful.net/pricing/) | [mySites.guru pago](https://mysites.guru/features/) | [YourSites pago](https://www.yoursites.net/features) |
| --- | --- | --- | --- | --- | --- |
| Consultar versiones y gestionar actualizaciones | Sí, guiadas | Sí | Sí | Sí | Sí |
| Instalar/actualizar ZIP en sitios seleccionados | Sí, con piloto | Sí | Sí | Sí | Sí |
| Futuras actualizaciones desatendidas por política | No | No | Sí | Sí | NC: sí programa consultas |
| Copias programadas y detección de atraso | Parcial: proveedor simulado | Sí | Sí | Sí | Sí, Akeeba Pro |
| Múltiples perfiles de copia programados | Implementado; falta proveedor real | No | Sí | NC | NC |
| Disponibilidad pública y caducidad TLS | Sí | No | Sí | Sí | Sí |
| Páginas después de actualizar | Parcial: tres flujos, HTTP/texto | NC | No en Auto Updater | NC para equivalente exacto | Sí |
| Escaneo de archivos / intrusión | No | Básico y bajo demanda | Automatizado | Sí | NC |
| Feed de vulnerabilidades de extensiones | No; solo OSV para Joomla core | No | Sí | Sí | NC |
| Lighthouse | No | No | Sí | Sí | NC |
| PDF con marca personalizable | Parcial: HTML imprimible y CSV | Sí | Sí | Informes con marca | NC |
| Envío programado de informes | Sí, pendiente recepción externa | No | Sí | NC para programación equivalente | NC |
| Acceso directo al administrador / SSO | No | No | Sí | Sí | Sí |
| API pública de gestión | No | No | Sí | Sí | NC |
| Activar/desactivar plugins desde Central | No | No | Sí | NC | NC |
| Desinstalar extensiones en varios sitios | No | NC | NC | NC | Sí |
| Central como componente dentro de Joomla | Sí | No, servicio alojado | No, servicio alojado | No, servicio alojado | Sí |
| Gestionar Joomla y WordPress | Solo Joomla 6 | Ambos | Ambos | Ambos | Ambos; también ClassicPress |

Precisiones que cambian la lectura:

- **Actualizaciones:** en Nicode hay revisión y confirmación de planes concretos;
  programar un plan no habilita automáticamente versiones futuras. Los ZIP aprobados
  sí admiten distribución por lotes. No equivale a actualizar de una vez todas las
  ofertas comerciales de todos los proveedores. [Contrato actual](update-planning.md).
- **Protecciones:** las políticas de copia previa y páginas posteriores de Nicode
  se aplican a **Paquetes, ofertas y core gestionados por Nicode**. Las herramientas
  nativas abiertas fuera del componente no quedan interceptadas. El HTTP/texto
  estático no prueba renderizado ni negocio.
- **Watchful:** su [Auto Updater](https://watchful.net/docs/configure-automatic-updates/)
  declara que no comprueba apariencia/funcionalidad después de actualizar. Esto no
  acredita superioridad global de Nicode. El [gestor de licencias Premium](https://watchful.net/watchful-features/premium-plugin-updates/)
  se anuncia para WordPress; no se generaliza a extensiones Joomla.
- **mySites.guru:** las [políticas automáticas por extensión](https://mysites.guru/blog/automatic-updates-for-any-joomla-extension/)
  y los [informes con marca](https://mysites.guru/blog/create-custom-client-white-label-reports-for-your-joomla-and-wordpress-sites/)
  están documentados. Su auditoría gratuita no desbloquea gratis todas las columnas
  de pago. No se ha verificado una equivalencia exacta de cada control de Nicode.
- **YourSites:** sus páginas declaran copias previas y comprobación posterior, así
  que esas funciones tampoco son exclusivas nuestras. Su [descarga vigente](https://www.yoursites.net/downloads/download-yoursites)
  declara Central compatible con Joomla 5.4/6 y clientes de varias ramas anteriores;
  ese alcance supera actualmente el requisito Joomla 6 de Nicode.
- **Panopticon:** sus [publicaciones archivadas](https://github.com/getpanopticon/panopticon/releases)
  acreditan instalación masiva, integridad de core y API/MCP. Se conserva ese benchmark
  sin presentarlo como producto con soporte activo después del anuncio de fin de vida.

## Qué aporta Nicode y qué no es exclusivo

Tenemos trece categorías elegidas localmente, seis ámbitos de credenciales separados,
ACL por sitio, piloto ligado al plan, requisitos e integridad antes de efectos,
reconciliación duradera de incertidumbre y revisión exacta de cambios con purga al
recibir categorías denegadas. Son decisiones verificables de nuestro diseño.

No se ha acreditado que los demás carezcan de controles equivalentes ni que Nicode
sea más seguro. Autoalojarse y ejecutar Central dentro de Joomla tampoco son
exclusivos: YourSites comparte ese modelo. El historial de cambios de inventario
no equivale a alertas de cambios de archivos, auditoría de autores o malware.

## Qué queda, por prioridad

1. **Cerrar recuperación real y calidad operativa:** Akeeba Pro real, copia externa,
   restauración del archivo comercial, recepción SMTP/webhook y observador externo;
   hosting/cron, carga y revisión independiente de seguridad. Son condiciones de
   cierre, aunque la integración ya tenga código y fixtures.
2. **Ampliar la gestión de ofertas por selección:** los tres flujos Nicode ya
   comparten protecciones. Falta una selección amplia de ofertas con planes exactos
   por destino, sin aprobar genéricamente cualquier versión ni interceptar Joomla nativo.
3. **Automatización recurrente:** permitir software/versiones elegidas, ventanas y
   exclusiones, pausa, requisitos/copia y detención ante fallo o incertidumbre.
   Mantener la autorización local; el trabajo programado actual no cubre esto.
4. **Seguridad de archivos y avisos:** integridad de core frente a referencias
   fiables, tratamiento de modificaciones legítimas, escaneo de archivos y fuente
   mantenida de vulnerabilidades de terceros. OSV para Joomla no cierra ese bloque.
5. **Ciclo de extensiones:** activar/desactivar y desinstalar por selección con
   dependencias, propietarios, confirmación y recuperación; no están implementados.
6. **Producto para agencias:** diseñador de informes/PDF/marca del cliente, SSO,
   API pública y Lighthouse. No presentar el HTML imprimible como un diseñador PDF.
7. **Cobertura soportada:** decidir si ampliamos a Joomla 5 y fijar una matriz real
   Joomla/PHP/DB/hosting. No prometer compatibilidad universal ni con ramas abandonadas.

No están cerradas la paridad comercial ni las condiciones de beta/estable.
[Hoja de cierre](product-roadmap.md), [protecciones](deployment-protection.md),
[cambios de inventario](inventory-changes.md) y [evidencia actual](verification.txt).
