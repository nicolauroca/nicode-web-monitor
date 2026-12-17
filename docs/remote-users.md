# Usuarios de los sitios desde Central

**1.2.0-dev.17 · desarrollo previo a beta.** Consulta y gestión de cuentas
**frontend** sobre grupos elegidos por el propietario de cada Joomla. La consulta
y la modificación tienen credenciales y permisos propios. El inventario sigue
mostrando únicamente estadísticas agregadas de usuarios.

## Preparar el Conector

1. Como superusuario local, abre **Usuarios → Grupos, datos y acciones**. Permite
   consulta, elige grupos frontend y decide si compartes nombre y correo, además
   de nombre de acceso, grupos y estado. Marca únicamente las acciones necesarias.
   Crear o editar nombre/correo requiere compartir ambos datos.
2. En **Avanzado**, autoriza **Consultar usuarios frontend permitidos** y, si
   corresponde, **Gestionar usuarios frontend permitidos**. Acepta cada concesión
   en Central → sitio → Conexión. Retirar una no concede ni retira la otra.
3. Programa el comando mostrado en Conector → Usuarios con el PHP de la web,
   normalmente cada minuto. El ejecutor procesa un cambio por invocación; otra
   invocación verifica el resultado. No necesita instalar otro paquete.

No se pueden elegir Public/Guest ni grupos con acceso al administrador, API,
superusuario o administración de usuarios/monitor. Una cuenta debe pertenecer
íntegramente a los grupos permitidos y se vuelven a comprobar sus privilegios.
Las cuentas privilegiadas y de servicio quedan protegidas, también en el Joomla
que aloja Central. Esta función no crea administradores ni cambia MFA, claves API,
contraseñas conocidas o parámetros libres de cuentas.

## Consultar y cambiar una cuenta

Central → **Usuarios** permite elegir sitio. También puedes entrar por ficha del
sitio → Más herramientas → Usuarios. La lista muestra información breve y abre
una ficha individual. La consulta es directa: Central no conserva un directorio.
La búsqueda viaja en un cuerpo POST, no como nombre/correo en la URL; su contexto
se conserva cifrado en la sesión durante diez minutos.

| Acción | Resultado y condiciones |
| --- | --- |
| Crear | Cuenta bloqueada, contraseña aleatoria generada localmente por Joomla y cambio obligatorio. Central no conoce esa contraseña. Comprueba identidad, habilita deliberadamente y utiliza la recuperación de contraseña del propio Joomla. |
| Editar | Nombre y correo. No renombra el acceso ni admite campos arbitrarios. |
| Grupos | Solo entre los grupos frontend autorizados; no eleva a administrador/API. |
| Bloquear / habilitar | No habilita una cuenta con activación pendiente. |
| Exigir cambio de contraseña | Activa el requisito nativo; no envía ni revela una contraseña. |
| Eliminar | Solo cuenta bloqueada sin autoría/modificación registrada en contenido o categorías Joomla. Comprueba también datos de terceros y recuperación. No reasigna contenido ni ofrece deshacer. |

Cada acción abre un formulario y después una revisión **Antes / Después**. Preparar
no cambia la cuenta. Confirmar exige otra casilla desmarcada y la huella exacta;
solo entonces se encola en el Conector. Estados ya alcanzados y cambios sin efecto
no ejecutan de nuevo eventos de usuarios. Los nombres de grupos se muestran como
etiquetas, sin exigir conocer sus identificadores.

La ejecución usa `User::bind/save/delete` y los eventos nativos de Joomla. Los
plugins instalados pueden procesar sus propios efectos y comunicaciones según su
configuración; no se ejecutan mientras revisas. Los flujos de correo/recuperación
del titular se realizan en Joomla, fuera de una API de contraseñas de Central.
[API nativa de usuarios](https://api.joomla.org/cms-6/classes/Joomla-CMS-User-User.html).

## Permisos, concurrencia y privacidad

- ACL `nwm.users` para leer y, además, `nwm.usermanage` para modificar, en componente
  y sitio. Pertenencia explícita para equipos; actores bloqueados o que necesitan
  cambiar contraseña no inician pasos. Un operador ve sus planes; administración
  del componente puede supervisarlos dentro de su autoridad por sitio.
- Canales `users` y `usermanage` separados del resto de capacidades. Revocar la
  credencial de modificación o cambiar política local impide ejecutar pendientes.
  La autorización se revisa antes de encolar y nuevamente en CLI. Un cambio ya
  aceptado por el Conector puede terminar aunque después se retire el permiso del
  operador en Central; el propietario puede cancelar lo pendiente localmente.
- Planes de diez minutos, identidad estable y huella ligada a cuenta, grupos,
  datos, política, credencial y estado previo. Una edición local invalida el plan.
  Las peticiones repetidas conservan el intento; no crean otro cambio.
- Plan con datos personales cifrado mediante AEAD en el Conector. Central guarda
  metadatos/huellas del flujo, sin nombres/correos ni contenido del plan en su DB.
  Los borradores de formulario se cifran en la sesión con caducidad de diez minutos.
  Una política cambiada oculta el plan anterior; no se muestra como información vigente.
- Sesiones conocidas y tokens de «recordarme» se retiran tras cambios. El plugin
  comprueba cuentas afectadas y cierra copias de sesión antiguas. No fabrica una
  sesión autenticada ni una comprobación MFA. Se requiere metadata nativa de sesión.
- El ejecutor respeta el gate compartido de mantenimiento cuando está configurado;
  no se solapa con instalación, copia o incertidumbre de otro propietario. Un cambio
  de usuarios sin cerrar bloquea abrir una nueva ventana de mantenimiento.

API v1 y MCP no exponen estas acciones ni amplían automáticamente sus claves.

## Resultados inciertos

Consulta **el mismo intento** si se pierde una respuesta. Leer no reenvía una
preparación ni una confirmación. Cancelar crea un sello incluso si todavía no
llegó la preparación; una petición tardía no lo supera.

Una excepción de un plugin o una interrupción después del inicio deja un resultado
incierto. No se repite automáticamente. En Conector → Usuarios → Operaciones,
un superusuario revisa la cuenta en Joomla y cierra el intento con una confirmación
ligada al estado observado. **Revisado** no se convierte en **Cambio verificado**;
cerrar no repite, revierte ni certifica los efectos de terceros. El CLI libera
únicamente la reserva propia de un resultado terminal conocido.

Una transacción y bloqueos reducen conflictos con escrituras nativas. Los efectos
externos de plugins no son reversibles mediante esa transacción; no se promete
atomicidad universal ni interrumpir una petición que ya está ejecutándose.

## Límites operativos

Veinte grupos por política, 25 cuentas por página y hasta 1.000 coincidencias por
búsqueda; afina el término si se supera. Hasta veinte preparaciones por hora y
1.000 recibos retenidos por Conector. Se conservan treinta días los resueltos;
los inciertos no se borran automáticamente. Central limita sus metadatos a
1.000 intentos por sitio y 5.000 globales. No reutilices identidades antiguas.
El historial muestra los últimos cincuenta intentos del sitio, en páginas de veinte.
El guard conserva únicamente identificador local y fecha, sin nombres/correos ni
hashes de contraseña, para seguir invalidando copias de sesión después de depurar
los planes. No se elimina una protección de sesión por caducar su historial.

No equivale a un directorio externo, sincronización LDAP/OIDC/SAML, administración
remota de superusuarios ni revisión de todas las relaciones de extensiones de
terceros. [Verificación vigente](verification.txt) y [seguridad](security.md).
