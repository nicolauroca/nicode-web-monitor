# Clonado privado de Joomla

**Línea de desarrollo 1.2.0-dev.22, previa a beta.** La publicación y las pruebas
vigentes se identifican en [verificación](verification.txt) y [notas](release-notes.md).

Central coordina una copia independiente; el contenido viaja directamente entre
conectores. El Joomla del Central puede ser origen, receptor o ambos. Cada rol
conserva su permiso, credencial y diario, incluso al usar la misma instalación.
No se reemplaza una web existente ni se publica la copia automáticamente.

## Preparación local

En **Conector → Clonado**, el superusuario de cada alojamiento prepara:

1. **Almacenamiento privado:** carpeta permanente fuera de las raíces web conocidas,
   con espacio libre y la URL HTTPS canónica del ejecutor. No usar una carpeta
   temporal que el hosting borre automáticamente. En Unix se exige directorio 0700
   propiedad del usuario PHP. El almacenamiento no debe compartirse entre sitios.
2. **Origen:** activar la exportación y aprobar las URL HTTPS de los receptores.
3. **Destino:** crear un perfil en dos pasos con nombre, carpeta privada vacía,
   correo del nuevo administrador, orígenes permitidos y una DB vacía independiente.
   La cuenta de DB solo puede acceder a esa DB: sin privilegios globales, roles,
   otros esquemas ni delegación. Para una conexión DB remota se exige CA y TLS
   verificado. El panel del hosting permite preparar esa DB; Central no la crea.
4. En **Conector → Conexión avanzada**, permitir **Origen de clonado** y/o
   **Destino de clonado**. Aceptar cada autorización en **Central → sitio → Conexión**.
   La ACL de Joomla también distingue ambos roles. Inventario, editor, actualizaciones,
   API y MCP no conceden estos permisos.

La contraseña de DB solo se envía al Conector local y queda cifrada con su secreto.
El borrador del primer paso está cifrado en sesión y caduca a los diez minutos;
no incluye esa contraseña. Central elige nombres de perfil: nunca recibe rutas,
credenciales DB, configuración ni contraseña inicial de la copia.

## Recorrido desde Central

**Clonado → Preparar una copia → Origen → Ejecutor → Perfil privado**. La lista
muestra una fila por intento; entrar abre únicamente su estado y siguiente paso.
La ficha de un sitio también ofrece este recorrido preservando su contexto.

Primero se preparan las identidades y la revisión. Para **Confirmar captura**, el
propietario abre una ventana manual vigente en el origen: offline, otros escritores
detenidos y recuperación comprobada. El modo offline no detiene otros cron o accesos
directos a DB; esa preparación corresponde al propietario.

El [cron común](maintenance.txt) del Conector captura, verifica y cifra la copia para
el receptor atestado. Central puede solicitar su recepción y validación; la tarea
Operaciones también avanza esa recepción tras una captura autorizada. Todavía no
se escribe en la carpeta ni DB del clon.

Después aparece **Confirmar creación privada**, con cantidades de archivos, datos,
tablas y exclusiones de la captura exacta. Esta segunda aprobación autoriza las
fases CLI: extraer, importar una sola vez, crear identidad/configuración y verificar
en otra ejecución. Consultar una pantalla nunca reenvía capturas ni importaciones.

Al terminar, **Conector del ejecutor → Clonado → Intentos → Receptor** permite al
superusuario mostrar el acceso inicial mediante POST. Guardarlo en un gestor de
contraseñas y retirarlo del historial cuando ya esté guardado. La cuenta del clon
exige cambiar la contraseña al acceder. Retirarla del historial conserva la cuenta,
carpeta y DB de la copia; no permite recuperar una contraseña que se cambió después.

## Estado inicial y revisión del propietario

La copia recibe configuración, secreto, rutas, cookies, caché y administrador
propios. Permanece **offline**, con correo y publicación desactivados y robots
noindex/nofollow. Se excluyen configuración original, identidades/tablas Nicode,
sesiones, tokens y MFA nativos. Los usuarios originales quedan bloqueados,
anonimizados y sin contraseñas reutilizables. Scheduler y canales nativos de acceso
no deben reactivar las automatizaciones del origen.

