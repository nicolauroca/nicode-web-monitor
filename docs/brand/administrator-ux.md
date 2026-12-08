# Experiencia común de administración — Nicode Studio

Referencia normativa: [Nicode Studio — Normativa transversal](../nicode-studio/NICODE-STUDIO-NORMA.md).
Esta guía desarrolla los patrones y su aplicación actual en Web Monitor. Para
compartirlos con otro proyecto, utilizar la entrega portátil de aquella versión.

Norma vigente para componentes administrator. Complementa el
[manual de marca](MANUAL-NICODE-STUDIO.md) y el
[patrón de barras e identidad](administrator-shell.md). Se aplica a Web Monitor
y a futuras extensiones, sin sustituir el comportamiento nativo de Joomla.

## Navegación por niveles

Cada pantalla responde con claridad: **dónde estoy, qué puedo hacer y cómo vuelvo**.
Una pantalla tiene un objetivo principal. El resumen ayuda a decidir dónde entrar;
la información completa y las operaciones aparecen en su sección correspondiente.

Recorrido de referencia: **directorio → ficha → sección → detalle o tarea**.
No todos los productos necesitan todos los niveles: una instalación sencilla
puede empezar directamente en su estado y ofrecer acceso a sus ajustes.

- Menú principal y acciones generales en el toolbar nativo de Joomla. Marca de
  sección actual y enlaces filtrados por permisos. No duplicar ese menú debajo.
- Migas para identificar la ruta y subir de nivel. Un enlace Volver explícito
  lleva al padre conocido, también cuando se entra mediante un enlace directo.
- Direcciones GET propias para cada sección; Atrás/Adelante del navegador siguen
  el recorrido real. GET navega o consulta: no guarda ni ejecuta operaciones.
- Conservar búsqueda/filtros al regresar a un listado cuando el navegador lo
  permita; Limpiar los restablece de forma explícita. Una selección indicada en
  un enlace directo tiene prioridad sobre el contexto recordado.
- Una dirección desconocida muestra Sección no disponible y una salida útil.
  No sustituirla silenciosamente por otra ficha o formulario.
- Cambiar de sección sustituye el contenido de la vista. No apilar fichas debajo
  de listados ni abrir todas las herramientas o formularios en una sola página.
- Evitar niveles artificiales: la información habitual debe encontrarse con
  pocos pasos, sin encadenar menús para llegar a una acción sencilla.

## Densidad y lectura

El componente ocupa todo el ancho útil; textos, formularios y acciones mantienen
medidas cómodas de lectura. Aprovechar columnas solo si conservan un orden claro
al apilarse en móvil. Nunca comprimir una tabla completa hasta volverla ilegible.

Mostrar primero estado, información clave y siguiente acción. Descripciones
breves; ayuda ampliada junto a su concepto. Separar tareas diferentes mediante
páginas y usar desplegables para detalles opcionales dentro de una misma tarea.
Los avisos esenciales están visibles antes de confirmar la operación.

Una página de permisos puede contener varios campos relacionados y guardarse
como una decisión coherente. Agruparlos con títulos y espacios, sin fragmentar
innecesariamente el guardado. No añadir paneles de conexión, revocación y
mantenimiento a ese mismo formulario.

## Patrones comunes

| Patrón | Contenido y salida |
| --- | --- |
| Directorio | Identidad, señales clave, búsqueda/filtros y acceso a la ficha. |
| Ficha | Resumen del elemento seleccionado y acceso a sus secciones. |
| Sección | Una categoría de información o herramienta, con ruta al padre. |
| Formulario | Una intención de edición, campos agrupados y acción de guardar clara. |
| Asistente | Pasos breves cuando existe una secuencia real, con requisitos y resultado. |
| Resultado | Qué se ha confirmado, qué sigue pendiente y siguiente paso disponible. |

En directorios que crezcan, incorporar paginación y ordenación conservando los
filtros y el contexto de regreso. La paginación no debe limitar la búsqueda solo
a las filas visibles ni ocultar la existencia de resultados en otras páginas.

## Acciones, formularios y mensajes

