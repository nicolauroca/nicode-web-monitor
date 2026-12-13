# Actualizaciones guiadas

**1.2.0-dev.5, desarrollo previo a beta.** [Operación](operational-guide.md) y [mantenimiento](maintenance.txt).

## Recorrido

Oferta en inventario → consultar proveedor → preparar paquete → revisar condiciones → confirmar instalación ligada al permiso → verificar resultado. El catálogo es una observación fechada, con búsqueda y páginas de 25; no autoriza escrituras ni consulta proveedores al abrir un GET.

Conector concede la capacidad updates y envía un grant verificado. Central lo acepta desde Conexión del sitio. No se piden UUID, IP, hashes o credenciales manuales. Las autorizaciones de Joomla core, copias y opciones son independientes.

## Proveedores y preparación

ProviderUpdates usa fuentes habilitadas registradas contra la extensión instalada. Admite fuentes de extensión y colecciones acotadas; la identidad tipo/elemento/grupo/cliente debe coincidir. Comprueba versión estable superior, Joomla y nivel de parche, PHP y base de datos. Dependencias desconocidas bloquean preparación automática.

SafeHttp exige HTTPS/destinos públicos, pinning por salto, límites y verificación TLS. Las claves de descarga se añaden localmente; no se devuelven a Central. No hay ruta o URL libre enviada por un formulario del Central.

La descarga exige digest SHA-256/384/512 del proveedor y su verificación. ZIPs, manifiestos, expansión, rutas, enlaces, identidades y baseline se validan antes del permiso. Una librería propiedad de paquete exige actualizar su propietario. Los paquetes compuestos revisan padre y conjunto de hijos.

La ventana local dura quince minutos. Su apertura exige almacenamiento privado, recuperación declarada y escritores detenidos, con offline como condición adicional de instalación. No se deduce quiescencia de un checkbox remoto. PreparationQuota limita paquetes a 512 MiB y elimina solo caducados sin uso; nunca diarios, colas ni reservas inciertas.

## Confirmación y resultado

Descubrir preparaciones es lectura de metadata acotada. Elegir una provoca revisión completa y saneada: identidad, versiones, digest, caducidad, offline y gate. La lista se liga al sitio y caduca a los cinco minutos en la sesión administrativa.

UpdateCoordinator conserva el plan y un marcador incierto antes de enviar efectos. Una revisión nueva fallida invalida la anterior. Formularios antiguos, otro permiso, caducidad o baseline distinto no pueden reutilizar una aprobación. Conector vuelve a comparar el fingerprint y las condiciones al ejecutar.

La cola puede programar el mismo plan durante la ventana restante; no instala ofertas indiscriminadas. Al ejecutar se revalidan actor, sitio, plan y permisos. Una respuesta perdida requiere consultar la misma operación; no se repite instalación ni se borra el gate.

## Joomla y supervisión propia

CoreProvider prepara Joomla con fuentes e integridad comprobadas. CorePlan liga el envío a cola al plan revisado. CoreDispatch no instala durante HTTP: lo hace el ejecutor CLI del Conector, y otro proceso verifica runtime/manifiesto/DB/esquema. Central permite cancelar una cola que aún no haya reservado efectos; no es rollback.

El propio Central utiliza inventario, opciones y cola de Joomla en proceso. La ruta de ofertas de sus extensiones usa el actualizador nativo. Para instalar
o distribuir un ZIP aprobado en el propio Central o en varios sitios, usar
[Paquetes](package-distribution.md), con permiso propio y ejecutor CLI. Las dependencias no interpretables, licencias inaccesibles, fuentes sin integridad y precondiciones incumplidas permanecen bloqueadas. Ensayos de proveedores reales y recuperación en hosting siguen pendientes para beta final.

Las ofertas y Joomla core Nicode capturan la misma política de copia/páginas que
Paquetes. La aprobación incluye el plan del proveedor y snapshot local. La ejecución
solo acepta evidencia previa terminada; los pasos de copia se confirman aparte.
Una instalación técnicamente aplicada no completa un trabajo con páginas obligatorias
pendientes. [Recorrido y límites](deployment-protection.md).
