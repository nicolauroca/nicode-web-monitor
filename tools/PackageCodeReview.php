<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Bounded lexical inspection of data. Never extracts, includes or executes package code. */
final class PackageCodeReview
{
    public const VERSION='1.0.0';
    public static function eicar(string $bytes):bool{$pattern='X5O!P%@AP[4'.chr(92).'PZX54(P^)7CC)7}$'.'EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';return str_contains($bytes,$pattern);}
    public static function inspect(string $path,string $hash):array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$hash)||!is_file($path)||is_link($path)||filesize($path)>67108864||!hash_equals($hash,hash_file('sha256',$path)))throw new \RuntimeException('package_integrity_failed');
        $r=['engine'=>self::VERSION,'package_sha256'=>$hash,'files'=>0,'code_files'=>0,'scanned_bytes'=>0,'noncode_files'=>0,'complete'=>true,'findings'=>[],'limits'=>[]];$budget=0;$deadline=microtime(true)+12;
        self::walk($path,'',0,$budget,$deadline,$r);
        if(!hash_equals($hash,hash_file('sha256',$path)))throw new \RuntimeException('package_integrity_failed');
        usort($r['findings'],static fn($a,$b)=>[$a['file'],$a['line'],$a['rule']]<=>[$b['file'],$b['line'],$b['rule']]);
        $r['review_hash']=self::fingerprint($r);return $r;
    }
    public static function fingerprint(array $r):string{unset($r['review_hash']);return hash('sha256',json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));}
    private static function limited(array &$r,string $file,string $reason):void{$r['complete']=false;if(count($r['limits'])<100)$r['limits'][]=['file'=>$file,'reason'=>$reason];}
    private static function walk(string $path,string $prefix,int $depth,int &$budget,float $deadline,array &$r):void
    {
        $zip=PackagePreflight::open($path,$budget);
        try{for($i=0;$i<$zip->numFiles;$i++){
            $s=$zip->statIndex($i);$name=$s['name'];if(str_ends_with($name,'/'))continue;$file=$prefix.$name;$r['files']++;
            if(strlen($file)>300){self::limited($r,mb_strcut($file,0,300,'UTF-8'),'path_budget');continue;}
            if($r['files']>12000||microtime(true)>$deadline){self::limited($r,$file,'execution_budget');break;}
            if(preg_match('/\.(?:zip|phar)$/iD',$name)){
                if($depth>=1||!str_ends_with(strtolower($name),'.zip')){self::limited($r,$file,'opaque_archive');continue;}
                $bytes=$zip->getFromIndex($i);$temp=tempnam(sys_get_temp_dir(),'nwm-code-');if($temp===false)throw new \RuntimeException('inspection_unavailable');
                try{if(!is_string($bytes)||file_put_contents($temp,$bytes)!==strlen($bytes))throw new \RuntimeException('inspection_unavailable');unset($bytes);self::walk($temp,$file.'!/',1,$budget,$deadline,$r);}finally{unlink($temp);}continue;
            }
            $code=(bool)preg_match('/\.(?:php\d*|phtml|inc|js|mjs|cjs|sql)$/iD',$name);
            if($s['size']>524288){if($code)self::limited($r,$file,'file_size');else $r['noncode_files']++;continue;}
            if($r['scanned_bytes']+$s['size']>33554432){self::limited($r,$file,'byte_budget');break;}
            $bytes=$zip->getFromIndex($i);if(!is_string($bytes)||strlen($bytes)!==$s['size'])throw new \RuntimeException('inspection_unavailable');$r['scanned_bytes']+=strlen($bytes);
            $phpFile=(bool)preg_match('/\.(?:php\d*|phtml|inc)$/iD',$name);$short=($phpFile||(!str_contains($bytes,"\0")&&mb_check_encoding($bytes,'UTF-8')))&&(bool)preg_match('/<\?(?!php\b|=|xml\b)/i',$bytes);$php=$short||stripos($bytes,'<?php')!==false||str_contains($bytes,'<?=')||$phpFile;
            if($code||$php)$r['code_files']++;else $r['noncode_files']++;
            $signals=[];$add=static function(string $rule,string $severity,int $line)use(&$signals){if(isset($signals[$rule]))$signals[$rule]['occurrences']++;else $signals[$rule]=['rule'=>$rule,'severity'=>$severity,'line'=>$line,'occurrences'=>1];};
            if(self::eicar($bytes))$add('EICAR-Test-File','critical',1);
            if($php){
                if(preg_match('/\.(?:jpe?g|png|gif|webp|ico)$/iD',$name))$add('php-in-image','high',1);
                $tokens=token_get_all($bytes);$previous=null;$seen=0;
                foreach($tokens as $index=>$t){if(++$seen>100000){self::limited($r,$file,'token_budget');break;}
                    if(is_array($t)&&in_array($t[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))continue;
                    if(is_array($t)){
                        if(($t[0]===T_INLINE_HTML&&preg_match('/<\?(?!php\b|=|xml\b)/i',$t[1]))||($t[0]===T_OPEN_TAG&&!preg_match('/^<\?php\b/i',$t[1])))self::limited($r,$file,'php_short_tags');
                        if($t[0]===T_EVAL)$add('php-eval','high',$t[2]);
                        if(in_array($t[0],[T_STRING,T_NAME_FULLY_QUALIFIED],true)&&!in_array($previous,[T_OBJECT_OPERATOR,T_NULLSAFE_OBJECT_OPERATOR,T_DOUBLE_COLON,T_FUNCTION,T_NEW],true)){
                            $j=$index+1;while(isset($tokens[$j])&&is_array($tokens[$j])&&in_array($tokens[$j][0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))$j++;
                            if(($tokens[$j]??null)==='('){$fn=strtolower(ltrim($t[1],'\\'));$rule=match($fn){'exec','shell_exec','system','passthru','proc_open','popen'=>'process-execution','unserialize'=>'object-deserialization','curl_exec','fsockopen','pfsockopen','stream_socket_client'=>'network-access','file_put_contents','unlink','rmdir','rename','chmod','chown'=>'filesystem-write',default=>null};if($rule)$add($rule,in_array($rule,['network-access','filesystem-write'],true)?'info':'warning',$t[2]);}
                        }
                        $previous=$t[0];
                    }else{if($t==='`')$add('shell-backticks','warning',1);$previous=$t;}
                }unset($tokens);
            }
            if(preg_match('/\.(?:mjs|cjs|js)$/iD',$name)&&preg_match('/\beval\s*\(\s*(?:atob|unescape|String\s*\.\s*fromCharCode)\s*\(/',$bytes))$add('javascript-decoded-execution','warning',1);
            if(str_ends_with(strtolower($name),'.sql')&&preg_match('/\b(?:DROP\s+(?:TABLE|DATABASE)\s+|TRUNCATE\s+(?:TABLE\s+)?)[`\w#]/i',$bytes))$add('destructive-schema-statement','warning',1);
            foreach($signals as $signal){if(count($r['findings'])>=500){self::limited($r,$file,'finding_budget');break;}$r['findings'][]=['file'=>$file]+$signal;}
        }}finally{$zip->close();}
    }
    public static function eligible(array $r):bool{return ($r['engine']??'')===self::VERSION&&($r['complete']??false)===true&&!array_filter($r['findings']??[],static fn($f)=>$f['severity']==='critical')&&isset($r['review_hash'])&&hash_equals($r['review_hash'],self::fingerprint($r));}
}
