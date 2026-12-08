# Barra común de administración — Nicode Studio

Referencia normativa: [Nicode Studio — Normativa transversal](../nicode-studio/NICODE-STUDIO-NORMA.md).
Esta guía conserva el contrato de integración y su aplicación en Web Monitor;
las decisiones corporativas generales se mantienen en aquella fuente.

Patrón vigente para interfaces propias de administración, acordado el 8 de
diciembre de 2026. Se aplica a Central y Conector y se reutilizará en otras
extensiones de Nicode Studio. Complementa el [manual de marca](MANUAL-NICODE-STUDIO.md).
La organización del contenido sigue la [norma de experiencia](administrator-ux.md).

## Reglas de composición

- **Es obligatorio usar la barra de herramientas nativa de Joomla** para el menú
  principal y las acciones generales de cualquier componente administrator.
  No dibujar una segunda toolbar ni repetir ese menú dentro del contenido.
- Joomla muestra su toolbar en la posición de su plantilla. Debajo empieza el
  componente con la franja corporativa. Son dos zonas distintas.
- El componente utiliza el **100 % del ancho útil que entrega Joomla**. Su raíz
  no tiene ancho máximo, margen superior, relleno ni borde exterior.
- La barra es el primer elemento, pegada al borde superior de esa raíz y ocupa
  todo su ancho. **56 px de altura**, una sola línea, sin portada ni eslogan.
- A la izquierda: **icono propio del producto** de 24 px, seguido de su nombre
  y sección. En Web Monitor es un monitor con señal, compartido por Central y
  Conector; sus funciones se distinguen mediante el texto de sección.
  Un único h1 en la franja identifica ambos para lectores de pantalla. No repetir
  otro título de producto en la cabecera global de Joomla: el nombre completo ya
  está aquí y en el título del documento, también en móvil y sin JavaScript.
- En el extremo derecho: **firma Nicode Studio**, separada de la identidad del
  producto, con el isotipo Enlace v6 original y etiqueta textual «Nicode Studio».
  El isotipo mide 24 px, con 6 px libres por lado dentro de una caja de 36 px.
  No se modifica el SVG ni se reconstruye el logotipo con texto. La etiqueta
  identifica al estudio y no constituye una nueva versión de su logotipo.
- Entre ambas identidades: versión/estado y enlaces útiles. El estado no está fijado en la
  plantilla: cada producto indica su situación real. Web Monitor sigue en desarrollo.
- Hasta 1100 px de viewport, versión y enlaces pasan a un menú nativo desplegable,
  manejable con teclado y sin JavaScript. No se crean varias filas de cabecera.
  En anchos estrechos puede acortarse visualmente el nombre con puntos suspensivos;
  el menú y el nombre accesible conservan el texto completo. La sección sigue visible.
  La firma conserva el isotipo al extremo derecho; su etiqueta visible se oculta,
  manteniendo alt y título «Nicode Studio». El menú queda anclado a la barra para
  no desbordarse al tener la firma a su derecha. La franja sigue midiendo 56 px.
- El contenido empieza debajo, con 24 px de relleno; 16 px en móvil. Migas,
  pestañas por sitio, filtros y acciones con avisos/confirmaciones permanecen aquí.

La barra permanece en el flujo normal del componente. No se superpone a la
cabecera, menú o avisos de Joomla ni modifica el CSS global de su plantilla.
El ancho disponible se mide dentro de los márgenes que tenga el sistema anfitrión;
no se utiliza 100vw ni se invade el menú lateral. No se introduce una fijación
global al hacer scroll.

Colores: fondo `#1C0D29`, texto blanco y secundario `#DDD0E8`; foco y acento
`#C495FF`. Sora local y fallback del manual. Contraste y foco revisados en ambos
temas. Los enlaces son visibles y subrayados; los externos abren otra pestaña con
`rel="noopener noreferrer"`. No se añade publicidad ni un enlace comercial genérico.

## Fuente única y contrato de integración

`tools/brand/admin-bar.php` contiene el HTML compartido y el escape de texto.
`tools/brand/admin-toolbar.php` establece el título del documento y registra los
enlaces en su toolbar mediante las APIs de Joomla; no imprime una barra alternativa.
`tools/brand/admin-shell.css` define el contenedor, la barra y su menú adaptable.
`tools/brand/brand.css` aporta la fuente y tokens para `.nicode-admin`.
`tools/brand/admin-navigation.js` protege formularios de configuración marcados
ante salidas con cambios; registrar mediante WebAssetManager con versión del
producto. Su contrato y límites están en administrator-ux.md.
`tools/brand/products/web-monitor.svg` es el icono del producto, autorizado por
esta petición del propietario. No forma parte de los originales corporativos de
`tools/brand/logos` ni se incorpora a su manifiesto de procedencia. Es identidad
de producto, no un indicador de estado ni una nueva marca comercial.

