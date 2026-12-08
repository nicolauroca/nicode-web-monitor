"""Build the self-contained Nicode Studio documentation kit from an explicit allowlist."""
import argparse
import hashlib
import json
import re
from pathlib import Path
import zipfile

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / 'docs/nicode-studio'
TEXT = {'.md', '.txt', '.json', '.svg', '.css', '.js', '.php'}


def read_source(name):
    path = (ROOT / name).resolve()
    if not path.is_relative_to(ROOT) or not path.is_file():
        raise ValueError('Fuente fuera del repositorio o ausente: ' + name)
    data = path.read_bytes()
    return data.replace(b'\r\n', b'\n') if path.suffix in TEXT or path.name == 'LICENSE' else data


def external_files():
    files = {
        'MANUAL-NICODE-STUDIO.md': ('docs/brand/MANUAL-NICODE-STUDIO.md', None),
        'PROCEDENCIA-MARCA.json': ('tools/brand/provenance.json', None),
        'tokens.css': ('docs/brand/tokens-reference.css', None),
        'licencias/GPL-2.0.txt': ('LICENSE', None),
        'ejemplos/web-monitor/web-monitor.svg': ('tools/brand/products/web-monitor.svg', None),
    }
    for path in sorted((ROOT / 'tools/brand/logos').iterdir()):
        if path.suffix not in {'.svg', '.png'} or not path.is_file():
            raise ValueError('Recurso de marca no declarado: ' + path.name)
        files['logos/' + path.name] = (path.relative_to(ROOT).as_posix(), None)
    for name in ['Sora-variable.ttf', 'Sora-variable.woff2', 'OFL-Sora.txt']:
        files['fuentes/' + name] = ('tools/brand/fuentes/' + name, None)
    for name in ['brand.css', 'admin-shell.css', 'admin-bar.php', 'admin-toolbar.php', 'admin-navigation.js']:
        files['plantillas/joomla/' + name] = ('tools/brand/' + name, 'generic_scope' if name.endswith('.css') else None)
    for name, origin in {
        'Sora-variable.woff2': 'tools/brand/fuentes/Sora-variable.woff2',
        'OFL-Sora.txt': 'tools/brand/fuentes/OFL-Sora.txt',
        'isotipo-dark.svg': 'tools/brand/logos/isotipo-dark.svg',
        'GPL-2.0.txt': 'LICENSE',
    }.items():
        files['plantillas/joomla/' + name] = (origin, None)
    return files


def export_bytes(origin, transform):
    data = read_source(origin)
    if transform == 'generic_scope' and origin.endswith('/brand.css'):
        old = b'.nicode-admin, .nwm-central, .nwm-connector {'
        dark = b'[data-bs-theme="dark"] .nicode-admin,\n[data-bs-theme="dark"] .nwm-central,\n[data-bs-theme="dark"] .nwm-connector {'
        if old not in data or dark not in data:
            raise ValueError('Revisar el adaptador de alcance de brand.css')
        data = data.replace(old, b'.nicode-admin {').replace(dark, b'[data-bs-theme="dark"] .nicode-admin {')
        end = data.index(b'*/') + 2
        data = b'/* Nicode Studio: local font, shared tokens, component scope. */' + data[end:]
    elif transform == 'generic_scope':
        old = b'.nicode-admin.nwm-central,.nicode-admin.nwm-connector,.nicode-admin{'
        if old not in data:
            raise ValueError('Revisar el adaptador de alcance de admin-shell.css')
        data = data.replace(old, b'.nicode-admin{')
    return data


