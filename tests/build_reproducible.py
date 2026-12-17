"""Package: Nicode.joomla.webmonitor. Packaging equivalence across LF and CRLF checkouts."""
import argparse
import io
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import zipfile

p=argparse.ArgumentParser();p.add_argument('--output',type=Path,required=True);a=p.parse_args()
repo=Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory(prefix='nwm-build-') as tmp:
    roots=[Path(tmp)/'lf',Path(tmp)/'crlf']
    binary=b'\x89PNG\r\n\x1a\n\x00\xff\r\n'
    for root in roots:
        root.mkdir()
        for directory in ['extensions','tools']:
            shutil.copytree(repo/directory,root/directory)
        shutil.copy2(repo/'LICENSE',root/'LICENSE')
        shutil.copy2(repo/'VERSION',root/'VERSION')
        for file in root.rglob('*'):
            if file.is_file() and (file.suffix in {'.php','.xml','.sql','.ini','.txt','.css','.js','.json','.md','.svg','.afm','.ufm','.map','.config','.html','.LGPL','.LICENSE'} or file.name in {'LICENSE','.htaccess'}):
                data=file.read_bytes().replace(b'\r\n',b'\n')
                file.write_bytes(data if root.name=='lf' else data.replace(b'\n',b'\r\n'))
        (root/'extensions/com_nicodewebmonitor/binary-fixture.png').write_bytes(binary)
        subprocess.run([sys.executable,'-B',str(root/'tools/build.py')],check=True,capture_output=True)
    hashes={}
    for archive in (roots[0]/'dist').glob('*.zip'):
        data=archive.read_bytes();other=(roots[1]/'dist'/archive.name).read_bytes()
        if data!=other:
            with zipfile.ZipFile(io.BytesIO(data)) as left,zipfile.ZipFile(io.BytesIO(other)) as right:
                changed=[name for name in left.namelist() if left.read(name)!=right.read(name)]
            raise AssertionError(archive.name+': different entries '+repr(changed[:12]))
        hashes[archive.name]=hashlib.sha256(data).hexdigest()
        with zipfile.ZipFile(archive) as z:
            assert len(z.namelist())==len(set(z.namelist()))
            for name in z.namelist():
                if name.endswith('.png'):
                    expected=binary if name=='binary-fixture.png' else (repo/'extensions/com_nicodewebmonitor'/name).read_bytes()
                    assert z.read(name)==expected
                elif name.endswith(('.ttf','.icc')):assert z.read(name)==(repo/'extensions/com_nicodewebmonitor'/name).read_bytes()
                elif name.endswith('.woff2'):assert z.read(name)==(repo/'tools/brand/fuentes/Sora-variable.woff2').read_bytes()
                elif name.endswith('.zip'):
                    with zipfile.ZipFile(io.BytesIO(z.read(name))) as child:
                        assert child.testzip() is None
                        if name.endswith(('com_nicodeconnector.zip','com_nicodewebmonitor.zip')):
                            assert child.read('administrator/tmpl/brand/Sora-variable.woff2')==(repo/'tools/brand/fuentes/Sora-variable.woff2').read_bytes()
                            assert child.read('administrator/tmpl/brand/isotipo-dark.svg')==(repo/'tools/brand/logos/isotipo-dark.svg').read_bytes().replace(b'\r\n',b'\n')
                            assert child.read('administrator/tmpl/brand/web-monitor.svg')==(repo/'tools/brand/products/web-monitor.svg').read_bytes().replace(b'\r\n',b'\n')
                            assert child.read('administrator/tmpl/brand/admin-bar.php')==(repo/'tools/brand/admin-bar.php').read_bytes().replace(b'\r\n',b'\n')
                            assert child.read('administrator/tmpl/brand/admin-shell.css')==(repo/'tools/brand/admin-shell.css').read_bytes().replace(b'\r\n',b'\n')
                            assert child.read('administrator/tmpl/brand/admin-toolbar.php')==(repo/'tools/brand/admin-toolbar.php').read_bytes().replace(b'\r\n',b'\n')
                            assert child.read('administrator/tmpl/brand/admin-navigation.js')==(repo/'tools/brand/admin-navigation.js').read_bytes().replace(b'\r\n',b'\n')
                else:assert b'\r\n' not in z.read(name),name
    assert len(hashes)==8
    checksums=(roots[0]/'dist/SHA256SUMS.txt').read_bytes()
    assert checksums==(roots[1]/'dist/SHA256SUMS.txt').read_bytes()
    listed={name:sha for sha,name in (line.split() for line in checksums.decode('ascii').splitlines())}
    assert len(listed)==2 and all(name.startswith('pkg_') for name in listed)
    assert all(hashes[name]==sha for name,sha in listed.items())
a.output.write_text(json.dumps({'equivalent_packages':8,'binary_preserved':True,'fixture_hashes':hashes,
    'note':'Component fixture contains a synthetic binary; these are not release artifact hashes.'},indent=2))
print('8 packages identical across LF/CRLF; binary bytes preserved.')
