# Nicode Web Monitor 1.1.1-dev.11 — Desarrollo

**Prerelease de desarrollo. No es una versión definitiva, estable ni una beta final.**

Endurece conexiones y revocación de accesos. Es una revisión interna con pruebas;
no equivale a una auditoría de seguridad independiente.

- Corrige la separación de credenciales de copias: el Conector rechaza también
  reutilizar las de extensiones o Joomla; Central rechaza registrar para copias
  el secreto ya usado en extensiones. El proveedor no se ejecuta ante una colisión.
- Añade Revocar todos los accesos en el Conector, con ACL, CSRF y confirmación
  obligatoria. Retira en una transacción inventario, copias, extensiones y Joomla,
  incluso con inventario desconectado si quedan credenciales avanzadas.
- La desinstalación del componente Conector revoca las cuatro credenciales.
- Preserva permisos de consulta, diarios y bloqueos. Revocar no cancela peticiones
  iniciadas o cola CLI ni deshace cambios; el aviso permanece junto a la confirmación.
- Añade presupuestos HTTP por origen/global para vinculación, inventario y
  mantenimiento. Contadores atómicos acotados, sin IPs ni secretos guardados,
  respuesta 429/Retry-After y fallo cerrado si no funciona el control.
- Nuevos diagnósticos de límite de peticiones y cabeceras de respuesta seguras.
  Sin reintentos automáticos de operaciones con efectos.

Modelo de confianza, hallazgos, cupos y límites: **docs/security.md**.
No se han probado ni modificado webs reales. La seguridad de Central y de sus
administradores sigue siendo crítica: una intrusión puede aprovechar accesos
concedidos. No hay todavía auditoría externa ni aislamiento por cliente/sitio.

## Instalar

En Central: **pkg_nicodemonitor-1.1.1-dev.11.zip**.
En cada sitio: **pkg_nicodeconnector-1.1.1-dev.11.zip**.
Si Central también se supervisa, instalar ambos en ese Joomla. Actualizar los dos
paquetes completos, sin desinstalar ni borrar tablas. «Source code» no es instalable.
El instalador establece las tablas acotadas de seguridad de cada propietario.

Se conserva la marca Nicode Studio, el requisito actual de Sodium nativo y el
inventario con schema_version=2 y consentimiento por categoría. Copias y
actualizaciones siguen siendo experimentales y requieren preparación local,
permisos y credenciales independientes. Esta entrega no añade configuración
remota, lotes, un ejecutor genérico ni nuevas descargas automáticas de paquetes.
Pruebas ejecutadas y límites: docs/verification.txt.
