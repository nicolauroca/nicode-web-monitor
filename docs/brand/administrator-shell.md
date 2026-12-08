# Barra común de administración — Nicode Studio

Patrón vigente para interfaces propias de administración, acordado el 8 de
diciembre de 2026. Se aplica a Central y Conector y se reutilizará en otras
extensiones de Nicode Studio. Complementa el [manual de marca](MANUAL-NICODE-STUDIO.md).

## Reglas de composición

- El componente utiliza el **100 % del ancho útil que entrega Joomla**. Su raíz
  no tiene ancho máximo, margen superior, relleno ni borde exterior.
- La barra es el primer elemento, pegada al borde superior de esa raíz y ocupa
  todo su ancho. **56 px de altura**, una sola línea, sin portada ni eslogan.
- Isotipo Enlace v6 de 24 px, con 6 px libres por lado dentro de una caja de
  36 px. No se modifica el SVG ni se añade un círculo decorativo.
- A continuación: nombre del producto y sección, separados de forma discreta.
  Un único h1 identifica ambos para lectores de pantalla.
- A la derecha: versión/estado y enlaces útiles. El estado no está fijado en la
  plantilla: cada producto indica su situación real. Web Monitor sigue en desarrollo.
- Hasta 1100 px de viewport, versión y enlaces pasan a un menú nativo desplegable,
  manejable con teclado y sin JavaScript. No se crean varias filas de cabecera.
  En anchos estrechos puede acortarse visualmente el nombre con puntos suspensivos;
  el menú y el nombre accesible conservan el texto completo. La sección sigue visible.
- El contenido empieza debajo, con 24 px de relleno; 16 px en móvil. Su navegación,
  filtros y acciones pertenecen al contenido, no a la franja corporativa.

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
`tools/brand/admin-shell.css` define el contenedor, la barra y su menú adaptable.
`tools/brand/brand.css` aporta la fuente y tokens para `.nicode-admin`.

El build incluye estos archivos en `administrator/tmpl/brand/` de **cada componente**.
Cada paquete es propietario de su copia instalada: desinstalar uno no quita la
barra ni las fuentes de otro. No instalar una dependencia compartida entre paquetes.

Orden de estilos: `brand.css`, CSS propio del producto y `admin-shell.css`. Registrar
la dependencia del shell respecto al CSS propio en WebAssetManager para que el
orden no dependa de la plantilla anfitriona. El shell usa clases `nicode-*` dentro
de la raíz propia; no sustituir estilos globales de Joomla.

Estructura mínima:

```php
<div class="nicode-admin mi-producto">
    <?php
    $adminBar = [
        'product' => 'Nombre establecido del producto',
        'section' => 'Administración',
        'version' => $versionReal,
        'status' => $estadoReal,
        'statusDetail' => $explicacionBreveDelEstado,
        'symbol' => $urlLocalDelIsotipoParaFondoOscuro,
        'links' => $enlacesDelProducto,
    ];
    require __DIR__.'/brand/admin-bar.php';
    ?>
    <div class="nicode-admin-body">
        <!-- Navegación propia, acciones y contenido. -->
    </div>
</div>
```

Cada enlace contiene `label`, `url` y, si corresponde, `external => true`.
El componente construye esos valores en el servidor a partir de destinos conocidos
y **filtra por permisos antes de pasarlos a la barra**. No pasar URLs de inventarios,
campos remotos o parámetros HTTP sin validación. El escape HTML no valida un destino.
La plantilla no concede permisos ni ejecuta acciones; sus enlaces navegan mediante GET.
Confirmaciones, CSRF y escrituras permanecen en el contenido y servicios del producto.

En Web Monitor: Documentación abre el índice público vigente. El enlace a Central
o Conector aparece solo si el otro componente está instalado y la cuenta tiene
acceso. Añadir sitio permanece en la navegación propia de Central.

## Comprobación para nuevas extensiones

Verificar 100 % del ancho de su contenedor, alineación superior, 56 px de altura,
área libre del isotipo, nombres largos, foco, apertura/cierre del menú por teclado,
enlaces externos y temas claro/oscuro. Probar 1440, 390 y 320 px y sin JavaScript.
La página no debe adquirir desplazamiento horizontal al abrir el menú. Un panel
administrativo de terceros puede requerir adaptación; no se afirma compatibilidad
con cualquier plantilla por el hecho de usar este patrón.
