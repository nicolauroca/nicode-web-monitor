# Calidad web: Lighthouse y proveedores equivalentes

**1.2.0-dev.16 · desarrollo previo a beta, no definitiva.**
Incluye PageSpeed/Lighthouse, CrUX y CrUX History, WebPageTest y GTmetrix.
La [verificación vigente](verification.txt) distingue motor real, respuestas
controladas y cuentas externas pendientes.

El recorrido es cartera → calidad del sitio → selección/revisión → cola
→ informe → categoría → recomendación, con historial, comparación de perfiles,
programación diaria/semanal, alertas y exportación. Configuración de proveedores
separada, solo para superusuarios de Central; claves cifradas y sin mostrarlas de
nuevo en formularios. Cada Conector controla seis permisos explícitos: Google
Lighthouse, CrUX por URL, CrUX del origen completo, WebPageTest, GTmetrix e importación.
Central vuelve a consultar el consentimiento del sitio antes de cada paso externo.

Lighthouse mide cuatro categorías: rendimiento, accesibilidad, buenas prácticas y
SEO. Móvil y escritorio tienen resultados independientes. CrUX devuelve percentiles
y ventanas de usuarios reales: URL y origen se conservan separados; sin muestra
suficiente no se inventan métricas ni se sustituye INP por TBT de laboratorio.
Los datos históricos mantienen los periodos sin datos y no interpolan huecos.

La ejecución externa se realiza en el CLI de Central, una etapa por invocación:
`administrator/components/com_nicodewebmonitor/cli/quality.php`. El scheduler solo
crea trabajos; la petición de administrador no espera un navegador ni un cálculo
remoto largo. No se ejecutan Chrome/Node dentro del hosting de Joomla. Se admite
un JSON Lighthouse generado fuera del servidor, marcado como aportado por operador.

Solo URLs HTTPS de frontend del sitio registrado, sin credenciales, query ni
fragmento. No se permiten scripts de navegación, cookies, HTTP auth, cabeceras
personalizadas ni destinos de proveedor elegibles por payload. Las APIs tienen
orígenes fijos, TLS verificado, DNS público validado y pinning. La excepción de
timeout de 120 segundos está disponible únicamente a un cliente creado por código
en CLI; todos los transportes existentes conservan 30 segundos por defecto.

Antes de enviar se reserva identidad de trabajo y presupuesto. Una respuesta
perdida al crear una prueba de pago no repite el POST: conserva incertidumbre y
pausa la recurrencia. WPT/GTmetrix se consultan por identificadores validados, sin
seguir URLs de control recibidas del proveedor. Los GET de una prueba ya conocida
pueden reintentarse con espera acotada; nunca crean otra prueba. No se permite solapar otra selección para la misma página, proveedor, dispositivo
y ámbito mientras exista seguimiento pendiente. Cancelar trabajos
no enviados es distinto de pausar consultas de pruebas que ya existen fuera.

El informe normalizado conserva puntuaciones, métricas con unidades, condiciones,
fechas, recomendaciones y procedencia. No renderiza HTML del proveedor ni conserva
DOM, screenshots, cookies, cabeceras o trazas. Los informes de otro sitio/perfil
se rechazan. Cambiar motor, dispositivo, ubicación o configuración impide calcular
una regresión entre muestras incompatibles. Un informe no es auditoría WCAG ni
garantiza experiencia de todos los usuarios o funcionamiento de negocio.

## Fuentes de contrato contrastadas el 16/12/2026 y catálogos revalidados el 17/12/2026

