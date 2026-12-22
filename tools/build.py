"""Build deterministic Joomla packages; users install the two pkg_ ZIPs."""
import hashlib
from pathlib import Path
import zipfile

TEXT_SUFFIXES = {'.php', '.xml', '.sql', '.ini', '.txt', '.css', '.js', '.json', '.md', '.svg', '.afm', '.ufm', '.map', '.config', '.html', '.lgpl', '.license'}

def source_bytes(path):
    data = path.read_bytes()
    # Git archives use LF while Windows checkouts may use CRLF. Normalize only
    # known text sources; binary assets must remain byte-for-byte intact.
    if path.suffix.lower() in TEXT_SUFFIXES or path.name in {'LICENSE', '.htaccess'}:
        data = data.replace(b'\r\n', b'\n')
    return data

root = Path(__file__).resolve().parents[1]
version = (root / 'VERSION').read_text(encoding='utf-8').strip()

def brand_files():
    # Both components own an independent installed copy of the same brand source.
    assets={'brand.css':'brand.css','admin-shell.css':'admin-shell.css','admin-bar.php':'admin-bar.php','admin-toolbar.php':'admin-toolbar.php','admin-navigation.js':'admin-navigation.js', 'Sora-variable.woff2':'fuentes/Sora-variable.woff2',
            'OFL-Sora.txt':'fuentes/OFL-Sora.txt', 'isotipo-dark.svg':'logos/isotipo-dark.svg','web-monitor.svg':'products/web-monitor.svg'}
    return {'administrator/tmpl/brand/' + name: source_bytes(root / 'tools/brand' / path)
            for name,path in assets.items()}

def connection_files(namespace):
    return {'administrator/src/Connection/' + p.name: source_bytes(p).replace(
        b'Nicode\\Connection', namespace + b'\\Administrator\\Connection')
        for p in (root / 'tools/connection').glob('*.php')}

