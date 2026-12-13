"""Fresh install, upgrade, compound package and lost-effect protection using the installed CLI."""
import argparse,hashlib,io,json,re,subprocess,uuid,zipfile
from pathlib import Path
p=argparse.ArgumentParser(description=__doc__)
for name in ['site','php','output']:p.add_argument('--'+name,type=Path,required=True)
p.add_argument('--allow-disposable-writes',action='store_true',required=True);a=p.parse_args();a.output.mkdir(exist_ok=False);repo=Path(__file__).resolve().parents[1];checks=[]
def check(ok,label):
    if not ok:raise AssertionError(label)
    checks.append(label)
def cli(script,*args,data=None,allowed=(0,)):
    r=subprocess.run([str(a.php),str(script),*map(str,args)],input=None if data is None else json.dumps(data),text=True,capture_output=True,timeout=120)
    if r.returncode not in allowed:
        (a.output/'failure.txt').write_text(r.stdout+r.stderr,encoding='utf-8');raise RuntimeError('Native fixture failed; see private diagnostic')
    return json.loads(r.stdout)
def fixture(action,**data):return cli(repo/'tests/deployment_fixture.php',a.site.resolve(),'--allow-disposable-writes',data={'action':action,**data})
def package(version,element='nwmdeployqa',failed=False):
    file=a.output/f'{element}-{version}.zip'
    with zipfile.ZipFile(file,'x') as z:
        script='<scriptfile>script.php</scriptfile>' if failed else ''
        z.writestr(element+'.xml',f'<extension type="plugin" group="system" method="upgrade"><name>{element}</name><version>{version}</version>{script}<files><filename plugin="{element}">{element}.php</filename><filename>version.txt</filename></files></extension>')
        z.writestr(element+'.php',"<?php defined('_JEXEC') or die;");z.writestr('version.txt',version)
        if failed:z.writestr('script.php',"<?php class plgSystemNwmdeployqafailInstallerScript { public function preflight($type,$parent) { $p=JPATH_ROOT.'/.nwm-deploy-script-counter'; file_put_contents($p,(string)((int)@file_get_contents($p)+1)); return false; } }")
    return file.resolve()
def compound():
    child=package('1.0.0','nwmdeployqachild');file=a.output/'compound.zip'
    with zipfile.ZipFile(file,'x') as z:
        z.writestr('pkg_nwmdeployqa.xml','<extension type="package" method="upgrade"><name>NWM Deployment QA</name><packagename>nwmdeployqa</packagename><version>1.0.0</version><files folder="packages"><file type="plugin" id="nwmdeployqachild" group="system">child.zip</file></files></extension>')
        z.writestr('packages/child.zip',child.read_bytes())
    return file.resolve()
profile={'joomla_min':'6.0.0','joomla_max':'6.3.0','php_min':'8.3.0','php_max':'8.6.0','mysql_min':'8.0.13','mariadb_min':'10.4.0','php_extensions':['curl','zip'],'dependencies':[],'conflicts':[],'evidence':'https://vendor.example.invalid/compatibility'}
def prepare(file,profile=profile):return fixture('prepare',operation='deploy-'+uuid.uuid4().hex,package=str(file),sha256=hashlib.sha256(file.read_bytes()).hexdigest(),profile=profile)
def worker():return cli(a.site.resolve()/'administrator/components/com_nicodeconnector/cli/maintenance.php')
def execute(plan):
    op=plan['operation'];fixture('queue',operation=op,review_hash=plan['review_hash']);check(fixture('status',operation=op)['status']=='queued','HTTP-equivalent confirmation only enqueues installation')
    check(worker()['operations'][0]['status']=='uncertain','installed CLI reserves and runs installer once')
    check(worker()['operations'][0]['status']=='verified','fresh installed CLI verifies versions and package ownership')
    return fixture('status',operation=op)
config=a.site/'configuration.php';original=config.read_bytes();mode=config.stat().st_mode;old=None;marker=a.site/'.nwm-deploy-script-counter';assert not marker.exists();store=a.output.resolve()/'private';store.mkdir()
try:
    config.chmod(0o600);changed,n=re.subn(rb'public \$offline = (?:false|true|0|1);',b'public $offline = true;',original);assert n==1;config.write_bytes(changed)
    old=fixture('setup',storage=str(store))
    for label in fixture('window_checks',storage=str(store))['checks']:check(True,label)
    one=package('1.0.0');plan=prepare(one);check(plan['status']=='prepared' and plan['plan']['targets'][0]['kind']=='install','fresh plugin preparation is installable without an existing ID')
    check(fixture('inspect')==[],'review never runs installer or creates extension rows')
    rejected=subprocess.run([str(a.php),str(repo/'tests/deployment_fixture.php'),str(a.site.resolve()),'--allow-disposable-writes'],input=json.dumps({'action':'queue','operation':plan['operation'],'review_hash':'0'*64}),text=True,capture_output=True,timeout=30)
    check(rejected.returncode!=0 and not (store/'gate/owner.json').exists(),'a different plan hash cannot enqueue or reserve maintenance')
    result=execute(plan);check(result['status']=='verified' and not (store/'gate/owner.json').exists(),'verified fresh installation releases shared maintenance')
    check(worker()['operations']==[],'verified installation is never dispatched again')
    two=package('1.1.0');updated=execute(prepare(two));check(updated['plan']['targets'][0]['from']=='1.0.0','same mechanism updates the exact installed identity')
    blocked=prepare(two);check(blocked['status']=='blocked','same-version reinstall cannot bypass downgrade protections')
    compound_result=execute(prepare(compound()));check(len(compound_result['plan']['targets'])==2,'package installs parent and declared child from packages folder')
    rows=fixture('inspect');parent=next(x for x in rows if x['type']=='package');child=next(x for x in rows if x['element']=='nwmdeployqachild');check(int(child['package_id'])==int(parent['extension_id']),'native package ownership is preserved')
    cancellable=prepare(package('1.2.0'));fixture('queue',operation=cancellable['operation'],review_hash=cancellable['review_hash']);fixture('cancel',operation=cancellable['operation'],review_hash=cancellable['review_hash']);check(worker()['operations']==[] and not (store/'gate/owner.json').exists(),'cancelled queued deployment never executes and releases maintenance')
    rotated=prepare(package('1.3.0'));fixture('queue',operation=rotated['operation'],review_hash=rotated['review_hash']);fixture('rotate_authority');check(worker()['operations'][0]['status']=='blocked','rotating local authority invalidates an already queued installation');check(not (store/'deployments'/rotated['operation']/'started.json').exists(),'changed authority blocks before vendor code or effects are reserved');fixture('cancel',operation=rotated['operation'],review_hash=rotated['review_hash'])
    failed=prepare(package('1.0.0','nwmdeployqafail',True));fixture('queue',operation=failed['operation'],review_hash=failed['review_hash']);worker();worker();worker();check(marker.read_text()=='1' and fixture('status',operation=failed['operation'])['status']=='uncertain','failed vendor script is not re-executed after uncertain effects')
    check((store/'gate/owner.json').is_file(),'uncertain vendor effects retain shared maintenance reservation')
    report={'passed':len(checks),'checks':checks,'native_installer':True,'installed_worker':True};(a.output/'result.json').write_text(json.dumps(report,indent=2),encoding='utf-8');print(json.dumps(report))
finally:
    if old:fixture('cleanup',old=old['old'])
    if marker.exists():marker.unlink()
    config.write_bytes(original);config.chmod(mode)
