# Integración de las plantillas Joomla

Normativa Nicode Studio 1.0.0. En el ZIP, `plantillas/joomla/` es una carpeta lista
para incorporar a las fuentes del componente. Contiene las barras, estilos,
guard de borradores, Sora WOFF2/licencia y símbolo corporativo para fondo oscuro.

## Integrar en un componente

1. Copiar esa carpeta a `administrator/tmpl/brand/` de las fuentes del componente.
   Declararla en su manifiesto/build para que se instale completa.
2. Dar a cada producto un icono propio y un nombre real. El ejemplo de Web Monitor
   que acompaña al paquete pertenece a ese producto; no es un icono universal.
3. Registrar estilos y scripts mediante WebAssetManager con la versión real del
   producto. Orden: marca, estilos propios y shell. Mantener el CSS propio acotado.
4. Registrar enlaces principales en el toolbar nativo, después de comprobar el
   acceso al componente y filtrar cada enlace por sus permisos.
5. Incluir la franja como primer elemento de `.nicode-admin`; contenido y navegación
   de detalle dentro de `.nicode-admin-body`.
6. Usar `data-nicode-dirty` solo en formularios de edición adecuados. La protección
   no valida permisos, no guarda ni reemplaza CSRF/confirmaciones del servidor.

Cada componente instala su propia copia. No crear un plugin global obligatorio
para compartir estos recursos. No editar las plantillas instaladas como fuente
del siguiente paquete: mantener las adaptaciones en el repositorio del producto.

## Esquema de integración

Este ejemplo se coloca en una plantilla del componente. `$app`, identidad, versión,
enlaces e icono se obtienen del proyecto; `$componentOption` es su identificador
conocido, no un valor arbitrario tomado de la petición. No publicar los nombres
de ejemplo como identidad de un producto real.

```php
<?php
defined('_JEXEC') or die;
use Joomla\CMS\Uri\Uri;

$document = $app->getDocument();
$assets = $document->getWebAssetManager();
$assetRoot = Uri::root().'administrator/components/'.$componentOption.'/tmpl/brand/';
$assets->registerAndUseStyle($componentOption.'.brand', $assetRoot.'brand.css', ['version'=>$productVersion]);
// Registrar aquí los estilos propios si existen y añadir su dependencia al shell.
$assets->registerAndUseStyle($componentOption.'.shell', $assetRoot.'admin-shell.css', ['version'=>$productVersion], [], [$componentOption.'.brand']);
$assets->registerAndUseScript($componentOption.'.navigation', $assetRoot.'admin-navigation.js', ['version'=>$productVersion], ['defer'=>true]);

$adminToolbar = [
    'title' => $productName.' — '.$sectionName,
    'links' => $permissionFilteredMainLinks,
];
require __DIR__.'/brand/admin-toolbar.php';

$adminBar = [
    'product' => $productName,
    'section' => $sectionName,
    'version' => $productVersion,
    'status' => $actualPhaseLabel,
    'productIcon' => $localProductIconUrl,
    'studioSymbol' => $assetRoot.'isotipo-dark.svg',
    'links' => $permissionFilteredHelpLinks,
];
?>
<div class="nicode-admin producto-admin">
    <?php require __DIR__.'/brand/admin-bar.php'; ?>
    <div class="nicode-admin-body">
        <!-- Una tarea por pantalla, migas, acciones y contenido del producto. -->
    </div>
</div>
```

Toolbar: cada enlace lleva `name`, `label`, `url`, `icon` y `active` opcional.
Franja: cada enlace lleva `label`, `url` y `external` opcional. `status` y
`statusDetail` son opcionales; deben reflejar la fase real. Los destinos son
conocidos y autorizados por el componente: escapar HTML no valida una URL.

## Alcance del código incluido

Las plantillas proceden de una integración ejercitada con Joomla 6.2.0/Atum en
Web Monitor. Esta entrega no es un instalador y requiere integración y revisión
en el producto/anfitrión concreto. No impone sus requisitos de Sodium, contratos
de inventario, namespaces, credenciales o lógica de mantenimiento.

Los estilos exportados usan `.nicode-admin` y no contienen selectores exclusivos
de Central/Conector. Algunas variables internas `--nwm-*` son aliases de los tokens
del código de origen; no fijan el nombre ni la funcionalidad del nuevo producto.

El guard detecta cambios en memoria en campos editables; excluye ocultos,
contraseñas y botones. Confirma salida por enlaces y utiliza el aviso nativo para
recargar/cerrar. Guardar no dispara un segundo aviso. No almacena ni envía valores.
Sin JavaScript permanecen las rutas y formularios, con guardado explícito antes de salir.

## Recursos y licencias

Conservar `OFL-Sora.txt` y `GPL-2.0.txt` al redistribuir las plantillas y la fuente.
Los logos corporativos mantienen sus originales y procedencia por separado.
Ver LICENCIAS-Y-PROCEDENCIA.md. Validar contraste, teclado, ambos temas, móvil,
menú nativo, permisos y resultado de formularios en la integración real.
