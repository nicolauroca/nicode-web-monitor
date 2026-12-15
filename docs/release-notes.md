# Nicode Web Monitor 1.2.0-dev.10

**Desarrollo previo a beta · 15 de diciembre de 2026. No es una versión final.**

[Descargas](https://github.com/nicolauroca/nicode-web-monitor/releases/tag/v1.2.0-dev.10): `pkg_nicodemonitor-1.2.0-dev.10.zip` y `pkg_nicodeconnector-1.2.0-dev.10.zip`, con `SHA256SUMS.txt`. Instalar los dos paquetes, no Source code.

- **Integridad del núcleo:** compara los archivos incluidos en el paquete oficial de la misma versión estable de Joomla. Descarga verificada por SHA-256, sin extraer ni ejecutar PHP.
- **Permiso independiente:** un superusuario prepara almacenamiento privado/cron y concede integridad. Central acepta esa credencial; inventario o actualizar no autorizan lecturas de archivos.
- **Lectura por lotes:** la petición web reserva; CLI obtiene la referencia y compara por turnos. Central consulta el mismo resultado. Soporta Central y Conector en el mismo Joomla sin HTTP a sí mismo.
- **Resultados claros:** archivos modificados, ausentes, no legibles, enlaces y lecturas inestables, con fecha/cobertura y rutas relativas desplegables. Diez hallazgos por página y máximo mil ejemplos, contadores completos.
- **Revocación y concurrencia:** retirar el permiso detiene nuevos turnos. Cambiar Joomla interrumpe la observación. Cancelación local posible tras revocar; la respuesta perdida se consulta sin repetir inicio.

[Uso y límites](core-integrity.md), [pruebas ejecutadas](verification.txt) y [comparativa actualizada](competitive-analysis.md). Se ha ensayado la referencia oficial 6.2.1 con 9.554 archivos elegibles, alteración y ausencia detectadas, además de UI/HTTPS y regresiones.

No repara archivos ni escanea malware, archivos añadidos o extensiones de terceros. La observación no es un snapshot atómico ni certifica un PHP comprometido. Las capacidades anteriores siguen incluidas. Copia/restauración comercial Akeeba Pro, hosting/carga, auditoría independiente y otros bloques de la [hoja de cierre](product-roadmap.md) siguen pendientes.

Antes de cambiar de prerelease, finaliza/cancela operaciones pendientes y revisa inciertos con la versión que los creó. Las tablas se conservan; no se promete reanudar planes de anteriores versiones de desarrollo. Normativa portátil Studio 1.0.0 sin cambios.