def write_zip(output, files):
    with zipfile.ZipFile(output, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
        for name, content in sorted(files.items()):
            info = zipfile.ZipInfo(name, (2026, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o100644 << 16
            archive.writestr(info, content)
    print(output.name, hashlib.sha256(output.read_bytes()).hexdigest())
source = root / 'extensions/plg_console_nicodewebmonitor'
output = root / f'dist/plg_console_nicodewebmonitor-{version}.zip'
output.parent.mkdir(exist_ok=True)
with zipfile.ZipFile(output, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
    for file in sorted(source.rglob('*')):
        if file.is_file():
            info = zipfile.ZipInfo(file.relative_to(source).as_posix(), (2026, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o100644 << 16
            archive.writestr(info, source_bytes(file))
    license_info = zipfile.ZipInfo('LICENSE.txt', (2026, 1, 1, 0, 0, 0))
    license_info.compress_type = zipfile.ZIP_DEFLATED
    license_info.external_attr = 0o100644 << 16
    archive.writestr(license_info, source_bytes(root / 'LICENSE'))
print(output.name, hashlib.sha256(output.read_bytes()).hexdigest())

component = root / 'extensions/com_nicodewebmonitor'
output = root / f'dist/com_nicodewebmonitor-{version}.zip'
with zipfile.ZipFile(output, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
    files = {p.relative_to(component).as_posix(): source_bytes(p) for p in component.rglob('*') if p.is_file()}
    files['LICENSE.txt'] = source_bytes(root / 'LICENSE')
    files.update(connection_files(b'Nicode\\Component\\NicodeWebMonitor'))
    files.update(brand_files())
    files['administrator/tmpl/release-channel.php']=source_bytes(root / 'tools/release-channel-view.php')
    files['administrator/src/Service/RequestBudget.php'] = source_bytes(root / 'tools/RequestBudget.php').replace(b'Nicode\\Security', b'Nicode\\Component\\NicodeWebMonitor\\Administrator\\Service')
    files['administrator/src/Service/InventorySchema.php'] = source_bytes(root / 'extensions/plg_console_nicodewebmonitor/src/Inventory/InventorySchema.php').replace(b'Nicode\\Plugin\\Console\\NicodeWebMonitor\\Inventory', b'Nicode\\Component\\NicodeWebMonitor\\Administrator\\Service')
    for name in ['JoomlaRuntime', 'PrivateClone', 'ClonePlan', 'CloneCrypto', 'CloneDatabaseContract', 'RemoteFiles', 'RemoteUsers', 'ManagementApi', 'AdminAccess', 'SecurityContract', 'SecuritySignatures', 'SecurityFiles', 'CoreIntegrity', 'AutomaticUpdatePolicy', 'PackageReceipt', 'PackageState', 'UpdateCancellation', 'UpdateReview', 'TransactionalAsset', 'CorePlan', 'ReleaseChannel', 'DeploymentPlan', 'DeploymentArchive', 'PackageCodeReview']:
        files['administrator/src/Service/' + name + '.php'] = source_bytes(root / 'tools' / (name + '.php')).replace(
            b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeWebMonitor\\Administrator\\Service').replace(b'Nicode\\Connection', b'Nicode\\Component\\NicodeWebMonitor\\Administrator\\Connection')
    files['administrator/src/Service/PackagePreflight.php'] = source_bytes(root / 'tools/PackagePreflight.php').replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeWebMonitor\\Administrator\\Service').replace(b'Nicode\\Plugin\\System\\NicodeWebMonitor\\Maintenance\\ExtensionIdentity', b'Nicode\\Component\\NicodeWebMonitor\\Administrator\\Service\\ExtensionIdentity')
    files['administrator/src/Service/ExtensionIdentity.php'] = source_bytes(root / 'extensions/plg_system_nicodewebmonitor/src/Maintenance/ExtensionIdentity.php').replace(b'Nicode\\Plugin\\System\\NicodeWebMonitor\\Maintenance', b'Nicode\\Component\\NicodeWebMonitor\\Administrator\\Service')
    files['administrator/src/Service/CoreIntegrity.php'] = source_bytes(root / 'tools/CoreIntegrity.php').replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeWebMonitor\\Administrator\\Service')
    files['administrator/src/Service/CapabilityPolicy.php'] = source_bytes(root / 'tools/CapabilityPolicy.php').replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeWebMonitor\\Administrator\\Service')
    for name, content in sorted(files.items()):
        info = zipfile.ZipInfo(name, (2026, 1, 1, 0, 0, 0))
        info.compress_type = zipfile.ZIP_DEFLATED
        info.external_attr = 0o100644 << 16
        archive.writestr(info, content)
print(output.name, hashlib.sha256(output.read_bytes()).hexdigest())

# Bundle the same collector into the independent HTTP plugin, with its own namespace.
# Generated copies live only in the ZIP: one reviewed source of inventory behavior.
connector = root / 'extensions/plg_system_nicodewebmonitor'
output = root / f'dist/plg_system_nicodewebmonitor-{version}.zip'
files = {p.relative_to(connector).as_posix(): source_bytes(p) for p in connector.rglob('*') if p.is_file()}
for file in (source / 'src/Inventory').glob('*.php'):
    files['src/Inventory/' + file.name] = source_bytes(file).replace(
        b'Nicode\\Plugin\\Console\\NicodeWebMonitor', b'Nicode\\Plugin\\System\\NicodeWebMonitor')
files['LICENSE.txt'] = source_bytes(root / 'LICENSE')
files['src/Transport/RequestBudget.php'] = source_bytes(root / 'tools/RequestBudget.php').replace(b'Nicode\\Security', b'Nicode\\Plugin\\System\\NicodeWebMonitor\\Transport')
for path in (root / 'tools/connection').glob('*.php'):
    files['src/Connection/' + path.name] = source_bytes(path).replace(b'Nicode\\Connection', b'Nicode\\Plugin\\System\\NicodeWebMonitor\\Connection')
files['src/Maintenance/CapabilityPolicy.php'] = source_bytes(root / 'tools/CapabilityPolicy.php').replace(b'Nicode\\Maintenance', b'Nicode\\Plugin\\System\\NicodeWebMonitor\\Maintenance')
files['src/Maintenance/SafeConfiguration.php'] = source_bytes(root / 'tools/SafeConfiguration.php').replace(b'Nicode\\Maintenance', b'Nicode\\Plugin\\System\\NicodeWebMonitor\\Maintenance')
files['src/Maintenance/CredentialVault.php'] = source_bytes(root / 'extensions/com_nicodewebmonitor/administrator/src/Service/CredentialVault.php').replace(b'Nicode\\Component\\NicodeWebMonitor\\Administrator\\Service', b'Nicode\\Plugin\\System\\NicodeWebMonitor\\Maintenance')
for name in ['JoomlaRuntime', 'PrivateClone', 'ClonePlan', 'CloneCrypto', 'CloneDatabaseContract', 'CloneConfiguration', 'CloneDatabase', 'CloneFiles', 'CloneIdentity', 'CloneArchive', 'CloneStore', 'CloneSource', 'CloneTarget', 'CloneTransferClient', 'RemoteFiles', 'RemoteUsers', 'AdminAccess', 'SecurityContract', 'SecuritySignatures', 'SecurityFiles', 'CoreIntegrity', 'AutomaticUpdatePolicy', 'BackupOperations', 'FileSnapshot', 'DatabaseSnapshot', 'SiteSnapshot', 'TreeOperations', 'TreeManifest', 'ResumableFile', 'ResumableTree', 'ResumableDatabase', 'ResumableSite', 'ExtensionUpdate', 'ExtensionEnvironment', 'UpdateCancellation', 'UpdateReview', 'MaintenanceGate', 'CoreDispatch', 'CorePlan', 'CoreOperation', 'CoreUpdatePreflight', 'InstalledCore', 'NativeCoreUpdate', 'PackageReceipt', 'PackageState', 'PackagePreflight', 'PackageOperation', 'NativePackageUpdate', 'DeploymentPlan', 'DeploymentArchive']:
    files['src/Maintenance/' + name + '.php'] = source_bytes(root / 'tools' / (name + '.php')).replace(
        b'Nicode\\Maintenance', b'Nicode\\Plugin\\System\\NicodeWebMonitor\\Maintenance').replace(b'Nicode\\Connection', b'Nicode\\Plugin\\System\\NicodeWebMonitor\\Connection')
with zipfile.ZipFile(output, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
    for name, content in sorted(files.items()):
        info = zipfile.ZipInfo(name, (2026, 1, 1, 0, 0, 0))
        info.compress_type = zipfile.ZIP_DEFLATED
        info.external_attr = 0o100644 << 16
        archive.writestr(info, content)
print(output.name, hashlib.sha256(output.read_bytes()).hexdigest())

# Native Joomla scheduler plugin; no tasks are created during installation.
source = root / 'extensions/plg_task_nicodewebmonitor'
output = root / f'dist/plg_task_nicodewebmonitor-{version}.zip'
with zipfile.ZipFile(output, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
    files = {p.relative_to(source).as_posix(): source_bytes(p) for p in source.rglob('*') if p.is_file()}
    files['LICENSE.txt'] = source_bytes(root / 'LICENSE')
    for name, content in sorted(files.items()):
        info = zipfile.ZipInfo(name, (2026, 1, 1, 0, 0, 0))
        info.compress_type = zipfile.ZIP_DEFLATED
        info.external_attr = 0o100644 << 16
        archive.writestr(info, content)
print(output.name, hashlib.sha256(output.read_bytes()).hexdigest())

# Native authentication handler belongs only to the connector package.
source = root / 'extensions/plg_authentication_nicodewebmonitor'
files = {p.relative_to(source).as_posix(): source_bytes(p) for p in source.rglob('*') if p.is_file()}
files['LICENSE.txt'] = source_bytes(root / 'LICENSE')
write_zip(root / f'dist/plg_authentication_nicodewebmonitor-{version}.zip', files)

# User-facing connector component and the two independent package owners.
source = root / 'extensions/com_nicodeconnector'
files = {p.relative_to(source).as_posix(): source_bytes(p) for p in source.rglob('*') if p.is_file()}
files['LICENSE.txt'] = source_bytes(root / 'LICENSE')
files.update(connection_files(b'Nicode\\Component\\NicodeConnector'))
files.update(brand_files())
files['administrator/tmpl/release-channel.php']=source_bytes(root / 'tools/release-channel-view.php')
files['administrator/src/Service/CapabilityPolicy.php'] = source_bytes(root / 'tools/CapabilityPolicy.php').replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeConnector\\Administrator\\Service')
for name in ['JoomlaRuntime', 'PrivateClone', 'ClonePlan', 'CloneCrypto', 'CloneDatabaseContract']:
    files['administrator/src/Service/' + name + '.php'] = source_bytes(root / 'tools' / (name + '.php')).replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeConnector\\Administrator\\Service').replace(b'Nicode\\Connection', b'Nicode\\Component\\NicodeConnector\\Administrator\\Connection')
files['administrator/src/Service/AdminAccess.php'] = source_bytes(root / 'tools/AdminAccess.php').replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeConnector\\Administrator\\Service')
files['administrator/src/Service/RemoteFiles.php'] = source_bytes(root / 'tools/RemoteFiles.php').replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeConnector\\Administrator\\Service')
files['administrator/src/Service/RemoteUsers.php'] = source_bytes(root / 'tools/RemoteUsers.php').replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeConnector\\Administrator\\Service')
files['administrator/src/Service/SecurityContract.php'] = source_bytes(root / 'tools/SecurityContract.php').replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeConnector\\Administrator\\Service')
files['administrator/src/Service/CoreIntegrity.php'] = source_bytes(root / 'tools/CoreIntegrity.php').replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeConnector\\Administrator\\Service')
files['administrator/src/Service/ReleaseChannel.php'] = source_bytes(root / 'tools/ReleaseChannel.php').replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeConnector\\Administrator\\Service')
files['administrator/src/Service/TransactionalAsset.php'] = source_bytes(root / 'tools/TransactionalAsset.php').replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeConnector\\Administrator\\Service')
files['administrator/src/Service/SafeConfiguration.php'] = source_bytes(root / 'tools/SafeConfiguration.php').replace(b'Nicode\\Maintenance', b'Nicode\\Component\\NicodeConnector\\Administrator\\Service')
files['administrator/src/Service/InventorySchema.php'] = source_bytes(root / 'extensions/plg_console_nicodewebmonitor/src/Inventory/InventorySchema.php').replace(b'Nicode\\Plugin\\Console\\NicodeWebMonitor\\Inventory', b'Nicode\\Component\\NicodeConnector\\Administrator\\Service')
files['administrator/src/Service/CredentialVault.php'] = source_bytes(
    root / 'extensions/com_nicodewebmonitor/administrator/src/Service/CredentialVault.php').replace(
        b'Nicode\\Component\\NicodeWebMonitor', b'Nicode\\Component\\NicodeConnector')
write_zip(root / f'dist/com_nicodeconnector-{version}.zip', files)

for package, children in {
    'nicodemonitor': ['com_nicodewebmonitor', 'plg_task_nicodewebmonitor'],
    'nicodeconnector': ['plg_system_nicodewebmonitor', 'plg_authentication_nicodewebmonitor', 'com_nicodeconnector'],
}.items():
    manifest = 'pkg_' + package + '.xml'
    files = {manifest: source_bytes(root / 'extensions' / ('pkg_' + package) / manifest),
        'script.php': source_bytes(root / 'extensions' / ('pkg_' + package) / 'script.php')}
    files['LICENSE.txt'] = source_bytes(root / 'LICENSE')
    for child in children:
        files['packages/' + child + '.zip'] = (root / 'dist' / (child + f'-{version}.zip')).read_bytes()
    write_zip(root / 'dist' / ('pkg_' + package + f'-{version}.zip'), files)

# Publish checksums for exactly the two user installers of this build, never stale ZIPs.
installers = [root / 'dist' / f'pkg_{name}-{version}.zip' for name in ['nicodeconnector','nicodemonitor']]
(root / 'dist/SHA256SUMS.txt').write_text(''.join(
    hashlib.sha256(path.read_bytes()).hexdigest() + '  ' + path.name + '\n' for path in installers
), encoding='ascii', newline='\n')