def build(output, refresh=False):
    meta = json.loads(read_source('docs/nicode-studio/version.json'))
    version = meta['version']
    if not isinstance(version, str) or not re.fullmatch(r'\d+\.\d+\.\d+',version):
        raise ValueError('Versión documental inválida')
    prefix = 'NICODE-STUDIO-NORMATIVA-v' + version
    if meta['package_prefix'] != prefix or meta['release_tag'] != 'nicode-studio-normativa-v' + version:
        raise ValueError('Versión, prefijo y etiqueta deben coincidir')
    mapping = external_files()
    lock = {'version': version, 'normalization': 'LF for text; binary unchanged',
            'inputs': {name: hashlib.sha256(read_source(name)).hexdigest() for name in sorted({v[0] for v in mapping.values()})}}
    lock_path = SOURCE / 'inputs.lock.json'
    if refresh:
        lock_path.write_text(json.dumps(lock, ensure_ascii=False, indent=2) + '\n', encoding='utf-8', newline='\n')
    if not lock_path.is_file() or json.loads(lock_path.read_text(encoding='utf-8')) != lock:
        raise ValueError('Los insumos congelados han cambiado. Revisar versión/CAMBIOS.md antes de --refresh-inputs.')
    for name in ['NICODE-STUDIO-NORMA.md', 'EMPEZAR-AQUI.md', 'INSTRUCCIONES-PARA-AGENTES.md',
                 'CHECKLIST-ENTREGA.md', 'JOOMLA.md', 'LICENCIAS-Y-PROCEDENCIA.md', 'CAMBIOS.md', 'version.json']:
        mapping[name] = ('docs/nicode-studio/' + name, None)
    mapping['FUENTES-LOCK.json'] = ('docs/nicode-studio/inputs.lock.json', None)
    payload = {name: export_bytes(origin, transform) for name, (origin, transform) in mapping.items()}
    payload['README.md'] = (
        '# Nicode Studio — Normativa transversal ' + version + '\n\n'
        'Leer primero [EMPEZAR-AQUI.md](EMPEZAR-AQUI.md). La referencia normativa es '
        '[NICODE-STUDIO-NORMA.md](NICODE-STUDIO-NORMA.md).\n\n'
        'Este paquete documental se comparte con otros proyectos o agentes; no se instala '
        'como extensión de Joomla. Contiene recursos originales, plantillas e instrucciones '
        'de adopción y funciona sin conexión.\n').encode('utf-8')
    payload['ejemplos/web-monitor/README.md'] = (
        '# Ejemplo de otro producto\n\nEste icono identifica Nicode Web Monitor. Es una referencia de estilo; '
        'cada producto utiliza su propia identidad. No sustituir el símbolo del estudio ni '
        'copiar el nombre, contratos, credenciales o requisitos funcionales de Web Monitor.\n').encode('utf-8')
    manifest = {'schema_version': 1, 'norm_version': version, 'date': meta['date'],
                'source_repository': meta['source_repository'], 'source_reference': meta['release_tag'],
                'entrypoint': meta['entrypoint'], 'files': []}
    for name, data in sorted(payload.items()):
        origin, transform = mapping.get(name, ('generated package note', None))
        manifest['files'].append({'path': name, 'source': origin, 'transform': transform,
                                  'size': len(data), 'sha256': hashlib.sha256(data).hexdigest()})
    payload['MANIFEST.json'] = (json.dumps(manifest, ensure_ascii=False, indent=2) + '\n').encode('utf-8')
    payload['SHA256SUMS.txt'] = ''.join(hashlib.sha256(data).hexdigest() + '  ' + name + '\n'
                                         for name, data in sorted(payload.items())).encode('utf-8')
    output.mkdir(parents=True, exist_ok=True)
    archive_path = output / (prefix + '.zip')
    year, month, day = map(int, meta['date'].split('-'))
    with zipfile.ZipFile(archive_path, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
        for name, data in sorted(payload.items()):
            info = zipfile.ZipInfo(prefix + '/' + name, (year, month, day, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.create_system = 3
            info.external_attr = 0o100644 << 16
            archive.writestr(info, data)
    markdown_path = output / ('NICODE-STUDIO-NORMA-v' + version + '.md')
    markdown_path.write_bytes(payload['NICODE-STUDIO-NORMA.md'])
    sums_path = output / ('SHA256SUMS-NICODE-STUDIO-v' + version + '.txt')
    sums_path.write_text(''.join(hashlib.sha256(path.read_bytes()).hexdigest() + '  ' + path.name + '\n'
                                 for path in [archive_path, markdown_path]), encoding='utf-8', newline='\n')
    return {'version': version, 'files': len(payload), 'zip': archive_path.name,
            'markdown': markdown_path.name, 'checksums': sums_path.name,
            'zip_bytes': archive_path.stat().st_size, 'zip_sha256': hashlib.sha256(archive_path.read_bytes()).hexdigest()}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--output', type=Path, default=ROOT / 'dist')
    parser.add_argument('--refresh-inputs', action='store_true', help='After reviewed version/source changes only')
    args = parser.parse_args()
    try:
        print(json.dumps(build(args.output.resolve(), args.refresh_inputs), ensure_ascii=False, indent=2))
    except (ValueError, OSError) as error:
        parser.exit(1, str(error) + '\n')
