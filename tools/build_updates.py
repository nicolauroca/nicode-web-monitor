"""Generate native Joomla package feeds from the actual reproducible package bytes."""
from pathlib import Path
import hashlib
import xml.etree.ElementTree as ET

root = Path(__file__).resolve().parents[1]
version = (root/'VERSION').read_text(encoding='utf-8').strip()
assert '-dev.' in version, 'This development publisher must never create a stable release'
(root/'updates').mkdir(exist_ok=True)
for product, package in [('central', 'nicodemonitor'), ('connector', 'nicodeconnector')]:
    archive = root/f'dist/pkg_{package}-{version}.zip'
    updates = ET.Element('updates')
    update = ET.SubElement(updates, 'update')
    for key, value in {'name': f'Nicode Web Monitor — {product.title()}', 'element': 'pkg_'+package,
                       'type': 'package', 'version': version, 'client': 'site', 'php_minimum': '8.3.0'}.items():
        ET.SubElement(update, key).text = value
    downloads = ET.SubElement(update, 'downloads')
    ET.SubElement(downloads, 'downloadurl', {'type': 'full', 'format': 'zip'}).text = (
        f'https://github.com/nicolauroca/nicode-web-monitor/releases/download/v{version}/{archive.name}')
    ET.SubElement(ET.SubElement(update, 'tags'), 'tag').text = 'dev'
    ET.SubElement(update, 'targetplatform', {'name': 'joomla', 'version': '(?:5\\.4|6)\\.'})
    ET.SubElement(update, 'sha256').text = hashlib.sha256(archive.read_bytes()).hexdigest()
    ET.SubElement(update, 'sha512').text = hashlib.sha512(archive.read_bytes()).hexdigest()
    ET.indent(updates)
    ET.ElementTree(updates).write(root/f'updates/{product}-development.xml', encoding='utf-8', xml_declaration=True)
    (root/f'updates/{product}-stable.xml').write_text(
        '<?xml version="1.0" encoding="UTF-8"?>\n<!-- No stable release has been published. -->\n<updates />\n', encoding='utf-8')
print('Native package feeds generated; stable feeds remain empty.')
