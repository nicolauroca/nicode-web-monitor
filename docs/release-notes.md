# Nicode Web Monitor 1.2.0-dev.2

**Desarrollo previo a beta · 13 de diciembre de 2026. No es una versión final.**

[Descarga de los paquetes](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.2): `pkg_nicodemonitor-1.2.0-dev.2.zip` y `pkg_nicodeconnector-1.2.0-dev.2.zip`. Verificar `SHA256SUMS.txt`. Los archivos Source code no se instalan en Joomla.

- Nueva sección **Paquetes**: aprobar un ZIP original, seleccionar todos o determinados sitios, revisar requisitos y ejecutar un piloto antes de continuar con el resto.
- Permiso de distribución independiente, aceptación guiada y ventanas locales de 15 minutos, una hora o cuatro horas. Central no puede ampliar esas ventanas.
- Revisión por destino de Joomla, PHP, MySQL/MariaDB, módulos PHP, esquema, versiones, propietarios, dependencias y conflictos declarados. Los destinos incompatibles quedan bloqueados con su motivo.
- Instalación/actualización nativa desde el CLI instalado en Conector; otro proceso verifica el resultado. Una respuesta incierta no dispara otra instalación. Cancelar solo retira trabajo aún no reservado.
- Distribución compatible con el propio Joomla central, sin llamadas HTTP a sí mismo ni sustitución del código durante una petición web.
- Copias recurrentes por perfil aprobado, sin solapar pendientes/inciertos; fecha de finalización estable y aviso cuando cualquiera de los perfiles activos está atrasado.
- Corrección de rutas privadas Windows, cierre de ventanas largas aunque haya caducado la corta, tablas móviles legibles y mejoras de navegación/detalle progresivo.
- Documentación actualizada y benchmark ampliado con Panopticon y YourSites.

Actualizar Central en el Joomla gestor y Conector en cada sitio monitorizado; instalar ambos en el mismo Joomla si se supervisa a sí mismo. Usar instalaciones de ensayo y conceder expresamente el nuevo permiso si se quiere distribuir código. Requiere Joomla 6, PHP 8.3+ compatible con su Joomla, MySQL/MariaDB, Sodium, cURL, HTTPS y ZIP para preparar paquetes. El cron del Central y el CLI de cada Conector son responsabilidades del hosting y deben utilizar el PHP de esa web.

Los paquetes de terceros necesitan procedencia fiable, requisitos documentados y licencia válida para cada destino. No hay compatibilidad universal, rollback automático ni copia previa automática ligada a cada despliegue. Mantener una recuperación comprobada y revisar funcionalmente el piloto.

[Verificación actual](verification.txt) distingue instalador/TLS/Joomla reales de llamadas simuladas. Akeeba Professional real, destino externo, restauración completa, auditoría independiente y matriz de hosting siguen pendientes. Esta entrega no acredita paridad completa con las plataformas comerciales: [alcance y diferencias](competitive-analysis.md).

La compatibilidad con versiones anteriores de desarrollo no forma parte del contrato. La normativa portátil Nicode Studio permanece en 1.0.0, independiente de esta aplicación.
