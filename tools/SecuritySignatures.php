<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Versioned, conservative indicators. Static inspection only; a heuristic is not an infection verdict. */
final class SecuritySignatures
{
    public const VERSION='1.0.0';
    public static function inspect(string $bytes,string $relative):array{
        $result=[];$eicar='X5O!P%@AP[4'.chr(92).'PZX54(P^)7CC)7}$'.'EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';
        if(str_contains($bytes,$eicar))$result[]=['kind'=>'signature','rule'=>'EICAR-Test-File','severity'=>'critical'];
        if(preg_match('/\.(?:jpe?g|png|gif|webp|bmp|ico)$/iD',$relative)&&preg_match('/<\?(?:php|=)/i',$bytes))$result[]=['kind'=>'suspicious','rule'=>'php-in-image','severity'=>'high'];
        if(str_contains($bytes,'<?')){
            $tokens=token_get_all($bytes);$clean=[];
            foreach($tokens as $t){if(is_array($t)){if(in_array($t[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))continue;$clean[]=['id'=>$t[0],'text'=>$t[1]];}else $clean[]=['id'=>0,'text'=>$t];}
            foreach($clean as $i=>$t){
                if($t['id']!==T_EVAL&&!($t['id']===T_STRING&&strtolower($t['text'])==='assert'))continue;
                if(($clean[$i+1]['text']??'')!=='(')continue;$depth=0;$decode=false;$input=false;
                foreach(array_slice($clean,$i+1,160) as $p){if($p['text']==='(')$depth++;if($p['text']===')'&&--$depth===0)break;
                    if($p['id']===T_STRING&&in_array(strtolower($p['text']),['base64_decode','gzinflate','gzuncompress','str_rot13','hex2bin'],true))$decode=true;
                    if($p['id']===T_VARIABLE&&in_array($p['text'],['$_GET','$_POST','$_REQUEST','$_COOKIE'],true))$input=true;
                }
                if($decode)$result[]=['kind'=>'suspicious','rule'=>'decoded-code-execution','severity'=>'high'];
                if($input)$result[]=['kind'=>'suspicious','rule'=>'request-code-execution','severity'=>'critical'];
            }
        }
        if(preg_match('/\.(?:mjs|cjs|js)$/iD',$relative)&&preg_match('/\beval\s*\(\s*(?:atob|unescape|String\s*\.\s*fromCharCode)\s*\(/',$bytes))$result[]=['kind'=>'suspicious','rule'=>'javascript-decoded-execution','severity'=>'warning'];
        $unique=[];foreach($result as $r)$unique[$r['rule']]=$r;return array_values($unique);
    }
}
