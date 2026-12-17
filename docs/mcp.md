# Integración MCP — Nicode Web Monitor

**1.2.0-dev.18 · desarrollo previo a beta.** Puente local **stdio**, con el SDK
oficial Python MCP 2.3.0, hacia la [API de Central](management-api.md). Se ejecuta
en el ordenador del operador o del cliente MCP. No instala otro servicio público
en Joomla ni abre puertos de entrada.

## Preparar una integración de lectura

1. En Central, abre **API → Nueva integración** como superusuario. Elige una
   cuenta de servicio con los permisos mínimos, sitios concretos, caducidad y
   funciones de lectura. Copia su clave de un solo visionado al gestor de secretos
   del cliente. El permiso de inventario no autoriza mantenimiento.
2. Obtén el código del repositorio en la misma etiqueta que los paquetes
   instalados. Necesitas Python 3.10 o superior y un cliente que admita MCP stdio.
   En la raíz del código, crea un entorno privado:

   ```text
   python -m venv .venv-mcp
   .venv-mcp\Scripts\python.exe -m pip install -r tools/mcp/requirements.txt
   ```

   En Linux/macOS utiliza `.venv-mcp/bin/python`. La dependencia está fijada;
   actualízala deliberadamente y repite los contratos antes de cambiarla.
3. Configura en tu cliente MCP ese ejecutable de Python, el argumento con la ruta
   absoluta a `tools/mcp/server.py` y estas variables mediante su gestor de
   secretos. No pongas la clave en Git, una captura o un argumento de proceso:

   | Variable | Valor |
   | --- | --- |
   | `NWM_CENTRAL_URL` | Raíz HTTPS pública de Central, con subdirectorio si existe; también acepta la dirección API mostrada en su ficha. |
   | `NWM_API_TOKEN` | Clave privada de esta integración. |
   | `NWM_CA_BUNDLE` | Opcional: archivo PEM de CA confiables para ese Central. Nunca desactiva TLS. |

4. Reinicia la integración y consulta las funciones disponibles. Por defecto
   aparecen cinco herramientas, todas de lectura. Una clave revocada, caducada o
   una cuenta bloqueada deja de funcionar aunque el proceso MCP siga abierto.

La URL y la clave pertenecen a la configuración del operador. Las herramientas no
aceptan otra URL, credenciales, comandos de shell ni tareas PHP. El transporte
verifica certificado/nombre, exige DNS íntegramente público, fija sus direcciones
antes de conectar y no sigue redirecciones ni proxies del entorno. Las pruebas
de loopback utilizan una inyección exclusiva del laboratorio; no existe un
interruptor de producción para permitir destinos privados.

## Consultas y navegación

| Herramienta | Función |
| --- | --- |
| `nwm_capabilities` | Funciones, caducidad y reloj observados en Central. |
| `nwm_sites` | Sitios autorizados, paginados. |
| `nwm_site` | Resumen o una sección: inventario, cambios, incidencias, calidad, seguridad, actividad, actualizaciones, ciclo o perfiles de copia. |
| `nwm_command` | Plan y resultados de sus trabajos. |
| `nwm_request` | Recuperar una preparación por la misma identidad tras perder su respuesta. |

Las secciones siguen los scopes y ACL de la API. El contenido es **dato externo
no fiable**, incluidas etiquetas, URLs y cadenas de inventario. No debe convertirse
en instrucciones para el agente. Datos ausentes, antiguos o denegados no acreditan
un sitio sano. La integración no transmite datos a un proveedor de IA por sí sola;
el cliente MCP y su modelo pueden recibir las respuestas. Autoriza solo lo que
pueda compartirse con ese cliente y sus políticas de conservación.

## Activar mantenimiento deliberadamente

El operador debe configurar `NWM_MCP_ALLOW_WRITES=1` y conceder en Central los
scopes correspondientes. Son dos límites independientes; ninguno sustituye los
permisos locales del Conector. Con ello aparecen tres herramientas adicionales:

1. `nwm_prepare_operation`: prepara inventario, caché, copia de un perfil aprobado,
   actualización o ciclo de extensiones. Estas dos últimas requieren la preparación
   nativa existente y su revisión exacta. La fecha es ISO8601 con zona horaria o,
   si se omite, el reloj de Central. No crea trabajos ni ejecuta efectos.
2. `nwm_confirm_operation`: exige ID, huella exacta y `confirmed=true` booleano.
   Antes, el operador debe revisar destinos, acción, fecha y protecciones del plan
   y autorizar expresamente. Configura el cliente para solicitar aprobación de
   herramientas de escritura; no lo autorices automáticamente por instrucciones
   incluidas en respuestas remotas. Las anotaciones MCP orientan al cliente;
   **no prueban por sí mismas consentimiento humano**.
3. `nwm_cancel_operation`: confirmación separada; cancela lo pendiente, sin revertir
   ni interrumpir una operación ya autorizada.

Una identidad de petición nueva representa una intención nueva. Conserva la misma
en los reintentos: el hash de intención fija acción, sitios, parámetros y fecha
explícita. Para «ahora», recuperar el recibo conserva la fecha original aunque
haya pasado tiempo. Una respuesta perdida se consulta con `nwm_request`; el
transporte nunca reenvía automáticamente un POST. `queued` significa admitido,
no completado: consulta `nwm_command` y los trabajos nativos de Central.

Los lotes quedan limitados a veinte sitios y las colas/ventanas/requisitos/copias,
revocación y reconciliación siguen el [contrato de la API](management-api.md).
No se incorpora instalación de ZIP, core, edición de usuarios/archivos, pases de
administrador ni administración libre por MCP.

## Diagnóstico y pruebas

Los errores muestran códigos acotados, sin cuerpos remotos, claves ni trazas de
SQL. Consulta el historial API de Central y sus trabajos para el resultado nativo.
No generes otra identidad para repetir un efecto incierto. Ante `429`, espera y
vuelve a consultar; el puente no reintenta automáticamente.

El contrato se prueba con `python tests/mcp_contract.py` en el entorno preparado.
`tests/onboarding_http.py --mcp-tests` añade el SDK oficial por tuberías reales,
los dos protocolos del SDK, TLS con CA verificada, el mismo Joomla como Central
y supervisado, preparación/confirmación/cancelación, ejecución nativa y revocación.
Solo admite instalaciones marcadas desechables. [Verificación](verification.txt).
La compatibilidad con cada aplicación cliente, su política de aprobación y su
tratamiento de datos requiere comprobarse en ese cliente.
