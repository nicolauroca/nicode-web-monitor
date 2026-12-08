"""Verify the portable standards kit without installing or modifying a Joomla."""
import hashlib
import io
import json
import os
from pathlib import Path, PurePosixPath
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[1]
checks = []


def check(ok, label):
    if not ok:
        raise AssertionError(label)
    checks.append(label)


def run_builder(root, output):
    return subprocess.run([sys.executable, '-B', str(root/'tools/build_standards.py'), '--output', str(output)],
                          capture_output=True, text=True, encoding='utf-8', env={**os.environ,'PYTHONUTF8':'1'})


with tempfile.TemporaryDirectory(prefix='nicode-standards-') as temporary:
    workspace = Path(temporary).resolve()
    check(workspace.name.startswith('nicode-standards-'), 'disposable build directory is explicit')
    archives = []
    for mode in ['lf', 'crlf']:
        root = workspace/mode
        (root/'tools').mkdir(parents=True)
        (root/'docs/brand').mkdir(parents=True)
        shutil.copytree(ROOT/'tools/brand', root/'tools/brand')
        shutil.copytree(ROOT/'docs/nicode-studio', root/'docs/nicode-studio')
        shutil.copy2(ROOT/'docs/brand/MANUAL-NICODE-STUDIO.md', root/'docs/brand/MANUAL-NICODE-STUDIO.md')
        shutil.copy2(ROOT/'docs/brand/tokens-reference.css', root/'docs/brand/tokens-reference.css')
        shutil.copy2(ROOT/'tools/build_standards.py', root/'tools/build_standards.py')
        shutil.copy2(ROOT/'LICENSE', root/'LICENSE')
        for path in root.rglob('*'):
            if path.is_file() and (path.suffix in {'.md','.txt','.json','.svg','.css','.js','.php','.py'} or path.name=='LICENSE'):
                data = path.read_bytes().replace(b'\r\n', b'\n')
                path.write_bytes(data if mode=='lf' else data.replace(b'\n', b'\r\n'))
        result = run_builder(root, root/'dist')
        check(result.returncode == 0, mode + ': isolated kit builds from declared sources')
        info = json.loads(result.stdout)
        archives.append((root/'dist'/info['zip']).read_bytes())
        check((root/'dist'/info['markdown']).read_bytes() == (ROOT/'docs/nicode-studio/NICODE-STUDIO-NORMA.md').read_bytes().replace(b'\r\n',b'\n'), mode + ': standalone Markdown matches normative source')
    check(archives[0] == archives[1], 'ZIP is byte-identical across LF/CRLF checkouts')
    with zipfile.ZipFile(io.BytesIO(archives[0])) as archive:
        names = archive.namelist()
        check(len(names)==len(set(names)) and archive.testzip() is None, 'ZIP entries unique and CRCs valid')
        check(all(not PurePosixPath(n).is_absolute() and '..' not in PurePosixPath(n).parts and '\\' not in n and ':' not in n for n in names), 'portable entry paths cannot escape the package root')
        roots = {n.split('/')[0] for n in names}
        check(len(roots)==1, 'single versioned root folder')
        prefix = next(iter(roots))+'/'
        files = {n[len(prefix):]:archive.read(n) for n in names}
        check(not any(n.startswith(('.local/','.git/','extensions/')) or n.endswith(('.sql','.sqlite','.dpapi')) for n in files), 'no repository, environment or database files')
        manifest = json.loads(files['MANIFEST.json'])
        check({row['path'] for row in manifest['files']} == set(files)-{'MANIFEST.json','SHA256SUMS.txt'}, 'manifest covers every payload file')
        for row in manifest['files']:
            data = files[row['path']]
            check(len(data)==row['size'] and hashlib.sha256(data).hexdigest()==row['sha256'], 'manifest integrity: '+row['path'])
        sums = dict((line.split('  ',1)[1],line.split('  ',1)[0]) for line in files['SHA256SUMS.txt'].decode().splitlines())
        check(set(sums)==set(files)-{'SHA256SUMS.txt'} and all(hashlib.sha256(files[n]).hexdigest()==digest for n,digest in sums.items()), 'internal sums cover payload and manifest')
        for name, data in files.items():
            if name.endswith('.md'):
                for target in re.findall(r'\[[^\]]+\]\(([^)]+)\)',data.decode('utf-8')):
                    if re.match(r'^[a-zA-Z]+:',target) or target.startswith('#'):
                        continue
                    target = target.split('#',1)[0]
                    path = str(PurePosixPath(name).parent/target)
                    check(path in files, name+': local Markdown link '+target)
        check(files['plantillas/joomla/Sora-variable.woff2']==(ROOT/'tools/brand/fuentes/Sora-variable.woff2').read_bytes(), 'WOFF2 preserved byte-for-byte')
        check(files['fuentes/Sora-variable.ttf']==(ROOT/'tools/brand/fuentes/Sora-variable.ttf').read_bytes(), 'TTF preserved byte-for-byte')
        check(b'url("Sora-variable.woff2")' in files['plantillas/joomla/brand.css'], 'runtime font path resolves inside template folder')
        check(all(b'.nwm-central' not in files[n] and b'.nwm-connector' not in files[n] for n in ['plantillas/joomla/brand.css','plantillas/joomla/admin-shell.css']), 'exported CSS has no product-specific root selectors')
    root = workspace/'lf'
    target = root/'tools/brand/logos/isotipo-dark.svg'
    target.write_bytes(target.read_bytes()+b'\n<!-- changed input -->\n')
    result = run_builder(root,root/'dist')
    check(result.returncode!=0 and 'insumos' in result.stderr, 'changed frozen inputs are rejected before publishing another copy')
    check(next((root/'dist').glob('*.zip')).read_bytes()==archives[0], 'failed rebuild does not replace existing delivery')
print(json.dumps({'passed':len(checks),'files':len(files),'archive_bytes':len(archives[0]),'reproducible':True,'checks':checks},ensure_ascii=False,indent=2))