Usar verbos concretos y consistentes. Guardar guarda; Cancelar abandona una edición;
Eliminar y Revocar describen efectos diferentes. No usar un botón genérico «Aceptar»
para ocultar el efecto real. Prioridad visual clara y acciones delicadas separadas.

Etiquetas visibles y ejemplos útiles. Errores junto al campo y resultado de la
operación comprensible. Un fallo no debe fingir éxito, perder silenciosamente lo
escrito ni mostrar consultas o trazas técnicas. Los códigos de diagnóstico se
ofrecen como apoyo, sin sustituir las instrucciones de recuperación.

Confirmar acciones según su efecto: objeto afectado, consecuencia y autorización
explícita cuando corresponda. No pedir confirmación para toda navegación. Con
cambios de configuración sin guardar, avisar antes de salir y permitir quedarse.
No guardar automáticamente ni conservar secretos como borradores del navegador.
Los formularios y sus permisos/CSRF se validan siempre en el servidor.

## Estados y ayuda

Separar Sin configurar, En curso, Completado, Fallido, Desactivado, Sin datos y
Pendiente de verificar. Verde solo ante un resultado confirmado; ausencia de
datos, denegación de consulta o caducidad nunca equivalen a éxito. Añadir texto
e iconos para que el significado no dependa únicamente del color.

Documentación en la ubicación común de la franja. Ayuda (i) accesible por teclado
y móvil cuando ahorre espacio. Fechas, zona horaria, unidades y antigüedad de los
datos explícitas donde cambien su interpretación. El estado de una conexión no
se presenta como disponibilidad o salud de un sitio.

## Accesibilidad, configuración y entrega

Reutilizar tipografía, colores, controles, espacios y foco de la marca. Revisar
teclado, zoom, nombres largos, modo oscuro y 1440/390/320 px. Los iconos de producto
y firma del estudio tienen funciones distintas y no reemplazan etiquetas de acción.

Valores iniciales razonables, comprobación de requisitos y funciones avanzadas
separadas. No exigir UUID, hashes o parámetros internos para el uso habitual.
Respetar las ACL de Joomla: ver un estado no concede permiso para modificarlo.

Mantener versión y fase de desarrollo visibles, documentación actualizada y
paquetes instalables identificables. Diagnósticos sin secretos. Recursos comunes
versionados en las fuentes y copias independientes en cada paquete; no exigir
un plugin adicional del estudio únicamente para compartir la interfaz.

## Aplicación vigente y comprobación

Central sigue directorio → sitio → sección → categoría/herramienta. Con JavaScript
recuerda búsqueda y filtros en sessionStorage, separados por ruta administrativa
y pestaña. Solo guarda esos valores de interfaz, sin inventarios ni credenciales.
Limpiar restablece el contexto; si el almacenamiento no está disponible, los
filtros siguen funcionando. Sin JS se conserva el filtro de prioridad GET.

Conector tiene páginas independientes de Conexión, Permisos de consulta, Accesos
y Avanzado. Las secundarias muestran migas y Volver a la conexión. Guardar permisos
retorna mediante 303 a su propia página; revocar conserva CSRF, permisos y checkbox.
Los bloques de revocación se abren dentro de Accesos, no en la pantalla de estado.

`tools/brand/admin-navigation.js` aplica protección de borradores únicamente a
formularios marcados `data-nicode-dirty`. Compara campos editables en memoria;
excluye ocultos, contraseñas y botones. No utiliza almacenamiento persistente,
no envía datos ni modifica el guardado. Permite cancelar la salida o confirmar
el descarte, y utiliza el aviso nativo al recargar/cerrar. Sin JavaScript se
mantienen los formularios; hay que guardar antes de salir y no aparece ese aviso.

Antes de entregar: recorrer el alta, entrar/salir de secciones, usar Atrás y un
enlace directo, cancelar un descarte, guardar una edición y comprobar una acción
sin confirmación. Verificar que la sección elegida muestra únicamente su tarea,
que la navegación no produce escrituras y que se mantiene el alcance de cada ACL.
