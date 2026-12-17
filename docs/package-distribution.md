# Distribuir paquetes desde Central

Nicode Web Monitor **1.2.0-dev.16**, desarrollo previo a beta. Este recorrido instala
extensiones nuevas o actualiza su identidad exacta mediante el instalador de Joomla.
No sustituye una prueba funcional ni convierte un paquete de terceros en código seguro.

## Recorrido

1. Instala los dos `pkg_` actuales. En cada Conector permite **Instalar y distribuir
   paquetes aprobados** y acepta esa autorización en Central → sitio → Conexión.
   Tiene credencial y ACL propias, distintas del inventario y de actualizar extensiones.
2. Prepara almacenamiento privado, recuperación y ausencia de otros escritores en
   Conector → Ventana de mantenimiento. Joomla y las actualizaciones habituales usan
   quince minutos. La distribución permite elegir localmente quince minutos, una hora
   o cuatro horas. Central no puede ampliar esa autorización. Mantén las condiciones
   durante toda la ventana elegida; offline no detiene otros procesos.
3. Configura el comando CLI mostrado en Conector, con el PHP de esa web, y la tarea
   de trabajos de Central con su cron. Revisa también el PHP y los módulos del CLI.
4. Central → **Paquetes → Añadir paquete**: un superusuario sube el ZIP original,
   identifica la versión y declara los requisitos publicados por su proveedor.
   El archivo se analiza y queda pendiente: abre su [revisión de código](package-code-review.md),
   comprueba avisos/cobertura y aprueba el ZIP exacto en otro paso. Un análisis
   incompleto o una firma crítica bloquean la distribución. La aprobación reconoce
   que el instalador puede ejecutar código PHP. Las claves
   comerciales y la configuración de los sitios no se copian al catálogo.
5. Elige todos los sitios autorizados o una selección concreta y un piloto incluido
   en ella. Se guarda una lista fija; los sitios añadidos después no entran en el lote.
6. Prepara las revisiones por sitio. La tarea continúa en segundo plano; el botón de
   revisión permite avanzar manualmente. Preparar descarga e inspecciona, no instala.
7. Revisa los destinos y confirma los planes listos. Los demás quedan excluidos.
   La confirmación queda ligada al archivo, requisitos y estado observado de cada sitio.
8. Antes de encolar se cumplen las protecciones de copia del destino. [Configurar copias previas y páginas](deployment-protection.md). El Conector del piloto ejecuta mediante CLI y otro proceso verifica versiones,
   propietarios y esquema. Las páginas exigidas deben pasar después de esa verificación. Comprueba frontend, administrador y funciones reales del
   piloto antes de confirmar la continuación de los demás.
9. Se distribuye de forma secuencial. Un fallo, bloqueo o incertidumbre detiene la
   continuación. No se fuerza una reinstalación ni se repiten scripts de instalación.

## Qué se comprueba

- Identidad de componente, módulo, plugin, plantilla, biblioteca o paquete; versión
  superior cuando ya existe. Versiones iguales, retrocesos, identidades duplicadas y
  extensiones protegidas quedan bloqueados.
- Propiedad nativa de los paquetes y sus hijos. No se adopta una extensión ajena,
  actualiza aisladamente un hijo ni elimina otro que no figure en la revisión.
- Joomla y PHP dentro de los intervalos declarados, MySQL/MariaDB, mínimo y máximo exclusivo opcional,
  módulos PHP exigidos, esquema comprobable sin errores y margen de espacio.
- Requisitos estáticos interpretables del manifiesto, dependencias y conflictos
  declarados. Un contrato de dependencias desconocido bloquea la inspección.
- Baseline de identidades, versiones, propietarios, protección y activación del
  inventario completo. Cambiarlo invalida la ejecución del plan anterior.
- Misma autorización local que preparó la operación: renovar el permiso no revive
  automáticamente una cola creada con la autorización anterior.
