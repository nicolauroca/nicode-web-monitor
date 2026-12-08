# Verificación de la normativa portátil 1.0.0

8 de diciembre de 2026. Entrega documental independiente del software Web Monitor.

`python tests/standards_package.py`: **87 comprobaciones correctas** sobre el
paquete de 66 archivos. Construcción aislada desde los insumos declarados, ZIP
idéntico al variar finales LF/CRLF, CRCs, rutas portátiles, enlaces internos,
cobertura del manifest y hashes. WOFF2/TTF conservados byte a byte; sin selectores
de raíz exclusivos de Web Monitor en los CSS exportados.

Se comprueba que un cambio en un insumo congelado bloquea el build y no reemplaza
la entrega existente. La selección de archivos es explícita: no se incorpora el
repositorio completo, instalaciones, bases de datos o archivos del laboratorio.

La entrega incluye las licencias y el registro de procedencia de la marca.
El texto principal es autosuficiente; los recursos, guías e instrucciones del ZIP
pueden utilizarse sin consultar el repositorio.

Esta revisión valida el empaquetado. Las plantillas proceden de la integración
existente; no se ha instalado un producto nuevo para certificar su uso universal.
Cada proyecto revisará el resultado en su anfitrión mediante CHECKLIST-ENTREGA.md.
La biblioteca contiene barras/tokens/guard de edición, no un SDK completo.

Los tres archivos públicos de entrega se identifican con su versión y sus sumas
SHA256. La versión congelada se publica con etiqueta propia, sin sustituir ni
modificar la prerelease 1.1.1-dev.15 ni sus instaladores.