Las extensiones de terceros pueden conservar datos personales, secretos, licencias
o conexiones externas en sus tablas y archivos. El clonado no puede reconocerlos
todos. Antes de servir la copia, revisar esos datos, servicios externos, licencias,
dominio y configuración del alojamiento. La verificación del producto no ejecuta
PHP clonado ni scripts de instalación de terceros. Los arranques de las pruebas
usan exclusivamente un Joomla desechable conocido.

## Transporte, límites y compatibilidad

Atestación directa por HTTPS verificado y destino público fijado. El receptor
aporta su clave pública y nonce; el intermediario no elige una clave de descifrado.
Sodium secretstream XChaCha20-Poly1305 autentica contenido, secuencia y vínculo del
intento; su clave se sella para el receptor. La exportación vuelve a atestar el
destino antes de terminar. Las concesiones temporales solo permiten consultar la
atestación pública o descargar bloques cifrados de ese intento. No hay redirecciones,
proxy ni reutilización de credenciales de otro ámbito. Para el mismo Joomla se
comprueban UUID y URL canónica antes del despacho local entre roles independientes.

- Intento de cuatro horas; ventana manual de captura de quince minutos.
- Archivo completo hasta 2 GiB; árbol hasta 100.000 entradas/2 GiB y 256 MiB por
  archivo; dataset DB hasta 256 MiB y 16 MiB de datos por fila.
- Bloques de transferencia de 256 KiB; recepción acotada por turnos de hasta ocho
  segundos/64 bloques. Se comprueba espacio libre conservando margen para la web.
- Joomla 5.4 o Joomla 6, PHP de 64 bits, misma versión menor PHP y parche del receptor igual o
  posterior. DB de la misma familia y versión mayor, receptor igual o posterior.
  Solo esquemas InnoDB/MEMORY admitidos; se rechazan vistas, triggers, rutinas,
  eventos y DDL fuera del contrato cerrado. No se convierte MySQL en MariaDB.
- Configuración, ocultos, cachés/logs/tmp configurados, respaldos/comprimidos y
  recursos Nicode quedan excluidos. Se rechazan enlaces, colisiones de nombres,
  rutas no portables y otro Joomla anidado que pueda filtrar su configuración.
- Hasta diez perfiles locales y cincuenta diarios por rol; Central conserva hasta
  250 intentos y admite veinte nuevos diarios por actor y día.

Estos límites son del contrato actual de desarrollo; no equivalen a compatibilidad
universal ni a despliegue público, conmutación de dominios o restauración de Akeeba.

## Interrupciones, cancelación y conservación

**Detener** impide nuevos pasos; conserva efectos iniciados. Tras pérdida de
respuesta se consulta el mismo recibo. Una captura interrumpida queda incierta;
una extracción/importación iniciada solo continúa si la lectura independiente
acredita sus efectos exactos. Nunca se reimporta sobre una DB ocupada ni se borran
objetos inesperados para hacerla parecer vacía.

La reserva de mantenimiento es común a otros flujos. Los efectos inciertos o
parciales mantienen la reserva hasta la revisión local. En **Conector → Clonado →
Intentos**, el superusuario puede revisar y cerrar conservando archivos y DB.
**Cerrado tras revisión** no significa **Copia verificada**. El acceso a diarios
locales sigue disponible al retirar el permiso de Central o desactivar el motor.
El cambio del propio Conector se bloquea mientras tenga intentos de escritura sin
resolver; una actualización también exige cerrar exportaciones con concesión vigente.

El cron retira por turnos artefactos conocidos de exportaciones caducadas y, tras
siete días, artefactos de intentos terminados. Puede retirar sus recibos tras treinta
días si no conservan acceso inicial ni reserva activa. Nunca elimina la carpeta o
DB del clon, ni archivos desconocidos. Los perfiles se pueden desactivar y retirar
cuando sus intentos estén cerrados; eso conserva los clones existentes.

[Pruebas reproducibles](testing.txt), [seguridad](security.md) y [cierre de producto](product-roadmap.md).
