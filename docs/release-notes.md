# Nicode Web Monitor 1.2.0-dev.6

**Desarrollo previo a beta · 13 de diciembre de 2026. No es una versión final.**

[Descarga de los paquetes](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.6): `pkg_nicodemonitor-1.2.0-dev.6.zip` y `pkg_nicodeconnector-1.2.0-dev.6.zip`, con `SHA256SUMS.txt`. Los archivos Source code no se instalan en Joomla.

- **PDF generado dentro de Central**, junto a HTML autónomo y CSV, por sitio o cartera. El alojamiento no necesita Chrome, Python, Composer ni un servicio PDF externo.
- **Diseñador de informes:** marca del cliente/agencia, logotipo PNG/JPEG, textos, presentación y orden de bloques. Plantillas privadas, vista previa de muestra y protección frente a ediciones concurrentes.
- **Envíos programados PDF/HTML/CSV con diseño aprobado.** Editar o eliminar la plantilla original no cambia una programación. Gestión de próximos envíos, pausa, nueva autorización al editar y retirada de programaciones pausadas.
- **Incertidumbre sin duplicados:** reserva del periodo antes de SMTP, pausa ante entrega sin confirmar y revisión manual del intento exacto. Revisar no acredita recepción ni reenvía el periodo anterior.
- **Navegación por tareas:** descarga, plantillas y programaciones separadas; actividad administrativa del sitio en su propia vista. Formularios adaptados a escritorio/móvil y acciones con la paleta del producto.
- **Motor PDF aislado y offline:** Dompdf 3.1.6 y dependencias fijadas bajo un namespace propio, sin recursos remotos, PHP o JavaScript. Fuentes Sora incluidas, temporales privados fuera del webroot, imágenes acotadas y recodificadas sin metadatos.
- **Verificación:** documentos reales, SMTP nativo contra receptor TLS local, pérdida de ACK y rechazo de CA no fiable; interfaz con/sin JavaScript, permisos/concurrencia y ZIP reproducibles. PDF de cien sitios de prueba generado con límite de 128 MiB. No equivale a carga concurrente ni recepción en un buzón externo.

Instala el paquete Central en el gestor y Conector en los sitios supervisados; ambos pueden coexistir en un mismo Joomla. Para logotipos se necesita GD en PHP; el PDF sin logotipo funciona sin GD. DOM/mbstring y un temporal PHP privado escribible son necesarios. No habilitar recursos remotos ni colocar la caché del motor en una carpeta pública para resolver un error del hosting.

Antes de cambiar de prerelease, finaliza/cancela pendientes y revisa inciertos con la versión que los creó. Las programaciones antiguas de desarrollo no se migran al nuevo modelo: créalas de nuevo y aprueba el destinatario/diseño. Las tablas conservadas no se borran automáticamente. No se promete reanudar planes dev anteriores.

La comparativa ya refleja el diseñador PDF como implementado. Continúan pendientes otras capacidades de producto y validaciones externas: proveedores comerciales/Akeeba Pro real, copia externa y restauración de su archivo, hosting/carga, recepción externa y revisión independiente. Esta entrega no implementa políticas de futuras actualizaciones desatendidas, SSO, API pública ni escáner de malware; no se ocultan esos huecos cambiando su etiqueta.

[Guía de informes](reports.md), [verificación vigente](verification.txt), [comparativa](competitive-analysis.md) y [pendientes de producto](product-roadmap.md). La normativa portátil Nicode Studio permanece en 1.0.0, independiente de esta aplicación.
