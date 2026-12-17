# Acceso temporal y actividad administrativa

**Nicode Web Monitor 1.2.0-dev.15 · desarrollo previo a beta.** Central y Conector
pueden coexistir en un mismo Joomla. No se transfieren contraseñas ni se crean
cuentas para entrar al administrador. Este acceso delegado temporal no es una
federación OIDC/SAML ni elimina el segundo factor del sitio.

## Preparar el sitio

1. En el Joomla supervisado, prepara una cuenta existente que pueda entrar al
   administrador, sin privilegios de superusuario. Esa cuenta debe configurar
   un método MFA nativo activo; los códigos de recuperación por sí solos no bastan.
   Tampoco puede pertenecer a un grupo excluido de MFA. No se admiten sesiones
   compartidas entre frontend y administrador para este acceso.
2. Un superusuario abre **Conector → Accesos temporales → Cuenta y duración autorizadas**,
   elige la cuenta y una sesión máxima de 2, 5, 10 o 15 minutos. Al guardar confirma
   la retirada de pases y sesiones temporales anteriores. No se modifica la
   contraseña ni el MFA de la cuenta.
3. En **Conector → Avanzado**, permite **Acceso al administrador** y acepta ese
   permiso en Central. Su credencial es independiente del inventario y de las
   otras diez capacidades. Autorizar inventario no permite iniciar sesiones.
4. Concede en Central el ACL `nwm.access` de componente y de los sitios que deba
   operar cada usuario. Los permisos Joomla de la cuenta local siguen limitando
   lo que puede hacer en el administrador de destino.

El paquete Conector instala sus motores system y authentication. El segundo solo
atiende un contexto efímero creado dentro de la misma petición PHP después de
consumir un pase válido; ningún campo enviado a `com_login` puede armarlo. No
hay un plugin ni un secreto que el usuario deba instalar/copiar por separado.

## Entrar y salir desde Central

**Sitios → entrar en un sitio → Más herramientas → Acceso al administrador**
abre una pantalla propia. Preparar consulta las opciones autorizadas; no inicia
sesión. Una revisión muestra cuenta, duración y MFA obligatorio. Confirmar emite
un pase de un uso válido durante dos minutos. La revisión de Central dura diez
minutos y pertenece al operador y sitio que la prepararon.

**Entrar con el pase y MFA** abre otra pestaña. Allí se confirma la cuenta y
Joomla muestra su comprobación MFA nativa. Aceptar credenciales no acredita haber
completado MFA: las dos fases tienen estados y eventos distintos. Un código MFA
incorrecto mantiene la sesión cautiva. La duración temporal empieza al crear
la sesión, también mientras está pendiente del segundo factor.

Una sesión ordinaria ya abierta se conserva; el pase no cambia su identidad.
Para el mismo Joomla que aloja Central se ofrece además **Abrir este
administrador**, que conserva la sesión actual. Para usar la cuenta temporal
necesitas otro navegador/perfil sin sesión y el MFA de la cuenta autorizada.

El verificador viaja en un fragmento que JavaScript añade al hacer clic, nunca
en el GET de red. El destino lo retira del historial y lo envía por POST con
CSRF y confirmación. Sin JavaScript se copia el código en el formulario de
destino. No compartas ese código: permite iniciar el acceso delegado mientras
siga vigente. El GET base solo lleva la identidad no secreta del intento.
Los documentos de entrega llevan `no-store`, `no-referrer`, CSP y prohibición
de marcos. Un origen explícito distinto se rechaza; un origen ausente u opaco
no concede autoridad y sigue necesitando la sesión inicial y el token CSRF.

El historial abre cada intento por separado. **Consultar el mismo pase** solo
reconcilia su estado. **Cancelar pase o revocar esta sesión** no emite otro pase.
Si una respuesta de emisión se pierde, Central conserva el resultado incierto,
no muestra el código y nunca reenvía automáticamente la emisión. Consulta o
cancela ese mismo intento antes de crear otro.

## Revocación y ejecución local

El Conector retira los pases/sesiones temporales al cambiar su configuración,
renovar/revocar el permiso, guardar la cuenta objetivo o retirar todos los
accesos. Una cuenta bloqueada, sin MFA, sin autoridad local o con permisos
cambiados deja de admitir el pase. La comprobación de cada petición y la
caducidad se aplican además en el motor system.

