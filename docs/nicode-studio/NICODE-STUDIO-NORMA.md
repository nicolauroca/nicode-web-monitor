# Nicode Studio — Normativa transversal de producto

**Versión 1.0.0 · 8 de diciembre de 2026 · Vigente.**
Responsable de la marca: Nicolau Roca. Nombre en texto: **Nicode Studio**.

Este documento es la referencia normativa para diseñar y desarrollar productos,
componentes, módulos, plugins y otras extensiones de Nicode Studio. Puede entregarse
por sí solo a otro agente. El ZIP de la misma versión añade los recursos originales,
plantillas y documentos de apoyo necesarios para implementar la identidad.

Fuente mantenida: https://github.com/nicolauroca/nicode-web-monitor/tree/main/docs/nicode-studio
Entrega congelada: https://github.com/nicolauroca/nicode-web-monitor/releases/tag/nicode-studio-normativa-v1.0.0

La versión de esta norma es independiente de las versiones y fases de los productos.
Utilizarla no convierte un producto en estable ni acredita una auditoría de seguridad
o accesibilidad. El repositorio indicado aloja sus fuentes; el paquete se utiliza
de forma autónoma y no requiere instalar Nicode Web Monitor.

## 1. Autoridad, alcance y aplicación

Leer esta norma antes de diseñar. Respetar las instrucciones de mayor prioridad
del entorno y el encargo explícito del usuario. Una decisión posterior del
propietario puede introducir una excepción; documentarla en el proyecto con su
motivo y alcance. No transformarla silenciosamente en una nueva regla corporativa.

Este documento recoge las decisiones transversales. El manual de marca original
1.0 amplía el uso de recursos, soportes y lenguaje. Para la distribución de
identidades en administración se aplica esta norma: producto a la izquierda y
firma del estudio a la derecha. Los ejemplos de un producto son referencias,
no requisitos funcionales para todos los demás.

La norma no autoriza por sí misma publicaciones, despliegues, mensajes a terceros,
campañas, compras o cambios fuera del encargo. Tampoco sustituye las reglas de
seguridad, licencias y permisos del proyecto anfitrión.

| Tipo de entrega | Aplicar |
| --- | --- |
| Componente administrator de Joomla | Toda la identidad, barra de herramientas nativa, franja común, navegación, formularios y revisión de interfaz. |
| Plugin o módulo con pantalla administrativa propia | Normas de interfaz en esa pantalla; respetar los controles y permisos nativos del anfitrión. |
| Plugin configurado desde el editor nativo de Joomla | Identidad, nombres, opciones, ayuda y mensajes; conservar el editor nativo. No añadir una pantalla o franja solo para mostrar la marca. |
| Frontend o módulo público | Marca y usabilidad adaptadas al contexto; respetar la identidad del sitio y el encargo. La toolbar administrator y la franja de 56 px no son obligatorias aquí. |
| API, tarea, consola o plugin sin interfaz | Identificación, permisos, mensajes, documentación, versiones y diagnóstico. No insertar elementos visuales en JSON, CSV o salidas de máquina. |
| Instalador y actualizaciones | Nombres, requisitos, mensajes claros, fases y resultado real. Utilizar el instalador del sistema anfitrión. |
| Correo o documento diseñado | Identidad y legibilidad adaptadas al medio; consultar el manual de marca incluido. No reproducir la interfaz administrator. |

Si una regla no corresponde al soporte, registrar «No aplica» y la razón en la
revisión de entrega. No forzar todos los soportes a compartir la misma distribución.

## 2. Identidad de producto y firma del estudio

- Cada producto mantiene su nombre e icono propios. Las funciones de un mismo
  producto pueden compartir icono y distinguirse con el nombre de la sección.
- En la franja administrator: icono, nombre del producto y sección a la izquierda;
  firma **Nicode Studio** con su símbolo original al extremo derecho.
- El símbolo del estudio identifica a su creador; no sustituye al icono del producto.
- Utilizar los SVG/PNG originales Enlace v6. No deformar, recolorear, redibujar,
  añadir círculos decorativos ni generar otra versión del logo con IA.
- Nombre textual: Nicode Studio. El logotipo trazado en los archivos conserva
  sus minúsculas originales; no reconstruirlo escribiendo el nombre con una fuente.
- Área libre del símbolo: al menos el 25 % de su ancho por cada lado. Isotipo
  desde 24 px; para 16 px existe el favicon simplificado del paquete original.
- Mantener una firma discreta, con enlaces útiles para el producto. No añadir
  publicidad, eslóganes, contactos o enlaces comerciales no acordados.
- No inventar nombres comerciales, testimonios, métricas, certificaciones o
  relaciones con Joomla u otras marcas. La identidad diferenciada de un nuevo
  producto debe estar contemplada en su encargo o acordada con el propietario.

## 3. Base visual y recursos

Fuente: **Sora**, local, con fallback Arial/Helvetica/sans-serif. Dentro de interfaces
embebidas usar el nombre CSS `Nicode Sora` para evitar colisiones. Mantener el
ámbito del producto; no imponer la fuente o paleta a toda la aplicación anfitriona.

