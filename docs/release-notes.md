# Nicode Web Monitor 1.2.0-dev.8

**Desarrollo previo a beta · 14 de diciembre de 2026. No es una versión final.**

[Descarga de los paquetes](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.8): `pkg_nicodemonitor-1.2.0-dev.8.zip` y `pkg_nicodeconnector-1.2.0-dev.8.zip`, con `SHA256SUMS.txt`. Los archivos Source code no se instalan en Joomla.

- **Políticas para versiones futuras:** consentimiento local y credencial independientes, aceptación administrativa en Central y aprobación de un subconjunto de extensiones. Exige permisos de actualización, automatización, copias y monitorización por sitio.
- **Reglas y ventanas explícitas:** parches o versiones menores estables de tres partes, días/hora/zona, una o cuatro horas y autorización de 7/30/90 días. Una extensión por sitio y periodo; las no seleccionadas, versiones mayores, desarrollo y Joomla core quedan fuera de esta política.
- **Offline controlado por el CLI local:** buscar ofertas no pone la web offline. El proveedor debe confirmar una oferta antes de solicitar la ventana; solo el ejecutor local la abre. Tras éxito técnico recupera su estado anterior si la configuración sigue intacta. No sobrescribe cambios concurrentes ni publica un sitio que ya estaba offline.
- **Copia y páginas obligatorias:** se exige copia reciente o específica y permiso reciente para las páginas posteriores. Cada operación conserva plan exacto, protección, entorno e identidad. Una declaración manual de copia no autoriza automatización.
- **Sin repetir efectos inciertos:** pérdida de respuesta, revocación, caducidad o cambio de protección detienen la política. Se consulta la misma operación; reaprobar no revive trabajos anteriores. El root local puede cancelar antes de reservar instalación, incluso tras revocar el permiso.
- **Reserva del grupo de servidor entre turnos:** un trabajo de instalación/copia incierto o pendiente de verificación impide nuevos envíos del grupo. En Trabajos, «Consultar resultado» solo libera esa reserva con evidencia del mismo plan; no reinstala. Un resultado tardío del ejecutor no sobrescribe un estado terminal confirmado.
- **Navegación por tareas:** políticas → sitio → alcance o historial; consentimiento local en una sección propia del Conector. Listas acotadas, nombres de extensiones, controles claro/oscuro y rutas de retorno. Las ventanas manuales y recurrentes quedan identificadas por separado.
- **Recuperación local guiada:** una configuración concurrente bloquea la instalación o su publicación automática. En una página propia, el administrador puede cerrar el periodo revisado conservando la configuración actual; nunca elimina un resultado incierto del instalador ni una reserva ajena.

El hosting debe ejecutar los cron de Central y Conector. La exclusión de otros escritores y la recuperación se autorizan localmente; offline por sí solo no las garantiza. La frecuencia/carga puede impedir completar una ventana: caducar detiene el flujo. No hay rollback automático ni garantía funcional de scripts de terceros.

Probado con DB/ACL Joomla nativas, instalador y CLI reales para extensiones sintéticas, proveedor/descarga/CGI HTTPS locales, revocación, cancelación, respuesta perdida y configuración concurrente. La evidencia de copia usada por el fixture de políticas es sintética: sigue pendiente Akeeba Professional real, destino externo y restauración comercial. [Verificación vigente](verification.txt).

Antes de cambiar de prerelease, finaliza/cancela pendientes y revisa inciertos con la versión que los creó. Las tablas se conservan; no se promete reanudar planes de anteriores versiones de desarrollo. Instala los dos paquetes completos donde corresponda; Central y Conector pueden coexistir en un mismo Joomla.

La comparativa refleja las políticas recurrentes implementadas con el alcance descrito. Continúan pendientes ciclo remoto de activar/desactivar/desinstalar extensiones, integridad/malware, feed mantenido de vulnerabilidades de terceros, SSO, API pública, Lighthouse y otros bloques de la [hoja de cierre](product-roadmap.md). Hosting, carga, recuperación y auditoría independiente son condiciones separadas de calidad.

[Guía de automatización](automatic-updates.md), [comparativa](competitive-analysis.md) y [seguridad](security.md). La normativa portátil Nicode Studio permanece en 1.0.0, independiente de esta aplicación.
