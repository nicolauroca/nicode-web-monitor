# Archivos y editor remoto

**1.2.0-dev.20 · desarrollo previo a beta.** Consulta, edición de archivos de texto
existentes y restauración revisada de su contenido anterior. El propietario del
Joomla elige las carpetas y concede consulta y escritura por separado.

## Preparación local

1. Conector → **Archivos → Elegir carpetas y acciones**, como superusuario global.
   Selecciona carpetas propias de plantillas frontend instaladas o medios. Ninguna
   está compartida inicialmente. Decide si permites escribir y si incluyes PHP.
2. Conector → **Avanzado**: autoriza consultar archivos y, si corresponde, editarlos.
   Acepta cada concesión en Central → sitio → Conexión. Dar acceso de inventario,
   seguridad o actualizaciones no concede estos permisos.
3. Programa el cron indicado en **Ventanas manuales** con el PHP de este Joomla:
   `administrator/components/com_nicodeconnector/cli/maintenance.php`. El mismo
   comando sirve para actualizaciones, usuarios y archivos. Los ejecutores
   específicos `cli/files.php` y `cli/users.php` siguen disponibles para diagnóstico.
4. Antes de guardar/restaurar, prepara una **ventana manual** local: quince minutos,
   Joomla offline, otros escritores detenidos, copia recuperable y recuperación
   comprobada. La carpeta privada debe estar fuera de todas las webs y en el mismo
   sistema de archivos/volumen que Joomla. No se copia entre volúmenes como reemplazo.

La lectura no exige poner el sitio offline. Compartir PHP permite ver código que
puede contener secretos; permitir modificar PHP autoriza código que el servidor
podrá ejecutar al visitar el sitio. JavaScript/HTML también pueden afectar a sus
visitantes. Limita la confianza y los operadores de Central de acuerdo con ello.

## Navegación y guardado

Central → **Archivos** → sitio → carpeta → archivo → **Editar**. También se entra
desde la ficha del sitio → Más herramientas → Archivos. Carpetas paginadas,
enlace para subir y retornos explícitos; el contenido completo solo aparece al
abrir un archivo. No se presenta el árbol de todos los sitios en una sola página.

El editor muestra texto escapado, nunca renderiza HTML ni evalúa PHP. Puedes elegir
LF/CRLF; el valor inicial sigue el formato del archivo. **Preparar revisión** no
guarda. La siguiente página muestra el bloque de líneas anterior/nuevo y ofrece
los contenidos completos bajo detalle. Otra casilla desmarcada confirma el archivo,
texto y sitio exactos. La revisión caduca a los diez minutos o al acabar la ventana,
lo que ocurra primero. El borrador cifrado de tu sesión dura diez minutos.

Un turno CLI sustituye una sola vez; otro proceso verifica bytes, propietario,
grupo y permisos. Central consulta el resultado sin repetir el efecto, también por
su tarea programada. El sitio permanece offline hasta la revisión/publicación local.
Una respuesta perdida se recupera consultando **el mismo intento**.

## Copia previa y recuperación

Antes de confirmar ya queda un plan AEAD en Conector, con los bytes originales y
propuestos. Central conserva metadatos/huellas, sin rutas ni código en sus tablas.
Las copias de operaciones resueltas se eliminan al preparar o ejecutar un turno
después de treinta días. Los inciertos y el recibo de una reserva activa no se podan.
La copia de un archivo no sustituye la recuperación independiente del sitio/DB.

Tras un resultado verificado, **Restaurar el contenido anterior** prepara otro plan
y exige otra confirmación. Solo se admite si el archivo coincide con el resultado
anterior y continúan vigentes la política y credencial de esa copia; no pisa cambios
legítimos posteriores ni reutiliza un permiso retirado.

El superusuario local dispone de **Conector → Archivos → Copias previas**, incluso
con Central desconectada o sus credenciales revocadas. Puede abrir el texto original
para recuperarlo mediante el administrador de la plantilla o el hosting. Ese acceso
local no se publica en el endpoint remoto ni permite escrituras automáticas.

Si una caída ocurre tras reservar el efecto, el resultado queda **incierto**, sin
volver a guardar ni restaurar automáticamente. Revisa archivo y efectos localmente;
el cierre exige la huella del estado observado y queda **revisado**, no verificado.
La reserva compartida se conserva hasta resolverlo. No se permite retirar/desactivar
el motor ni abrir otra ventana mientras haya efectos de archivos sin resolver.

## Límites deliberados y seguridad

- ACL `nwm.files` para consultar y además `nwm.filemanage` para cambiar, en componente
  y sitio; credenciales `files` y `filemanage` independientes. Actor fresco, identidad
  del sitio y autoridad local se vuelven a comprobar. API v1/MCP no amplían sus claves.
- Raíces de dos segmentos `templates/<propia>` y `media/<propia>`. Se excluyen núcleo,
  plantillas oficiales, directorios de sistema/extensiones, Nicode, ocultos,
  manifiestos/configuración/dependencias y enlaces simbólicos/duros. Rutas ASCII
  sin ambigüedades, traversal, nombres reservados de Windows ni cambios de mayúsculas.
- CSS, JS, JSON, HTML/HTM, TXT, XML y PHP opcional; UTF-8 y máximo **128 KiB** por
  archivo. No hay creación, borrado, renombrado, carga binaria, shell ni cambios de DB.
  JSON/XML/PHP se comprueban sintácticamente sin ejecutar el texto; XML no carga DTD
  ni entidades externas. CSS/JS/HTML requieren revisión funcional del operador.
  [Tokenizer PHP](https://www.php.net/manual/en/function.token-get-all.php).
- Las comprobaciones de sintaxis no prueban ausencia de malware ni compatibilidad
  funcional. La versión CLI y la web deben coincidir; no se publica el sitio por
  el mero hecho de que coincida una huella.
- Lecturas acotadas con comprobación de metadatos antes/después, enlaces y escritura
  exacta de ruta. Escritura bajo lock y reserva común de instalaciones/copias;
  staging privado en el mismo sistema de archivos, fsync y rename sin borrar antes
  el destino. Un cambio local invalida el plan. La exclusión depende también de que
  el propietario mantenga detenidos los escritores externos; offline no lo garantiza.
- HTTPS verificado y destino público fijado; sin redirecciones ni modo TLS inseguro.
  Rutas consultadas en POST y navegación con cursores cifrados ligados al actor/sitio,
  caducidad de diez minutos, no-store y no-referrer. El código solo se muestra escapado.
  `files_prepare` tiene máximo 1 MiB JSON por escapado UTF-8; otras acciones conservan
  8 KiB. Respuestas de archivos hasta 2 MiB; contenido siempre limitado a 128 KiB.
- Hasta veinte preparaciones por hora y 250 recibos en Conector. Central: 250 por
  sitio y 2500 globales, historial reciente paginado. Incertidumbre no caduca para
  hacer sitio a otra escritura. Una cola aceptada puede finalizar aunque después se
  retire al operador de Central: cancela/revoca en Conector antes de efectos.

[Verificación de esta entrega](verification.txt), [permisos generales](security.md)
y [hoja de cierre](product-roadmap.md).