| Función | Referencia |
| --- | --- |
| Acción principal / hover | `#7023DF` / `#5216AC` |
| Texto principal / secundario | `#201429` / `#62586B` |
| Superficies / divisor | `#FFFFFF`, `#F5F3F8` / `#E1DCE7` |
| Borde de control | `#817687` |
| Franja oscura | `#1C0D29` |
| Texto secundario / acento sobre oscuro | `#DDD0E8` / `#C495FF` |

Usar tokens por función y una escala coherente de tipografía, espacios, controles
y bordes. Los títulos de portada no se trasladan a tablas o paneles. Mantener
verde, ámbar y rojo para estados semánticos, con texto; el violeta identifica acciones.

Comprobar el modo oscuro con superficies propias, sin invertir automáticamente
el logo. Los recursos corporativos conservan su geometría y colores originales.
Evitar dependencias externas solo para servir la fuente, firma o iconos del producto.

## 4. Composición administrator de Joomla

- Todo componente utiliza el **100 % del ancho útil disponible**. Respetar menú,
  márgenes, avisos y cabecera de Joomla. No usar 100vw para invadir el anfitrión.
- El menú principal y las acciones generales se registran en la **barra de
  herramientas nativa de Joomla**, con iconos, permisos y sección actual.
- Debajo empieza el componente con la franja común: **56 px**, una sola línea,
  ancho completo y al ras del inicio de su raíz, sin portada ni eslogan.
- La franja contiene identidad del producto, versión/fase y enlaces útiles,
  terminando en la firma Nicode Studio. No duplicar el menú principal dentro.
- Icono del producto: 24 px. Símbolo del estudio: 24 px dentro de una caja de
  36 px con 6 px libres por lado. Un único h1 identifica producto y sección.
- En pantallas estrechas los enlaces y versión pasan a un menú accesible.
  Se conserva el símbolo del estudio al extremo derecho; su nombre sigue
  disponible de forma accesible aunque se oculte su etiqueta visual.
- Conservar el nombre completo accesible cuando el espacio obliga a una elipsis.
  El menú desplegado no puede provocar desbordamiento horizontal.
- Contenido con relleno de referencia de 24 px y 16 px en móvil. El ancho completo
  del componente admite formularios y textos con una medida cómoda de lectura.
- No fijar una franja corporativa sobre la cabecera o los avisos globales de Joomla.
  CSS y JavaScript se limitan al ámbito propio.

## 5. Navegación cómoda por niveles

Cada pantalla responde: **dónde estoy, qué puedo hacer y cómo vuelvo**.
Tiene un objetivo principal y muestra primero lo esencial para decidir el siguiente paso.

Recorrido de referencia: **directorio → ficha → sección → detalle o tarea → volver**.
Omitir niveles que no aporten nada; no encadenar menús para una acción sencilla.

- Resúmenes breves con información clave. Entrar sustituye el contenido por el
  detalle seleccionado; no apilar fichas debajo de listados.
- Separar configuración, permisos, operaciones delicadas y herramientas que
  constituyan tareas distintas. Los desplegables sirven para detalles opcionales
  de la tarea actual, no como sustituto de toda la navegación.
- Migas y enlace Volver explícito al padre conocido, también al abrir un enlace
  directo. Mantener operativos Atrás/Adelante y direcciones propias por sección.
- Conservar búsqueda, filtros y paginación al regresar cuando el navegador lo
  permita. Limpiar restablece el contexto; una selección explícita tiene prioridad.
- En listados grandes, paginar y ordenar sin limitar la búsqueda a la página visible.
  Mostrar cuántos resultados existen y dónde se encuentra la persona.
- Una dirección desconocida ofrece una salida útil; no abre otra ficha o formulario.
- Navegar mediante GET no guarda ni ejecuta operaciones. Las escrituras utilizan
  el mecanismo seguro del anfitrión y retornan al contexto de la tarea.

## 6. Controles, formularios y edición

Usar nombres e iconos consistentes y verbos concretos: Guardar, Guardar y cerrar,
Cancelar, Eliminar, Desconectar y Revocar expresan efectos distintos. Una acción
principal clara por contexto, con acciones secundarias y delicadas diferenciadas.

Etiquetas visibles, requisitos identificados y ejemplos donde ayuden. Validación
junto al campo; conservar lo introducido de forma segura ante errores. No
sustituir una causa conocida por un mensaje genérico ni mostrar consultas o trazas.

Agrupar campos relacionados. Un formulario puede guardar una decisión coherente
con varios campos; no fragmentarlo en pasos innecesarios. Separar funciones avanzadas
y ayudar a descubrirlas cuando se necesiten.

Con cambios de configuración sin guardar, permitir quedarse o confirmar su descarte.
Guardar no debe pedir otra confirmación de salida. No guardar silenciosamente ni
conservar secretos como borradores del navegador. La protección de cliente es una
mejora progresiva; documentar su alcance cuando JavaScript no esté disponible.

