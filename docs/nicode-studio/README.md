# Nicode Studio — Fuente de la normativa transversal

La referencia fija es [NICODE-STUDIO-NORMA.md](NICODE-STUDIO-NORMA.md).
Versión vigente: **1.0.0**, independiente de la versión de Nicode Web Monitor.

- [Empezar y compartir](EMPEZAR-AQUI.md).
- [Instrucciones para agentes](INSTRUCCIONES-PARA-AGENTES.md).
- [Revisión por producto](CHECKLIST-ENTREGA.md).
- [Integración Joomla](JOOMLA.md).
- [Procedencia y licencias](LICENCIAS-Y-PROCEDENCIA.md).
- [Cambios](CAMBIOS.md).
- [Verificación de la entrega](VERIFICACION.md).

El Markdown principal contiene las reglas completas. El ZIP incorpora también
recursos originales y plantillas; puede usarse sin este repositorio ni conexión.

## Construir la entrega

```text
python tools/build_standards.py
python tests/standards_package.py
```

Salida: `dist/NICODE-STUDIO-NORMATIVA-v1.0.0.zip`, Markdown principal versionado
y fichero de sumas. La carpeta de fuentes y los recursos concretos de `tools/brand`
son los únicos insumos permitidos; no se empaqueta el proyecto ni su laboratorio.

`inputs.lock.json` fija los insumos externos a esta carpeta. Si cambian las
plantillas o la marca, el build se detiene: revisar el cambio, actualizar versión
y CAMBIOS.md y regenerar el lock con `--refresh-inputs`. No sobrescribir una
entrega publicada; crear otra versión y actualizar los enlaces de adopción.

El repositorio aloja estas fuentes; sus guías de Central/Conector siguen describiendo
su implementación concreta. No copiar requisitos o permisos de Web Monitor a otros
productos por el hecho de usar esta normativa.
