<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Base tables and a separately provisioned database account; never a general SQL API. */
final class CloneDatabaseContract
{
    public static function identifier(string $value):string {
        if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D',$value))throw new \InvalidArgumentException('clone_database_invalid');return $value;
    }
    public static function prefix(string $value):string {
        if(!preg_match('/^[a-z][a-z0-9_]{0,14}_$/D',$value))throw new \InvalidArgumentException('clone_database_invalid');return $value;
    }
    public static function table(string $name,string $prefix):string {
        self::prefix($prefix);self::identifier($name);if(!str_starts_with($name,$prefix)||strlen($name)===strlen($prefix)||str_starts_with($name,$prefix.'nwm_'))throw new \InvalidArgumentException('clone_database_invalid');return $name;
    }
    /** Mask quoted data/identifiers, reject executable comments and extra statements. */
    private static function syntax(string $sql,?array &$references=null):string {
        $out='';$length=strlen($sql);$references=[];$depth=0;$definitionStart=0;
        for($i=0;$i<$length;$i++){
            $ch=$sql[$i];if($ch==="'"||$ch==='`'){
                $quote=$ch;$start=$i;$closed=false;$prefix=$out;$isReference=$quote==='`'&&preg_match('/\bREFERENCES\s*$/i',$out);$out.=' ';
                while(++$i<$length){if($sql[$i]==='\\'&&$quote==="'"){if(++$i>=$length)throw new \RuntimeException('clone_schema_unsupported');continue;}if($sql[$i]===$quote){if(($sql[$i+1]??'')===$quote){$i++;continue;}$closed=true;break;}}
                if(!$closed)throw new \RuntimeException('clone_schema_unsupported');if($isReference)$references[]=str_replace('``','`',substr($sql,$start+1,$i-$start-1));
                if($quote==='`'){
                    $tail=ltrim(substr($sql,$i+1));if(str_starts_with($tail,'(')){
                        $section=substr($prefix,$definitionStart);$index=(bool)preg_match('/^\s*(?:(?:PRIMARY|UNIQUE|FULLTEXT|SPATIAL)\s+(?:KEY|INDEX)|KEY|INDEX|(?:CONSTRAINT\s+)?FOREIGN\s+KEY)\b/i',$section);
                        $table=$depth===0&&preg_match('/^CREATE\s+TABLE\s*$/i',$prefix);$indexName=$depth===1&&$index&&preg_match('/\b(?:KEY|INDEX)\s*$/i',$prefix);$prefixLength=$depth===2&&$index&&preg_match('/^\(\s*[1-9][0-9]{0,4}\s*\)/',$tail);
                        // Quoted function names cannot disappear into the identifier mask.
                        // Prefix lengths are allowed only at the normal index-column depth.
                        if(!$table&&!$isReference&&!$indexName&&!$prefixLength)throw new \RuntimeException('clone_schema_unsupported');
                    }
                }
                $out.=' ';continue;
            }
            if($ch===';'||$ch==='"'||$ch==='\0'||$ch==='#'||substr($sql,$i,2)==='/*'||substr($sql,$i,2)==='--'||ord($ch)<32&&!in_array($ch,["\n","\r","\t"],true))throw new \RuntimeException('clone_schema_unsupported');$out.=$ch;if($ch==='('){$depth++;if($depth===1)$definitionStart=strlen($out);}elseif($ch===')'){if(--$depth<0)throw new \RuntimeException('clone_schema_unsupported');}elseif($ch===','&&$depth===1)$definitionStart=strlen($out);
        }if($depth!==0)throw new \RuntimeException('clone_schema_unsupported');return strtoupper($out);
    }
    public static function schema(string $name,string $prefix,#[\SensitiveParameter] string $sql):string {
        self::table($name,$prefix);
        if(strlen($sql)>524288||!mb_check_encoding($sql,'UTF-8')||!preg_match('/^CREATE TABLE `'.preg_quote($name,'/').'`\s*\(/D',$sql))throw new \RuntimeException('clone_schema_unsupported');$references=[];$syntax=self::syntax($sql,$references);
        if(preg_match('/\b(?:SELECT|UNION|INSERT|UPDATE|DELETE|DROP|ALTER|RENAME|GRANT|REVOKE|TRIGGER|EVENT|PROCEDURE|FUNCTION|DEFINER|TABLESPACE|PARTITION|CONNECTION|GENERATED|VIRTUAL|STORED|INTO|OUTFILE|INFILE|LOAD_FILE)\b/',$syntax)){
            // SHOW CREATE uses ON UPDATE CURRENT_TIMESTAMP on ordinary timestamp columns.
            $withoutTimestamp=preg_replace('/\bON\s+UPDATE\s+CURRENT_TIMESTAMP(?:\s*\(\s*\d*\s*\))?/','',$syntax);
            $withoutTimestamp=preg_replace('/\bON\s+(?:UPDATE|DELETE)\s+(?:CASCADE|RESTRICT|NO\s+ACTION|SET\s+NULL)\b/','',$withoutTimestamp);
            if(preg_match('/\b(?:SELECT|UNION|INSERT|UPDATE|DELETE|DROP|ALTER|RENAME|GRANT|REVOKE|TRIGGER|EVENT|PROCEDURE|FUNCTION|DEFINER|TABLESPACE|PARTITION|CONNECTION|GENERATED|VIRTUAL|STORED|INTO|OUTFILE|INFILE|LOAD_FILE)\b/',$withoutTimestamp))throw new \RuntimeException('clone_schema_unsupported');
        }
        preg_match_all('/\bENGINE\s*=\s*([A-Z0-9_]+)/',$syntax,$engines);
        if(preg_match('/\b(?:DATA|INDEX)\s+DIRECTORY\b/',$syntax)||str_contains(preg_replace('/\b[0-9]+\.[0-9]+\b/','0',$syntax),'.')||preg_match_all('/\bREFERENCES\b/',$syntax)!==count($references)||count($engines[1])!==1||!in_array($engines[1][0],['INNODB','MEMORY'],true)||preg_match('/\b(?:AS|LIKE)\s+TABLE\b/',$syntax))throw new \RuntimeException('clone_schema_unsupported');
        // Type/structural parentheses and the few passive expressions used by supported schemas.
        $allowed=['TABLE','KEY','PRIMARY','UNIQUE','CHECK','FOREIGN','REFERENCES','FULLTEXT','SPATIAL','BIT','TINYINT','SMALLINT','MEDIUMINT','INT','INTEGER','BIGINT','DECIMAL','NUMERIC','FLOAT','DOUBLE','REAL','CHAR','VARCHAR','BINARY','VARBINARY','ENUM','SET','DATETIME','TIMESTAMP','TIME','CURRENT_TIMESTAMP','JSON_VALID','JSON_TYPE','LENGTH','CHAR_LENGTH','OCTET_LENGTH'];
        preg_match_all('/\b([A-Z_][A-Z0-9_]*)\s*\(/',$syntax,$calls);foreach($calls[1] as $call)if(!in_array($call,$allowed,true))throw new \RuntimeException('clone_schema_unsupported');
        foreach($references as $reference)self::table($reference,$prefix);
        return $sql;
    }
    public static function references(#[\SensitiveParameter] string $sql):array {$references=[];self::syntax($sql,$references);return $references;}
    private static function literalGrant(string $pattern,bool $literalWildcards):string {
        $out='';for($i=0;$i<strlen($pattern);$i++){$ch=$pattern[$i];if($ch==='\\'){if(!isset($pattern[$i+1])||!in_array($pattern[$i+1],['_','%','\\'],true))throw new \RuntimeException('clone_database_permissions');$out.=$pattern[++$i];continue;}
            if(!$literalWildcards&&in_array($ch,['_','%'],true))throw new \RuntimeException('clone_database_permissions');$out.=$ch;}return $out;
    }
    /** SHOW GRANTS must prove exact database scope, including wildcard semantics and absence of roles. */
    public static function grants(string $database,array $grants,bool $literalWildcards=false):array {
        self::identifier($database);if(!$grants||count($grants)>32)throw new \RuntimeException('clone_database_permissions');$rights=[];
        foreach($grants as $grant){
            if(!is_string($grant)||strlen($grant)>16384||preg_match('/\bWITH GRANT OPTION\b/i',$grant))throw new \RuntimeException('clone_database_permissions');
            if(preg_match('/^GRANT USAGE ON \*\.\* TO /D',$grant))continue;
            if(!preg_match('/^GRANT ([A-Z_, ]+) ON `((?:``|[^`])+)`\.\* TO /D',$grant,$m)||self::literalGrant(str_replace('``','`',$m[2]),$literalWildcards)!==$database)throw new \RuntimeException('clone_database_permissions');
            foreach(explode(',',$m[1]) as $right)$rights[trim($right)]=true;
        }
        $required=['SELECT','INSERT','UPDATE','DELETE','CREATE','DROP','ALTER','INDEX','REFERENCES'];if(!isset($rights['ALL PRIVILEGES']))foreach($required as $right)if(!isset($rights[$right]))throw new \RuntimeException('clone_database_permissions');
        return ['database'=>$database,'restricted'=>true,'rights'=>$required];
    }
}