- [PageSpeed Insights](https://developers.google.com/speed/docs/insights/v5/get-started) y [parámetros](https://developers.google.com/speed/docs/insights/v5/reference/pagespeedapi/runpagespeed).
- [CrUX](https://developer.chrome.com/docs/crux/api) y [CrUX History](https://developer.chrome.com/docs/crux/history-api): se usan sus APIs directas, sin depender de datos de campo embebidos en PSI que Google prevé retirar.
- [Lighthouse](https://github.com/GoogleChrome/lighthouse): laboratorio aislado con versión 13.8.0 y Node compatible; no se distribuye Node como dependencia de Joomla.
- [GTmetrix API 2.0](https://gtmetrix.com/api/docs/2.0/): API propia con créditos, ubicaciones/navegadores de la cuenta y perfiles explícitos. No descargar sus PDF de pago: el producto genera sus propios documentos.
- [WebPageTest API clásica](https://www.postman.com/realwebpagetest/webpagetest/documentation/9228aok/webpagetest-rest-api) y [transición de Catchpoint](https://docs.catchpoint.com/wpt/docs/webpagetest-faq): la API clásica sigue vigente hasta nuevo aviso según su fabricante. No añadir instancias privadas con endpoints arbitrarios.

Las claves/planes se configuran en la interfaz, no se incorporan a Git. Las pruebas
de contrato utilizan claves sintéticas y los ensayos del motor generan informes
reales de una página pública de ejemplo. PageSpeed anónimo devolvió 429 en el
laboratorio; no se atribuye ese rechazo a una auditoría correcta. La validación
contra cuentas reales CrUX/WPT/GTmetrix requiere las claves y planes correspondientes.

## Preparar el acceso

1. En cada **Conector → Calidad web**, permitir únicamente los servicios elegidos.
   CrUX del origen completo necesita además el permiso CrUX. Guardar confirmando.
2. En la ficha del sitio en Central, **Actualizar inventario**. Una denegación
   conocida impide preparar el plan; el ejecutor vuelve a consultar antes de cada paso.
3. En el toolbar de Central, **Calidad web → Configurar proveedores**. La configuración
   de cuentas corresponde al root global. PageSpeed admite clave opcional; CrUX
   requiere clave Google con las APIs correspondientes habilitadas. Las restricciones
   deben admitir llamadas del servidor; una clave limitada a referrers de navegador
   puede ser rechazada desde PHP.
4. WPT/GTmetrix: guardar la clave **con el proveedor desactivado**, consultar opciones
   de la cuenta, elegir ubicación/navegador para cada dispositivo y activarlo.
   Un plan sin navegador móvil apto no se convierte en un análisis móvil de escritorio.
   Renovar clave invalida el catálogo: desactivar, guardar, consultar y revisar de nuevo.
5. Configurar el límite diario de inicios por proveedor (1–1.000, día UTC). CrUX actual
   e histórico comparten límite. Es un contador conservador de inicios; no cotiza
   créditos ni devuelve una reserva tras un error. El proveedor aplica además su cuota.

No pegar claves en mensajes, documentación, Git o el Conector. El campo vacío conserva
la clave guardada; la casilla de retirada la elimina. No se vuelve a mostrar el secreto.

## Preparar la ejecución

En **Calidad web → Ejecutor de calidad**, copiar la ruta concreta de la instalación
y programarla **cada minuto en el hosting de Central**, con el PHP CLI de esa web:

```text
php "/ruta/a/joomla/administrator/components/com_nicodewebmonitor/cli/quality.php"
```

Necesita las mismas extensiones PHP y certificados CA válidos que el componente.
La pantalla muestra la última respuesta real del CLI y si es reciente (cinco minutos).
No deduce actividad de abrir la página ni considera que todos los análisis hayan
salido bien por recibir una señal. Una petición PageSpeed puede tardar dos minutos;
un lock excluye turnos simultáneos. No instalar navegadores en el alojamiento.

Para programación recurrente, preparar también el cron de Joomla y la tarea
**Nicode — Operaciones** desde Comprobaciones. Esta tarea reserva lotes; no ejecuta
un análisis largo dentro de una petición web. El CLI de calidad no sustituye los
ejecutores de mantenimiento del Conector ni autoriza actualizaciones.

## Analizar y consultar

- Entrar en un sitio → Calidad web → Páginas. La portada está disponible inicialmente;
  configurar hasta veinte rutas activas, con nombre y sin parámetros. Desactivar
  una página impide enviar trabajos antiguos todavía no iniciados para esa ruta.
- **Preparar análisis** elige páginas, proveedores, dispositivos y ámbitos CrUX.
  La entrada de cartera permite hasta veinte sitios. Un lote contiene hasta
  doscientas pruebas; la cola admite mil pendientes en total. Las selecciones de
  distintas páginas del directorio se revisan como lotes separados.
- **Revisar selección** presenta los destinos exactos, perfiles y número de pruebas
  que pueden consumir créditos. Confirmar genera una aprobación única de diez
  minutos: un doble envío de esa aprobación devuelve el mismo lote.
- **Pruebas y resultados** distingue en cola, solicitud en curso, espera, recogida,
  informe recibido, fallo, bloqueo, pausa, cancelación e incertidumbre. Solo se puede
  cancelar antes del envío. Pausar detiene nuevas consultas; no cancela ni reembolsa
  una prueba que el servicio ya aceptó.
- Una solicitud incierta no se repite automáticamente. Revisar la cuenta externa;
  si existe la prueba, vincular su identificador en el detalle. Solo se consulta
  mediante GET y se comprueba su página/dispositivo. Adjuntar un identificador no
  certifica sus condiciones ni habilita comparaciones automáticas. Archivar cierra
  seguimiento local; no demuestra que no haya habido consumo.
- **Historial** filtra fuente, dispositivo y clase de medición; veinticinco informes
  por página. El informe abre categorías y comprobaciones individuales, con quince
  recomendaciones por página. Fechas de medición, recepción y procedencia se conservan.
  Un JSON antiguo importado después no pasa a ser la medición más reciente.
  La espera automática al proveedor se acota a 24 horas; una consulta manual
  confirmada renueva el seguimiento del mismo identificador, sin crear otra prueba.
- Las variaciones exigen mismo proveedor, página/final URL, dispositivo, versión de
  motor y perfil verificable. No comparar fuentes diferentes como si fueran una
  serie continua. Los periodos CrUX sin muestra conservan huecos; el gráfico tiene
  tabla alternativa. Las ventanas se solapan: no sumarlas como muestras independientes.

## Programación, avisos y documentos

**Programación y alertas** por sitio admite modo manual, diario o semanal, hora,
zona IANA y día semanal. Guardar autoriza repetir la selección, incluidos créditos.
No recupera periodos anteriores ni repite uno ya reservado. Cambios en páginas,
cuenta, perfiles, actor o permisos pausan la autorización; revisarla de nuevo.
Pausar no cancela lotes ya solicitados.

Las alertas son optativas: umbral de rendimiento, caída en puntos entre observaciones
comparables y Core Web Vitals desfavorables. CrUX histórico no genera salud actual.
Errores, falta de muestra, informes incompletos o datos de más de diez días no
recuperan una incidencia. Usan los canales y silencios de incidencias del sitio.
Una importación de operador no sustituye los proveedores revisados de una política.

**Importar Lighthouse** recibe JSON (máximo ocho MiB; el límite PHP del hosting puede
ser inferior) y detecta el dispositivo del informe. Necesita página activa y permiso
de importación fresco. Se acepta LHR o envoltura lighthouseResult de PSI; solo se
guarda la normalización, etiquetada como aportación de operador. El mismo JSON no
crea observaciones duplicadas. No se ejecutan scripts ni se extraen archivos.

El detalle y el historial exportan **JSON/CSV/HTML/PDF**, hasta veinte informes por
selección y cinco en PDF, usando documentos propios offline y diseños privados del
autor. HTML/PDF incluyen hasta cien recomendaciones por informe; JSON conserva todo
lo normalizado. CSV protege fórmulas. El diseñador general admite un bloque optativo
de última observación de calidad, condicionado a nwm.quality en ese sitio.

Retención: noventa días desde recepción, máximo mil informes por sitio. Se conserva
la evidencia de trabajos inciertos; retirar el sitio elimina sus páginas, trabajos,
informes y políticas, sin retirar las cuentas globales ni afectar al otro paquete.
Desinstalar Central pausa recurrencias y consultas, cancela solicitudes no enviadas
y desactiva proveedores; reinstalar no recupera consentimiento de gasto automáticamente.
