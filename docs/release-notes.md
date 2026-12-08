# Nicode Web Monitor 1.1.1-dev.15 — Desarrollo

**Prerelease de desarrollo. No es una versión definitiva, estable ni una beta final.**

La administración se organiza por tareas y niveles para mostrar únicamente la
información de la sección elegida y facilitar el regreso al punto anterior.

- Conector separa Conexión, Permisos de consulta, Accesos y Avanzado en páginas
  propias, accesibles desde el toolbar nativo de Joomla según permisos.
- La entrada muestra estado/formulario y resumen breve; ya no acumula edición
  de trece categorías, revocaciones y preparación avanzada en una misma página.
- Migas, Volver a la conexión, direcciones directas e historial nativo del navegador.
  Las rutas desconocidas muestran una salida útil sin abrir otro formulario.
- Guardar permisos regresa a su propia página mediante POST/303/GET. Con JavaScript,
  salir con cambios sin guardar permite quedarse o confirmar su descarte.
- Central conserva búsqueda y filtros al regresar de una ficha en la misma pestaña.
  Limpiar los restablece; una prioridad explícita de la URL prevalece sobre lo recordado.
- Norma transversal en
  [docs/brand/administrator-ux.md](https://github.com/nicolauroca/nicode-web-monitor/blob/main/docs/brand/administrator-ux.md),
  con patrones de navegación, formularios, estados y ayuda para futuras extensiones.

Se mantienen la franja de marca, iconos, conexión del Joomla consigo mismo,
consentimiento por categoría, credenciales independientes y confirmaciones de
mantenimiento. No se guardan secretos ni inventarios en el almacenamiento de interfaz.

## Instalar

En Central: **pkg_nicodemonitor-1.1.1-dev.15.zip**.
En cada sitio: **pkg_nicodeconnector-1.1.1-dev.15.zip**.
Si Central también se supervisa, instalar ambos en ese Joomla. Actualizar los dos
paquetes completos, sin desinstalar ni borrar tablas. «Source code» no es instalable.

Se mantienen Sodium nativo y el carácter experimental de copias/actualizaciones,
que requieren preparación local, permisos, credenciales y confirmación explícita.
Pruebas ejecutadas y límites: docs/verification.txt.
