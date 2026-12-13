"""Compile the pinned PDF dependency into an isolated, reproducible Joomla runtime.

Run composer install --no-dev --no-scripts --no-plugins in tools/report-pdf first.
The regular package build uses the committed runtime and requires no network.
"""
import argparse, hashlib, json, pathlib, shutil, subprocess, tempfile

p=argparse.ArgumentParser(description=__doc__)
p.add_argument('--php',required=True);p.add_argument('--scoper',type=pathlib.Path,required=True)
p.add_argument('--output',type=pathlib.Path,help='Fresh directory for independent runtime verification')
a=p.parse_args();root=pathlib.Path(__file__).resolve().parents[1]
assert hashlib.sha256(a.scoper.read_bytes()).hexdigest()=='4260a0fb3e66a5367ecf49e8a40addd5bd79e4717d554a293211e00768649844'
source=root/'tools/report-pdf';target=a.output.resolve() if a.output else root/'extensions/com_nicodewebmonitor/administrator/pdf'
assert not target.exists(), 'Refuse to replace an existing runtime; inspect a fresh build before replacement'
with tempfile.TemporaryDirectory(prefix='nwm-pdf-build-') as name:
    work=pathlib.Path(name);out=work/'scoped'
    subprocess.run([a.php,str(a.scoper.resolve()),'scope','--config='+str(source/'scoper.inc.php'),'--working-dir='+str(source),'--output-dir='+str(out),'--no-interaction','vendor/dompdf','vendor/masterminds','vendor/sabberworm'],check=True,capture_output=True)
    target.mkdir()
    shutil.copytree(out/'vendor',target/'vendor')
    # Avoid Composer's global loader: every dependency is private to this product.
    loader='''<?php
defined('_JEXEC') or die;
spl_autoload_register(static function (string $class): void {
    $prefix = 'Nicode\\\\WebMonitor\\\\PdfVendor\\\\';
    if (!str_starts_with($class, $prefix)) { return; }
    $name = substr($class, strlen($prefix));
    foreach (explode('\\\\', $name) as $part) {
        if ($part === '' || strspn($part, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_') !== strlen($part)) { return; }
    }
    if ($name === 'Dompdf\\\\Cpdf') { require_once __DIR__.'/vendor/dompdf/dompdf/lib/Cpdf.php'; return; }
    $paths = ['Dompdf\\\\'=>'dompdf/dompdf/src/', 'FontLib\\\\'=>'dompdf/php-font-lib/src/FontLib/',
        'Svg\\\\'=>'dompdf/php-svg-lib/src/Svg/', 'Masterminds\\\\'=>'masterminds/html5/src/', 'Sabberworm\\\\CSS\\\\'=>'sabberworm/php-css-parser/src/'];
    foreach ($paths as $namespace => $path) {
        if (str_starts_with($name, $namespace)) {
            $file = __DIR__.'/vendor/'.$path.str_replace('\\\\', '/', substr($name, strlen($namespace))).'.php';
            if (is_file($file)) { require_once $file; }
            return;
        }
    }
});
'''
    (target/'autoload.php').write_text(loader,encoding='utf-8',newline='\n')
    fonts=target/'fonts';fonts.mkdir()
    from fontTools.ttLib import TTFont
    from fontTools.varLib.instancer import instantiateVariableFont
    for label,weight in [('Regular',400),('Semibold',600)]:
        font=TTFont(root/'tools/brand/fuentes/Sora-variable.ttf',recalcTimestamp=False)
        static=instantiateVariableFont(font,{'wght':weight},inplace=True);static.recalcTimestamp=False
        static.save(fonts/('Sora-'+label+'.ttf'))
    shutil.copyfile(root/'tools/brand/fuentes/OFL-Sora.txt',fonts/'OFL-Sora.txt')
    (target/'.htaccess').write_text('Require all denied\n',encoding='utf-8')
    (target/'web.config').write_text('<?xml version="1.0"?><configuration><system.webServer><security><authorization><remove users="*" roles="" verbs=""/><add accessType="Deny" users="*"/></authorization></security></system.webServer></configuration>\n',encoding='utf-8')
    for file in target.rglob('*'):
        if file.is_file() and (file.suffix in {'.php','.txt','.md','.json','.css','.svg','.afm','.ufm','.map','.config','.html','.LGPL','.LICENSE'} or file.name in {'.htaccess','LICENSE'}):
            file.write_bytes(file.read_bytes().replace(b'\r\n',b'\n'))
    for file in (target/'vendor').rglob('*.php'):
        data=file.read_bytes();file.write_bytes(data.replace(b'<?php',b'<?php\n/** Modified by Nicode Web Monitor, 2026-12-13: isolated namespace build. See THIRD-PARTY-NOTICES.txt. */',1))
    (target/'THIRD-PARTY-NOTICES.txt').write_text('Third-party PDF runtime for Nicode Web Monitor\n\nThe PHP files below vendor/ are modified builds: PHP-Scoper 0.19.0 adds the\nNicode\\WebMonitor\\PdfVendor namespace. The build configuration also adjusts\nupstream dynamic class references and font namespace inspection. Modified\n2026-12-13. Original authors, copyright notices and licenses remain in each\npackage. Versions and original source revisions are recorded in provenance.json.\n\nSource and reproducible build instructions:\nhttps://github.com/nicolauroca/nicode-web-monitor/tree/main/tools/report-pdf\nhttps://github.com/nicolauroca/nicode-web-monitor/blob/main/tools/build_report_pdf.py\n\nDompdf: LGPL-2.1; php-font-lib: LGPL-2.1-or-later; php-svg-lib:\nLGPL-3.0-or-later; html5 and php-css-parser: MIT. See the exact package license files and composer.lock.\nSora Regular/Semibold are static instances of the supplied Sora variable font,\ncreated with FontTools 4.69.1. Sora remains under the SIL OFL in fonts/OFL-Sora.txt.\nDejaVu and the other upstream fonts retain their bundled license notices.\n',encoding='utf-8',newline='\n')
    lock=json.loads((source/'composer.lock').read_text(encoding='utf-8'))
    manifest={'prefix':'Nicode\\WebMonitor\\PdfVendor','scoper':'0.19.0','packages':[{'name':x['name'],'version':x['version'],'reference':x['source']['reference'],'license':x['license']} for x in lock['packages']],
        'files':{x.relative_to(target).as_posix():hashlib.sha256(x.read_bytes()).hexdigest() for x in sorted(target.rglob('*')) if x.is_file()}}
    (target/'provenance.json').write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n',encoding='utf-8',newline='\n')
print(json.dumps({'files':len(manifest['files']),'packages':len(manifest['packages']),'isolated':True}))
