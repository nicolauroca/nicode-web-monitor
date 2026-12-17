# Integridad de archivos de Joomla

**1.2.0-dev.14 · desarrollo previo a beta.** Consulta de los archivos oficiales del
núcleo, con consentimiento independiente. [Pruebas ejecutadas](verification.txt).

## Preparación y uso

1. Conector → Avanzado → **Preparar integridad del núcleo**. Un superusuario local
   confirma una carpeta privada y permite consultar GitHub compartiendo la versión
   de Joomla. Se propone una carpeta automáticamente; el hosting debe mantenerla
   fuera de todos sus directorios publicados. Requiere ZIP y el cron del Conector.
   No requiere offline ni una ventana de instalación.
2. Autorizar **Consultar integridad de archivos de Joomla** en los permisos del
   Conector. Aceptar su credencial en Central → sitio → Conexión. Inventario,
   actualización, instalación y copias no conceden este acceso.
3. Central → sitio → Más herramientas → **Integridad del núcleo**. Confirmar
   **Solicitar nueva comprobación**. La petición solo reserva la observación.
4. El CLI del Conector obtiene la referencia y lee archivos por turnos. Central
   consulta el mismo resultado mediante **Consultar progreso**; el carril de
   operaciones de Central también actualiza una observación pendiente por turno,
   revalidando la autoridad de su solicitante. No inicia nuevas observaciones.
5. Revisar fecha, cobertura y diferencias. Una nueva solicitud explícita sustituye
   la última observación guardada; no se permite reemplazar una pendiente sin
   consultarla o cancelarla. El informe no representa cambios posteriores.

El mismo Joomla puede alojar Central y Conector: autorización y consulta se hacen
en proceso, sin HTTP a sí mismo. El CLI sigue siendo independiente de la petición.

## Referencia y límites

Para versiones estables `6.x.y`, se consulta la publicación exacta del repositorio
[oficial de Joomla](https://github.com/joomla/joomla-cms/releases). Se exige el ZIP
`Joomla_VERSION-Stable-Full_Package.zip`, su URL oficial exacta y el SHA-256 publicado
en los metadatos de su asset. No se aceptan publicaciones draft/prerelease ni
fallback a MD5. Descarga mediante HTTPS, destinos públicos y pinning por salto,
sin enviar credenciales del sitio a GitHub.

El ZIP se verifica por tamaño y SHA-256 antes de calcular sus hashes por archivo.
Nunca se extrae ni ejecuta. Se rechazan rutas ambiguas, colisiones de mayúsculas,
enlaces, tipos especiales, entradas cifradas y manifiestos de otra versión. Si no
hay referencia válida, falla la comprobación; no significa que el sitio sea seguro.
La referencia de esa versión queda en caché privada y se reutiliza. Cambiar Joomla
requiere otra referencia. La confianza procede de GitHub/HTTPS y sus metadatos;
no se anuncia verificación de una firma independiente del fabricante.

Límites: ZIP de 128 MiB, 40.000 entradas, 30.000 archivos elegibles, 16 MiB por
archivo y 512 MiB descomprimidos agregados. Un turno compara hasta 150 archivos,
con presupuesto de dos segundos y ocho MiB entre archivos. Una lectura individual
puede llegar a 16 MiB; el presupuesto de tiempo no interrumpe una llamada al sistema
bloqueada por el almacenamiento. API oficial: 15 s; descarga: 30 s. El cron debe
permitir esa duración en el turno inicial. Los registros privados están limitados
a ocho MiB; se conserva una referencia y una observación, sin almacenar contenidos.

## Interpretar resultados

- **Coincide:** mismos bytes que la referencia. Los cambios de fin de línea también
  cuentan como modificación; no se normaliza PHP ni se ocultan cambios de espacios.
- **Modificado / ausente:** revisar con el responsable del sitio y el proveedor.
  Un cambio puede ser legítimo. No se identifica como malware automáticamente.
- **No legible / enlace o tipo no admitido / lectura inestable:** cobertura sin
  confirmar. No se sigue un enlace para leer otra ubicación.
- **Fallida / interrumpida / revocada / cancelada:** los contadores parciales no
  equivalen a una comprobación completa. Solo `complete`, cobertura total y cero
  diferencias permiten indicar coincidencia de los archivos incluidos.

Los hallazgos se muestran de diez en diez, con ruta completa desplegable. Se conservan los primeros mil;
los contadores incluyen todas las diferencias. Los informes solo exponen rutas
relativas oficiales, tipo de diferencia, contadores, fechas y procedencia. No
contienen contenidos, rutas privadas, secretos ni hashes de archivos privados.

Se excluyen `installation/`, `cache/`, `administrator/cache/`, `tmp/`, `logs/`,
`administrator/logs/` y `configuration.php`. No se buscan archivos adicionales ni
se escanean extensiones, carpetas de configuración personalizadas o contenido.
No es un detector de malware, auditoría de autores, alerta de acceso ni copia.

## Concurrencia, cancelación y revocación

La observación cubre un intervalo, no una captura atómica. Cada lectura comprueba
metadatos antes/después; un cambio de identidad del núcleo interrumpe la observación.
Cuando existe mantenimiento Nicode configurado, comparte su lock durante el turno
de lectura y espera si hay un propietario reservado. No libera gates de mantenimiento.
Los cambios externos pueden ocurrir entre lecturas: no se acredita un snapshot del sitio.

Perder la respuesta de inicio deja Central pendiente de consultar el mismo
identificador. No se repite automáticamente el POST ni se crea otro trabajo.
Se puede cancelar una comprobación sin modificar los archivos del sitio. El root
local puede cancelarla incluso después de revocar el permiso remoto. El CLI
comprueba el actor y el hash de consentimiento en cada invocación; revocar detiene
los nuevos turnos. Un proceso de lectura ya iniciado puede terminar su turno antes
de observar esa revocación. Central conserva lo que ya había recibido, con su fecha.

No se reparan ni eliminan archivos y no se cambia offline. La ejecución dentro
del propio Joomla depende de la integridad del PHP y del sistema que la ejecutan;
no certifica un servidor comprometido. El bloque separado de [Seguridad](security-monitoring.md) añade terceros/archivos añadidos, reconocimiento de cambios legítimos, recurrencia, indicadores, ClamAV opcional y feed VEL con su propio permiso. Un observador externo de archivos sigue fuera del alcance.
