# Nicode Web Monitor 1.2.0-dev.7

**Desarrollo previo a beta · 14 de diciembre de 2026. No es una versión final.**

[Descarga de los paquetes](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.7): `pkg_nicodemonitor-1.2.0-dev.7.zip` y `pkg_nicodeconnector-1.2.0-dev.7.zip`, con `SHA256SUMS.txt`. Los archivos Source code no se instalan en Joomla.

- **Actualizaciones por selección desde el toolbar Joomla:** una o varias ofertas de distintos sitios, búsqueda y todas las coincidencias, también sin JavaScript. Cada selección fija versiones e identidades; no autoriza versiones futuras.
- **Preparación por turnos, revisión y piloto:** descargar/comprobar tiene consentimiento separado de instalar. Se aprueban planes exactos y sus protecciones. Tras verificar el piloto se exige comprobación funcional antes de continuar con el resto.
- **El Joomla que aloja Central también se actualiza:** las ofertas locales usan una cola privada y el CLI independiente del Conector. La petición administrator nunca reemplaza su propio código ni consulta su inventario por HTTP a sí misma.
- **Pausa, cancelación y resultados inciertos:** la consulta no repite instalación. Cancelar el resto conserva la exclusión de operaciones pendientes. Una cancelación previa a efectos bloquea también el endpoint directo; el superusuario local puede cancelar colas no ejecutadas tras revocar el permiso de Central.
- **Compatibilidad revalidada antes de instalar:** el permiso preparado queda ligado al entorno Joomla/PHP/DB. Cambiar ese entorno bloquea el plan. El Conector permite ventanas de 15 minutos, una hora o cuatro horas para extensiones/distribución; Joomla core conserva 15 minutos.
- **Ofertas vigentes y límites de red:** una oferta en caché puede sustituirse por la versión estable compatible que confirme el proveedor, con nueva preparación y aprobación. Presupuesto de red agregado para no acumular timeouts por cada proveedor.

Verificado con instalador/CLI Joomla y TLS locales reales, paquetes sintéticos simples/compuestos, revocación, cancelación directa, pérdida de respuesta y pruebas de navegación con/sin JavaScript. Se prepara el paquete oficial Joomla 6.2.2, sin instalar el núcleo en esta revisión. La evidencia y sus límites están en [verificación vigente](verification.txt).

Instala Central en el gestor y Conector en los sitios supervisados; ambos pueden coexistir. Para actualizaciones locales configura el cron CLI del Conector desde su sección de mantenimiento. El servidor debe conservar las condiciones de recuperación, otros escritores parados y ventana vigente; el lote no garantiza que cien ofertas quepan en cualquier frecuencia de cron.

Antes de cambiar de prerelease, finaliza/cancela pendientes y revisa inciertos con la versión que los creó. Las tablas se conservan; no se promete reanudar planes de anteriores versiones de desarrollo. Revisa permisos y crea planes nuevos en la versión actual. No es necesario instalar piezas internas por separado.

Los lotes y la cola local están implementados. Siguen pendientes políticas recurrentes de futuras actualizaciones, ciclo remoto de activación/desactivación/desinstalación, SSO, API pública y otras funciones registradas en la [comparativa](competitive-analysis.md) y la [hoja de cierre](product-roadmap.md). Las validaciones comerciales/Akeeba Pro, hosting, carga y auditoría independiente son condiciones separadas; esta entrega no las presenta como superadas.

[Guía de lotes](update-campaigns.md), [guía operativa](operational-guide.md) y [seguridad](security.md). La normativa portátil Nicode Studio permanece en 1.0.0, independiente de esta aplicación.
