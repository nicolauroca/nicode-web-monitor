# Nicode Web Monitor 1.1.1-dev.12 — Desarrollo

**Prerelease de desarrollo. No es una versión definitiva, estable ni una beta final.**

Central y Conector incorporan la misma barra compacta de Nicode Studio, preparada
para reutilizarla en futuras extensiones.

- Componente y barra al 100 % del ancho útil de Joomla, sin límite de ancho ni
  margen exterior. Barra al ras del inicio del componente, de 56 px y una sola línea.
- Identidad del producto y sección, versión/estado y enlaces a documentación y al
  otro componente cuando está instalado y el usuario tiene acceso.
- Menú nativo compacto en pantallas pequeñas, accesible con teclado y sin JavaScript.
- Contenido y navegación propios debajo de la barra; Añadir sitio permanece en la
  navegación del Central. Se conserva la organización por sitio y herramienta.
- Patrón, plantilla y CSS comunes documentados en
  [docs/brand/administrator-shell.md](https://github.com/nicolauroca/nicode-web-monitor/blob/main/docs/brand/administrator-shell.md).
  Cada paquete instala su propia copia, manteniendo propietarios independientes.

Esta entrega cambia presentación y recursos compartidos. Se conservan conexión,
autoseguimiento, políticas de consulta, permisos y confirmaciones de mantenimiento.

## Instalar

En Central: **pkg_nicodemonitor-1.1.1-dev.12.zip**.
En cada sitio: **pkg_nicodeconnector-1.1.1-dev.12.zip**.
Si Central también se supervisa, instalar ambos en ese Joomla. Actualizar los dos
paquetes completos, sin desinstalar ni borrar tablas. «Source code» no es instalable.

Se mantiene el requisito de Sodium nativo. Copias y actualizaciones siguen siendo
experimentales y requieren preparación local, permisos, credenciales independientes
y confirmación explícita. Pruebas ejecutadas y límites: docs/verification.txt.