## 7. Estados, mensajes, ayuda y acciones delicadas

Separar Sin configurar, En curso, Completado, Fallido, Desactivado, Sin datos y
Pendiente de verificar. **Verde solo ante un resultado confirmado.** Ausencia,
denegación, caducidad o respuesta perdida no equivalen a éxito.

Indicar qué ha ocurrido, qué se conserva y qué puede hacerse después. Un resultado
incierto requiere comprobación antes de repetir efectos. No prometer disponibilidad,
seguridad, envío, copia o actualización sin la evidencia correspondiente.

Confirmaciones proporcionales: objeto afectado, consecuencia y autorización explícita
cuando corresponda. Los avisos esenciales están visibles antes de ejecutar; la
explicación ampliada puede estar en ayuda (i) accesible por teclado y móvil.
No pedir confirmación para toda navegación.

La documentación se encuentra en la ubicación común. Mostrar fecha, zona horaria,
unidades y antigüedad de los datos donde cambien su interpretación. Las etiquetas
Preparado, Revisado, Ejecutado y Publicado no son intercambiables.

## 8. Instalación, permisos y seguridad de interfaz

Instalar desde los paquetes del producto mediante el mecanismo del anfitrión.
Comprobar requisitos antes de cambios parciales y ofrecer un diagnóstico accionable.
Valores iniciales razonables y primeros pasos breves. No exigir UUID, hashes,
selección de IP u otros parámetros internos para el uso habitual.

Respetar las ACL. Ver no concede permiso para configurar o ejecutar. Ocultar un
botón no sustituye la autorización, validación y protección CSRF del servidor.
Validar destinos y datos no confiables, escapar la salida y preservar la verificación
HTTPS cuando exista comunicación de red. No añadir atajos inseguros de conveniencia.

Identificar el alcance de cada permiso y consentimiento. Diagnósticos y registros
sin secretos; exportaciones revisadas antes de compartir. No incluir credenciales,
inventarios privados, bases de datos o entornos de prueba en repositorios o paquetes.

Cada extensión instala sus propios recursos de interfaz. No introducir un plugin
global obligatorio solo para compartir marca o CSS. Una dependencia funcional
real debe justificarse, declararse y revisarse como parte del producto.

## 9. Accesibilidad y adaptación al soporte

Diseñar para teclado, foco visible, zoom, nombres largos, móvil y modo oscuro.
Objetivo de contraste: 4,5:1 en texto habitual y 3:1 en texto grande. No depender
únicamente del color, hover, animaciones o iconos. Etiquetar acciones y estados;
imágenes decorativas con alt vacío e informativas con un nombre adecuado.

Revisar 1440, 390 y 320 px en interfaces web y los tamaños reales del soporte.
Áreas táctiles cómodas, con referencia práctica de 44 px cuando el entorno lo permita.
Respetar reducción de movimiento y preferencias de accesibilidad del anfitrión.

Frontend: adaptar jerarquía e identidad al sitio, con estilos acotados. Correos:
lectura en una columna, texto alternativo, imágenes originales y fallback tipográfico;
no depender de scripts o SVG embebidos para comunicar. Documentos: estructura,
texto seleccionable, enlaces y datos fechados. JSON/CSV/CLI: conservar formatos
utilizables por máquinas; no insertar decoración que los altere.

## 10. Versiones, documentación y revisión de entrega

Mostrar la fase real de cada producto: desarrollo, beta o estable. La norma tiene
su propia versión y no obliga a que todos los productos estén en la misma fase.
Mantener instrucciones, ayuda, requisitos y notas de cambios coherentes con el código.
Retirar guías obsoletas de la documentación activa; conservar historia en Git.

Registrar en cada proyecto la versión adoptada de esta norma y las excepciones
acordadas. Revisar identidad, navegación, formularios, permisos, estados, recursos,
soportes y empaquetado. Pruebas proporcionales al cambio y evidencia real: una
plantilla o una paleta no certifican el cumplimiento completo de un producto.

El paquete incluye barras, tokens y protección de borradores como referencias
reutilizables, no un SDK completo de todos los controles o de lógica de negocio.
La integración debe validarse en el entorno de cada producto.

## Uso de esta entrega

Para un agente: entregar preferentemente el ZIP y pedirle que lea primero
`EMPEZAR-AQUI.md` y esta norma. Si solo se entrega este Markdown, aplicar sus reglas;
solicitar los recursos originales antes de reproducir el logo, sin inventar sustitutos.

El ZIP contiene el manual de marca, logos, fuentes/licencias, integración Joomla,
plantillas, instrucciones para agentes y una lista de revisión. Funciona sin
consultar el repositorio ni acceder al proyecto Web Monitor.

Esta entrega 1.0.0 queda congelada. Las revisiones siguientes tendrán nueva versión
y registro de cambios; los proyectos adoptarán explícitamente la que corresponda.
La fuente mantenida puede evolucionar. Usar la descarga de la versión elegida para
obtener un resultado reproducible, no una copia mutable de «lo último».