El build incluye estos archivos en `administrator/tmpl/brand/` de **cada componente**.
Cada paquete es propietario de su copia instalada: desinstalar uno no quita la
barra ni las fuentes de otro. No instalar una dependencia compartida entre paquetes.

Orden de estilos: `brand.css`, CSS propio del producto y `admin-shell.css`. Registrar
la dependencia del shell respecto al CSS propio en WebAssetManager para que el
orden no dependa de la plantilla anfitriona. El shell usa clases `nicode-*` dentro
de la raíz propia; no sustituir estilos globales de Joomla.

Estructura mínima:

```php
<?php
$document = $this->app->getDocument();
$adminToolbar = [
    'title' => 'Producto — Administración',
    'links' => $navegacionPrincipalFiltradaPorPermisos,
];
require __DIR__.'/brand/admin-toolbar.php';
?>
<div class="nicode-admin mi-producto">
    <?php
    $adminBar = [
        'product' => 'Nombre establecido del producto',
        'section' => 'Administración',
        'version' => $versionReal,
        'status' => $estadoReal,
        'statusDetail' => $explicacionBreveDelEstado,
        'productIcon' => $urlLocalDelIconoDelProducto,
        'studioSymbol' => $urlLocalDelIsotipoDelEstudioParaFondoOscuro,
        'links' => $enlacesDelProducto,
    ];
    require __DIR__.'/brand/admin-bar.php';
    ?>
    <div class="nicode-admin-body">
        <!-- Navegación de detalle, acciones contextuales y contenido. -->
    </div>
</div>
```

Cada enlace contiene `label`, `url` y, si corresponde, `external => true`.
El componente construye esos valores en el servidor a partir de destinos conocidos
y **filtra por permisos antes de pasarlos a la barra**. No pasar URLs de inventarios,
campos remotos o parámetros HTTP sin validación. El escape HTML no valida un destino.
La plantilla no concede permisos ni ejecuta acciones; sus enlaces navegan mediante GET.
Confirmaciones, CSRF y escrituras permanecen en el contenido y servicios del producto.

Los enlaces de `$adminToolbar` llevan `name` único, `label`, `url`, `icon` y
`active` opcional. Se registran mediante `$document->getToolbar('toolbar')->link()`.
La marca de sección actual utiliza `aria-current="page"`, botón activo y utilidades
nativas de negrita/subrayado, sin depender solo del color. La plantilla Joomla
gestiona posición, tema y adaptación a móvil.
Son destinos internos conocidos y filtrados por ACL; GET solo navega. No mover
acciones destructivas a enlaces ni eliminar confirmaciones para colocarlas arriba.
Opciones abre com_config únicamente si la cuenta puede administrar el componente.

En Web Monitor: Documentación abre el índice público vigente. El enlace a Central
o Conector aparece solo si el otro componente está instalado y la cuenta tiene
acceso. Central usa Sitios, Comprobaciones y Mantenimiento, además de Añadir sitio
y Opciones según permisos, en la barra nativa. Las fichas mantienen Sitios activo.
Conector usa Conexión, Permisos de consulta y Opciones. El acceso a permisos abre
una página independiente sin guardar. Accesos y Avanzado separan revocación y
preparación de mantenimiento según permisos. Las migas permiten bajar/subir de nivel.

## Comprobación para nuevas extensiones

Verificar 100 % del ancho de su contenedor, alineación superior, 56 px de altura,
icono del producto a la izquierda, firma del estudio al extremo derecho y área
libre de su isotipo, nombres largos, foco, apertura/cierre del menú por teclado,
enlaces externos y temas claro/oscuro. Probar 1440, 390 y 320 px y sin JavaScript.
Comprobar el toolbar real de Joomla, su sección actual, sus permisos y que no
quede otro menú principal dentro del componente. Probar navegación por teclado
y móvil con las opciones de la plantilla anfitriona.
La página no debe adquirir desplazamiento horizontal al abrir el menú. Un panel
administrativo de terceros puede requerir adaptación; no se afirma compatibilidad
con cualquier plantilla por el hecho de usar este patrón.