Se guarda cifrada la referencia de la sesión nativa y de su almacenamiento.
La revocación elimina solo esa sesión: admite los manejadores nativos de base
de datos y archivos; para archivos conserva el directorio real del PHP web,
incluido su formato de subdirectorios, aunque el cron utilice otro directorio.
Otros manejadores requieren la misma configuración y acceso desde el ejecutor.
Un fallo conserva la referencia cifrada y exige revisar el almacenamiento.
La retirada comprueba hasta cien referencias por paso. Si quedan más, repite
la retirada; no se confirma su finalización ni se permite quitar los motores
hasta comprobarlas todas.
Desactivar los motores por las herramientas nativas o retirar el paquete
requiere primero confirmar la eliminación de sus sesiones. No borrar archivos
o tablas manualmente para revocar accesos. Una petición ya autorizada puede
terminar; no hay una promesa de interrumpir código en ejecución.

Para retirar también sesiones caducadas cuando no llegan visitas, programa cada
minuto con el PHP de ese Joomla:

```text
php /ruta/joomla/administrator/components/com_nicodeconnector/cli/access.php
```

No recibe credenciales ni parámetros de tarea. También aplica la conservación
local de actividad. La limpieza necesita ejecución: apagar cron/PHP no borra
físicamente sesiones/registros en una hora concreta, aunque un pase caducado
no autorice otro acceso. Hasta 50 pases/sesiones simultáneos y 200 solicitudes
por hora; historial resuelto 30 días. No se borran inciertos para ocultarlos.

## Actividad y privacidad

El registro está **desactivado inicialmente**. En **Conector → Actividad →
Eventos y privacidad**, un superusuario decide por separado:

- Registrar eventos localmente y permitir que Central los consulte.
- Qué eventos: credenciales aceptadas, acceso completado tras MFA, intento
  fallido, cierre de sesión, solicitud/uso/caducidad/retirada de pases y guardado
  de cuentas o extensiones desde el administrador.
- Guardar/compartir nombres de usuario autenticados y un identificador diario
  del origen. Ambos están desactivados de entrada. Nunca se registra el nombre
  introducido en un intento fallido.

Sin nombres, la cuenta se representa por un HMAC local. El origen opcional es
un HMAC diario, sin IP completa. Son seudónimos, no datos anónimos. No se leen
ni guardan contraseñas, códigos MFA, correos, contenido de formularios, IP
completa o navegador. Las descripciones son fijas, sin contenido introducido.

Compartir requiere además el permiso independiente **Actividad administrativa**
y su aceptación en Central. ACL `nwm.adminactivity` y pertenencia al sitio se
comprueban en servidor, historial, importación, incidencias y entrega de avisos.
El permiso para consultar inventario o monitorizar no autoriza esta actividad.

En **Central → sitio → Más herramientas → Actividad**, configura seguimiento y
tipos de aviso. La tarea **Operaciones** consulta cada cinco minutos y recoge
los atrasos en lotes de 100. Cada evento se importa una vez por sitio/referencia/
identidad, con cursor y cambios guardados en la misma transacción. Un lote
incompleto o inconsistente no avanza el seguimiento. Cambiar la referencia o
la política sustituye la copia anterior, también los nombres antes permitidos.

Una denegación confirmada purga la copia de Central; una observación sin permiso
vigente durante quince minutos oculta el historial y sus avisos. La retirada
se conoce al consultar de nuevo o caducar la observación, no por una conexión
instantánea permanente. **Borrar el historial local** cambia la referencia para
que Central sustituya su copia en la próxima consulta autorizada.

Hasta 200 eventos por hora, 5.000 registros por sitio y 30 días. Lecturas,
registro y ejecutor local aplican la conservación; los huecos y eventos
limitados se muestran. Las alertas empiezan al guardar su configuración, no
reenvían el historial anterior y usan SMTP/webhooks existentes, sin nombres ni
orígenes en la carga de aviso. Son eventos observados, no falsas transiciones
de incidencia abierta/recuperada.

## Cobertura y pruebas

Solo se observan los eventos nativos indicados mientras el motor está habilitado.
No es una auditoría completa de Joomla, acceso SSH, escrituras SQL, cambios de
archivos o modificaciones que no emitan esos eventos. No identifica al autor
de un cambio de archivo ni implementa gestión remota de usuarios. Un servidor
comprometido puede falsear sus observaciones. Una caída, saturación o permiso
caducado no equivale a ausencia de actividad.

[Pruebas vigentes](verification.txt) y [comandos reproducibles](testing.txt).
Las fases nativas se fundamentan en los eventos de [autenticación de Joomla](https://manual.joomla.org/docs/next/building-extensions/plugins/plugin-events/user-auth/)
y [AfterLogin](https://api.joomla.org/cms-6/classes/Joomla-CMS-Event-User-AfterLoginEvent.html),
contrastados con el código de Joomla instalado. AfterLogin no acredita por sí
solo haber completado MFA.
