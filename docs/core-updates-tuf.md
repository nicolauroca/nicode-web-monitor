# Actualizaciones oficiales de Joomla

**Nicode Web Monitor 1.2.0-dev.22 · desarrollo previo a beta.** Joomla 5.4 y 6,
PHP 8.3+, MySQL/MariaDB. Actualizaciones estables dentro de la misma versión mayor;
el salto de Joomla 5 a 6 no está autorizado. [Verificación](verification.txt).

## Recorrido desde Central

1. En Conector, autoriza la capacidad de actualizar Joomla. Acepta esa autorización
   en la ficha del sitio de Central. Conectar el inventario no concede este permiso.
2. En la sección de Joomla del sitio, consulta sus ofertas oficiales. Se muestran
   versiones compatibles; una consulta verificada sin ofertas se distingue de un
   error. Si falla la consulta, se retiran las ofertas guardadas.
3. Antes de preparar, configura localmente la ventana, almacenamiento privado y
   recuperación. Confirma los escritores detenidos y las demás precondiciones.
   Revisa también la política de copia previa y páginas posteriores del sitio.
4. Prepara la versión elegida. Conector vuelve a consultar el proveedor, descarga
   el paquete y valida sus bytes y requisitos. **Este paso no instala Joomla.**
5. Revisa el plan preparado y confirma su cola en un formulario separado. La
   confirmación aparece sin marcar. Cambiar versión, permiso o baseline invalida
   la revisión; no se autoriza otra versión de forma implícita.
6. El cron instalado en el sitio procesa la cola. Otra ejecución verifica
   runtime, manifiesto, base de datos y esquema. Central muestra el resultado;
   una respuesta incierta exige consultar o conciliar, sin repetir la instalación.

El mismo Joomla puede alojar Central y Conector. Conserva los mismos permisos,
revisión, cola y verificación; no se evita el ejecutor local por ser el propio sitio.
El comando del cron está disponible en Conector; su instalación en el hosting es
necesaria. [Mantenimiento](maintenance.txt), [protecciones](deployment-protection.md).

## Confianza y transporte

Los proveedores TUF registrados para el núcleo se verifican con la biblioteca
nativa de Joomla y su raíz de confianza ya instalada. La consulta remota no puede
crear su propia confianza. Sin esa raíz, o si falla la verificación de metadatos,
la operación se bloquea y muestra un diagnóstico acotado.

El cargador usa SafeHttp: HTTPS con certificado y nombre verificados, destinos
públicos validados y fijados, sin proxy implícito. Las rutas de metadatos son
relativas y canónicas, sin redirecciones. Hay límites de tamaño y tiempo por
petición y un presupuesto global de 30 segundos. No se aceptan URLs arbitrarias
enviadas desde Central.

Solo los targets verificados llegan al selector. Se comprueban identidad,
estabilidad, canal, misma versión mayor, PHP, base de datos, tamaño y digest
fuerte. El ZIP descargado debe coincidir con el tamaño y digest autenticados
antes del preflight y de preparar su plan exacto. Los mirrors HTTPS proceden del
target verificado; un fallo de transporte puede probar otro dentro del presupuesto,
pero bytes incorrectos bloquean la preparación.

Un proveedor TUF registrado tiene prioridad sobre los feeds XML de core. El fallo
de TUF no activa una alternativa XML. La ruta XML de proveedores de extensiones
conserva su contrato propio; no se presenta como verificación TUF.

## Caché y resultados

La tabla nativa de metadatos debe usar InnoDB. Tras verificar por red, una
transacción breve bloquea su fila y compara el estado original antes de persistir.
Un cambio concurrente detiene la consulta; no se sobrescribe la confianza nueva
de otro proceso. Un fallo de verificación conserva la caché previamente válida,
pero no permite reutilizar en Central una oferta antigua para preparar.

Los mensajes distinguen confianza no confirmada, raíz ausente, almacenamiento no
transaccional, concurrencia, red, tamaño e integridad del paquete. Los cuerpos de
respuesta remotos y las rutas internas no se muestran. Repetir una consulta o una
preparación fallida no equivale a repetir una instalación incierta.

## Límites

La firma autentica metadatos; no acredita que el código de una versión carezca
de errores o vulnerabilidades. No se promete detectar dependencias no declaradas
ni el funcionamiento completo de una web mediante una comprobación HTTP/texto.
Se exige recuperación completa comprobada. No hay rollback automático.

Este recorrido autoriza una versión exacta. La automatización de versiones futuras
del núcleo está pendiente y requiere consentimiento y reglas independientes.
Las pruebas locales no acreditan hosting, copias comerciales ni auditoría externa.
