# Revisar el código de un paquete antes de distribuirlo

**Nicode Web Monitor 1.2.0-dev.17 · desarrollo previo a beta.** Central incorpora
un analizador estático propio, léxico y acotado. Lee los archivos del ZIP como
datos: no los extrae en Joomla ni carga PHP, autoloaders, configuración o scripts
del proveedor. Tampoco envía el paquete a un servicio externo.

## Recorrido

1. **Paquetes → Añadir paquete.** Un superusuario sube el ZIP original, declara
   procedencia/requisitos y confirma almacenamiento privado. El archivo queda
   **pendiente de aprobación**. Subirlo no permite distribuirlo.
2. Se abre una ficha independiente de revisión. Muestra cobertura y contadores;
   los avisos se separan en «Requieren revisión», «Informativos» y «Todos», con
   veinte resultados por página. Cada aviso identifica archivo, línea cuando
   puede determinarse, regla, gravedad y repeticiones; no muestra código o secretos.
   `hijo.zip!/archivo.php` señala un archivo dentro de un ZIP hijo.
3. Revisa los avisos con el proveedor. Pueden describir funciones legítimas. Los
   de gravedad alta o «Revisar» requieren una aceptación adicional desmarcada.
   Un análisis incompleto o una firma crítica **no pueden aprobarse**, ni por root.
4. **Aprobar archivo revisado** exige otra confirmación y su huella exacta. Central
   verifica otra vez los bytes y repite el análisis antes de registrar cuenta,
   fecha, versión del motor y revisión aceptada. Repetir esa misma aprobación
   conserva el recibo original.
5. Solo entonces aparece **Elegir destinos y revisar compatibilidad**. Sigue el
   [recorrido de distribución](package-distribution.md): sitios fijos, requisitos,
   copias, planes, confirmación por destino, piloto, CLI y comprobación posterior.

El catálogo permite entrar en la revisión o retirar un archivo pendiente sin
operaciones. No se puede iniciar un lote ni descargar un paquete mediante una
concesión de distribución si carece de revisión y aprobación válidas. Este análisis
corresponde a ZIP subidos al catálogo de Central; no intercepta instalaciones
manuales de Joomla ni añade análisis a todas las ofertas de proveedores.

## Qué detecta el motor 1.0.0

| Señal | Interpretación |
| --- | --- |
| PHP `eval`, PHP en imágenes | Revisión de alto riesgo; puede haber falsos positivos. |
| Procesos del servidor, comillas invertidas, deserialización | Requiere revisión; no equivale por sí solo a malware. |
| Conexiones de red y escritura/retirada de archivos | Información sobre funciones habituales de instaladores/extensiones. |
| JavaScript decodificado y ejecutado | Indicador heurístico para revisar. |
| SQL `DROP TABLE/DATABASE` o `TRUNCATE` | Revisión de una sentencia potencialmente destructiva; puede ser un desinstalador legítimo. |
| Firma EICAR | Bloqueo crítico de la cadena de prueba antivirus; no se presenta como infección real. |

PHP se tokeniza sin ejecutar ni exigir que pase el parser de la versión del
servidor. Se omiten comentarios y cadenas al reconocer llamadas PHP; las llamadas
con nombre de método se distinguen de funciones globales. JavaScript y SQL usan
patrones acotados, sin análisis semántico completo. Algunas posiciones son
aproximadas (línea 1), indicadas como localización de archivo.

## Cobertura y límites

La cobertura completa significa que terminó el recorrido del **contrato de este
motor**, no que se haya demostrado seguridad o compatibilidad del código:

- Código reconocido: PHP/phtml/inc, JavaScript/mjs/cjs y SQL. También se busca PHP
  explícito y la firma de prueba en otros archivos pequeños. Los binarios y archivos
  no reconocidos no reciben una auditoría semántica; los no reconocidos grandes
  se cuentan como no código y no se leen para buscar esas señales.
- Hasta 512 KiB por archivo de código, 32 MiB de lectura y 12 segundos por análisis;
  100.000 tokens por archivo PHP, 12.000 archivos y 500 avisos almacenados. Las
  rutas del informe se limitan a 300 bytes y los motivos de cobertura a 100.
- Inspección de ZIP hijo a un nivel. Un archivo ejecutable PHAR o mayor anidación
  queda como cobertura incompleta. Continúan los límites del ZIP seguro: 64 MiB
  comprimidos por archivo, entradas/rutas válidas, sin enlaces ni cifrado y hasta
  128 MiB expandidos agregados. No se extrae su contenido.
- Etiquetas PHP cortas reales dependientes de configuración dejan la cobertura
  incompleta; los ejemplos dentro de comentarios/cadenas PHP no se tratan como
  etiquetas ejecutables. El estado no se convierte en «limpio» por un límite.

Ante bloqueo, consigue un archivo admitido y revisable del proveedor o resuelve
el recurso que limita el análisis y vuelve a subirlo. No hay un botón para saltar
la cobertura ni la señal crítica. Un cambio de bytes, informe o versión del motor
invalida la revisión anterior. Los paquetes de anteriores versiones de desarrollo
sin este contrato deben subirse y revisarse de nuevo; no se convierten en aprobados
mediante una capa de compatibilidad.

Este motor no sustituye PHPStan, PHPCS, pruebas funcionales, un antivirus mantenido,
revisión de dependencias no declaradas, licencia, auditoría de seguridad ni revisión
humana. No analiza todas las formas de ofuscación, flujo de datos o ejecución
dinámica. Un ZIP sin avisos puede contener defectos o código malicioso. La
[seguridad recurrente del sitio instalado](security-monitoring.md) es otra función,
con autorización y cobertura propias.

## Pruebas

`php tests/package_code_review.php dist/pkg_nicodemonitor-1.2.0-dev.17.zip`
comprueba reglas, falsos positivos básicos, límites, anidación y ausencia de
ejecución. La cadena EICAR se prueba en memoria para que el antivirus del equipo
no tenga que almacenar/quitar una muestra.

`deployment_campaigns.php` añade permisos/aprobación/riesgos/cobertura/bytes reales
a su fixture marcado desechable. `onboarding_http.py --deployment-tests` recorre
la revisión, aprobación, selección, piloto, instalación CLI real del plugin
sintético y retirada, con y sin JavaScript en escritorio. El diseño se comprueba
también en móvil; Atum necesita JavaScript para recoger su toolbar y operar en
pantallas estrechas. No se modifica la cabecera nativa. [Evidencia vigente](verification.txt).
