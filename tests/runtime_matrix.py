"""Run contracts and native regressions with separate PHP runtimes/disposable Joomla sites.

Matrix JSON: [{"label":"php83", "php":".../php.exe", "ini":".../php.ini", "site":"..."}].
Only private local paths, no credentials. Each runtime needs its own marked Joomla.
The clone fixture creates and boots only an owned copy of that known disposable site.
"""
import argparse
import concurrent.futures
import json
import os
from pathlib import Path
import re
import subprocess

p=argparse.ArgumentParser(description=__doc__)
p.add_argument('--matrix',type=Path,required=True)
p.add_argument('--output',type=Path,required=True)
p.add_argument('--allow-disposable-writes',action='store_true',required=True)
p.add_argument('--jobs',type=int,choices=[1,2,3,4],default=1,help='Independent sites in parallel; default limits native-process memory use')
a=p.parse_args();repo=Path(__file__).resolve().parents[1]
matrix=json.loads(a.matrix.read_text(encoding='utf-8'));assert isinstance(matrix,list) and 1<=len(matrix)<=4
sites=set();labels=set()
for row in matrix:
    assert set(row)=={'label','php','ini','site'} and all(isinstance(v,str) for v in row.values())
    assert re.fullmatch(r'[a-z0-9][a-z0-9-]{0,31}',row['label']) and row['label'] not in labels
    labels.add(row['label']);site=Path(row['site']).resolve();assert site.is_dir() and (site/'.nwm-disposable-core').is_file() and site not in sites
    sites.add(site);assert Path(row['php']).is_file() and Path(row['ini']).is_file()
a.output.mkdir(parents=True,exist_ok=True)

def exercise(row):
    output=a.output/row['label'];output.mkdir(exist_ok=True);results=[]
    env=os.environ.copy();env['PHPRC']=str(Path(row['ini']).resolve());env['PHP_INI_SCAN_DIR']=''
    def run(name,args):
        result=subprocess.run([row['php'],*args],cwd=repo,env=env,capture_output=True,text=True,encoding='utf-8',timeout=1200,creationflags=subprocess.CREATE_NO_WINDOW if os.name=='nt' else 0)
        (output/(name+'.log')).write_text(result.stdout+'\n'+result.stderr,encoding='utf-8')
        if result.returncode:raise RuntimeError(row['label']+': '+name+' failed; private diagnostics saved')
        try:value=json.loads(result.stdout)
        except ValueError:raise RuntimeError(row['label']+': '+name+' did not return a clean JSON result') from None
        results.append({'suite':name,**value});(output/'results.json').write_text(json.dumps(results,indent=2),encoding='utf-8');print(row['label'],name,value.get('passed','runtime verified'),flush=True)
        return value
    runtime=run('runtime',['-r','echo json_encode(["version"=>PHP_VERSION,"bits"=>PHP_INT_SIZE*8,"extensions"=>get_loaded_extensions()]);'])
    if runtime['bits']!=64 or not all(x in runtime['extensions'] for x in ['curl','openssl','sodium','mysqli','mbstring','intl','zip','gd']):raise RuntimeError('Complete 64-bit test runtime required')
    for suite in ['clone_crypto','clone_database_contract','clone_configuration','clone_plan','clone_store','clone_files','clone_transfer_endpoint','management_api_contract','remote_users_contract','remote_files_contract','package_code_review']:
        run(suite,['tests/'+suite+'.php'])
    for suite in ['security_native','management_api_native','remote_users_native','remote_files_native','clone_database_native','clone_database_capture','clone_database_roundtrip','clone_failures_native','clone_coordinator_native','clone_policy_native']:
        run(suite,['tests/'+suite+'.php',str(Path(row['site']).resolve()),'--allow-disposable-writes'])
    run('clone-installed-central',['tests/clone_pipeline_native.php',str(Path(row['site']).resolve()),'--allow-disposable-writes','--central-coordinator'])
    return {'label':row['label'],'version':runtime['version'],'suites':len(results)-1,'passed':sum(v.get('passed',0) for v in results)}

with concurrent.futures.ThreadPoolExecutor(max_workers=min(a.jobs,len(matrix))) as pool:summary=list(pool.map(exercise,matrix))
(a.output/'summary.json').write_text(json.dumps(summary,indent=2),encoding='utf-8');print(json.dumps(summary,indent=2))