- Rutas del ZIP, duplicados, colisiones, archivos especiales, cifrado, entidades XML,
  identidad de hijos y límites de tamaño antes de extraer o ejecutar PHP.

Los intervalos máximos de Joomla/PHP y de la base de datos son exclusivos.
Los máximos de MySQL/MariaDB pueden omitirse solo si el fabricante no fija límite. Una versión futura o una
compatibilidad no declarada no se considera admitida. Se distinguen MySQL y MariaDB;
sus números de versión no son intercambiables.

Esto comprueba contratos declarados y coherencia técnica. No descubre todas las
dependencias que un proveedor haya escrito únicamente en PHP, ni demuestra que
plantillas, overrides, consultas personalizadas o reglas de negocio funcionen tras
el cambio. Los scripts de terceros solo se ejecutan después de la confirmación.

## Declarar dependencias y conflictos

El formulario avanzado acepta listas JSON. Ejemplo de dependencia:

```json
[
  {
    "identity": {"type":"component","element":"com_ejemplo","folder":"","client_id":1},
    "min":"2.0.0",
    "max":"3.0.0"
  }
]
```

El máximo es exclusivo; un límite vacío no impone ese extremo. Las dependencias se
evalúan contra las versiones que resultarían del plan; los conflictos bloquean las
identidades instaladas dentro del intervalo indicado. Un plugin añade su grupo en
`folder`. No se admiten comandos, rutas ni código en la ficha. Para paquetes sin
restricciones adicionales, ambas listas son `[]`; no inventar requisitos de proveedor.

## Transporte, recuperación y límites

El archivo se conserva fuera del webroot, con nombre aleatorio, cuota y hash. Solo
un superusuario de Central puede aprobarlo. Cada destino recibe un enlace temporal
con credencial exclusiva en cabecera, guardada como hash. Se cierra al confirmar la
preparación. El Conector solo descarga desde el Central ya vinculado, por HTTPS
verificado y destino público fijado; no hay redirecciones ni URLs de descarga libres.
La automonitorización utiliza una copia local interna, sin HTTP ni DNS a sí misma.

Antes de ejecutar se comprueban de nuevo archivo, autorización, ventana, modo offline
y plan. La reserva se registra antes del instalador. Una caída o respuesta perdida
exige leer el mismo resultado; no borres diarios ni gates para forzar otra ejecución.
Cancelar retira pendientes y colas aún no reservadas; no revierte código ya iniciado.
Una instalación bloqueada antes de empezar puede cancelarse y prepararse de nuevo.

Límites actuales: ZIP de 64 MiB, presupuesto expandido de 128 MiB, catálogo de hasta
veinte archivos y 512 MiB, hasta mil destinos por lote y veinticinco filas por página
de resultados. Son límites de protección, no capacidad de carga certificada. La
ejecución secuencial y la caducidad pueden exigir dividir lotes o renovar ventanas
locales antes de preparar; renovar una ventana no revive planes ya caducados.
Cancela sus pendientes y crea otro lote para los destinos restantes. No equivale
a instalar mil sitios simultáneamente.

El catálogo admite versiones numéricas estables. Las prereleases de Nicode se
instalan/actualizan mediante los paquetes completos y canales nativos de Joomla;
no se presentan como paquetes estables de este catálogo.

Los paquetes anidados, identidades o formatos no reconocidos, paquetes de idioma y
extensiones de tipo `file` se rechazan. El núcleo de Joomla utiliza su flujo específico.
No hay desinstalación masiva ni sobrescritura forzada. Las licencias y requisitos
comerciales corresponden al propietario de cada instalación.

Retira archivos del catálogo desde su gestión cuando no haya operaciones inciertas
ni enlaces activos. Se conservan el historial y los hashes. El CLI no es una API de
comandos remotos. No hay rollback automático; la copia recuperable completa sigue
siendo una condición local. Consulta [recuperación](recovery.txt) y
[verificación vigente](verification.txt) antes de usar escrituras fuera de laboratorio.
