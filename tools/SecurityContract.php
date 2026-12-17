<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Read-only file security and an explicitly reviewed local reference. No file repair API. */
final class SecurityContract
{
    public const STATES=['queued','discovering','scanning','verifying','complete','failed','cancelled','revoked','interrupted'];
    public const COUNTS=['official_match','baseline_match','accepted','modified','missing','added','unreviewed','unsafe','unreadable','unstable','too_large'];
    public const SCOPES=['core','extensions','added','uploads','malware','remote_review'];
    public const MAX_FILES=30000;
    public const MAX_FINDINGS=300;
    public const ERRORS=[
        'security_not_prepared'=>'Prepara el análisis y su cron desde Seguridad en el Conector. Se necesita un superusuario local vigente.',
        'security_scope_changed'=>'Ha cambiado el alcance autorizado. Consulta las opciones del Conector y revisa de nuevo la selección.',
        'security_busy'=>'Hay un turno o una comprobación pendiente. Consulta su estado antes de solicitar otra.',
        'security_permission_revoked'=>'Se ha retirado el permiso o el ejecutor ya no está autorizado. El resultado parcial no acredita cobertura completa.',
        'security_identity_changed'=>'Joomla o las extensiones han cambiado durante la observación. Solicita otra cuando termine el mantenimiento.',
        'security_reference_unavailable'=>'No se ha podido verificar la referencia oficial exacta. Revisa conexión HTTPS, certificados y versión de Joomla.',
        'security_record_unavailable'=>'No está disponible ese resultado local. Conserva el diagnóstico y consulta la comprobación vigente.',
        'security_maintenance_busy'=>'El mantenimiento Nicode tiene prioridad. El siguiente turno continuará cuando no haya un instalador reservado.',
        'security_file_limit'=>'El sitio supera el límite de archivos de esta observación. La cobertura se indica como incompleta.',
        'security_directory_limit'=>'Una carpeta supera el límite de entradas. No se ha certificado su cobertura.',
        'security_directory_changed'=>'Una carpeta cambió durante el recorrido. Revisa la observación y repite cuando no haya escritores activos.',
        'security_av_configuration'=>'Revisa la ruta local de clamscan y su carpeta de bases oficiales; deben estar fuera del sitio publicado.',
        'security_av_database'=>'No se han reconocido bases oficiales legibles de ClamAV. Ejecuta freshclam desde el alojamiento.',
        'security_av_unavailable'=>'Este PHP CLI no puede ejecutar ClamAV. Revisa proc_open, permisos y el motor instalado en el alojamiento.',
        'security_av_scan_failed'=>'El antivirus no ha confirmado la lectura de todos los archivos del lote. No se presenta como un resultado limpio.',
        'security_av_timeout'=>'El antivirus ha agotado el tiempo del turno. Revisa recursos del alojamiento; no se ha completado la cobertura.',
        'security_signatures_changed'=>'Las firmas del antivirus cambiaron durante la observación. Inicia una nueva para utilizar una edición coherente.',
        'security_review_required'=>'Selecciona grupos revisables, indica el motivo y confirma los bytes observados. No se reconocen señales de malware con esta acción.',
        'security_review_changed'=>'Los archivos, permisos o referencia cambiaron desde la revisión. No se ha sustituido la referencia; solicita una observación nueva.',
        'security_review_expired'=>'La revisión tiene más de 24 horas. Realiza una observación nueva antes de reconocer cambios.',
        'security_remote_review_denied'=>'El Conector no permite reconocer referencias desde Central. Un superusuario local puede revisarlas en el sitio.',
        'security_stop_requested'=>'Se ha guardado la cancelación. Un turno que ya esté leyendo puede finalizar antes de recogerla; consulta el mismo resultado.',
        'security_scan_failed'=>'La observación no ha terminado correctamente. Revisa permisos, almacenamiento privado y el cron; no equivale a un resultado limpio.',
        'security_invalid_scope'=>'Selecciona al menos un alcance de archivos válido.',
    ];
    public static function text(mixed $v,int $limit=160):string{return is_string($v)&&mb_check_encoding($v,'UTF-8')?mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/u',' ',$v)),0,$limit):'';}
    public static function hash(array $data):string{
        $sort=function(array $v)use(&$sort):array{if(!array_is_list($v))ksort($v);foreach($v as &$x)if(is_array($x))$x=$sort($x);unset($x);return $v;};return hash('sha256',json_encode($sort($data),JSON_THROW_ON_ERROR));
    }
    public static function scopes(array $selected):array{
        if(!array_is_list($selected)||!$selected||count($selected)>6)throw new \InvalidArgumentException('security_invalid_scope');
        foreach($selected as $v)if(!is_string($v)||!in_array($v,self::SCOPES,true))throw new \InvalidArgumentException('security_invalid_scope');
        if(!array_intersect($selected,['core','extensions','added']))throw new \InvalidArgumentException('security_invalid_scope');
        return array_replace(array_fill_keys(self::SCOPES,false),array_fill_keys($selected,true));
    }
    public static function operation(string $op):string{if(!preg_match('/^security-[a-f0-9]{32}$/D',$op))throw new \InvalidArgumentException('security_invalid_operation');return $op;}
    public static function excluded(string $path):bool{
        if(!CoreIntegrity::path($path))return true;$parts=explode('/',strtolower($path));
        foreach($parts as $part)if(in_array($part,['.git','.svn','.hg','.local','node_modules','cache','tmp','logs','installation'],true))return true;
        $name=end($parts);return str_starts_with($name,'.env')||preg_match('/^(?:configuration|config|secrets?|credentials?)(?:\.|$)/D',$name)===1||preg_match('/\.(?:sql|sqlite[0-9]*|jpa|jps|log|bak|key|pem|pfx|p12)$/D',$name)===1;
    }
    public static function upload(string $path):bool{return str_starts_with($path,'images/')||str_starts_with($path,'uploads/');}
    public static function executable(string $path):bool{return preg_match('/\.(?:php[0-9]*|phtml|phar|inc|js|mjs|cjs|html?|svg|cgi|pl|py|sh|exe|dll)$/iD',$path)===1||str_ends_with($path,'/.htaccess')||$path==='.htaccess';}
    public static function eligible(string $path,array $scope):bool{return !self::excluded($path)&&(!self::upload($path)||($scope['uploads']??false)||self::executable($path));}
    public static function receipt(array $r,string $op):array{
        self::operation($op);if(($r['operation']??'')!==$op||!in_array($r['status']??'',self::STATES,true)||!is_string($r['version']??null)||strlen($r['version'])>40)throw new \RuntimeException('security_receipt_invalid');
        foreach(['created_at','completed_at','checked','total','discovery_errors','last_tick'] as $k)if(!is_int($r[$k]??null)||$r[$k]<0)throw new \RuntimeException('security_receipt_invalid');
        if($r['checked']>$r['total']||$r['total']>self::MAX_FILES||!is_array($r['counts']??null)||array_keys($r['counts'])!==self::COUNTS)throw new \RuntimeException('security_receipt_invalid');
        $sum=0;foreach($r['counts'] as $n){if(!is_int($n)||$n<0)throw new \RuntimeException('security_receipt_invalid');$sum+=$n;}if($sum!==$r['checked'])throw new \RuntimeException('security_receipt_invalid');
        foreach(['findings'=>self::MAX_FINDINGS,'groups'=>200] as $k=>$max)if(!is_array($r[$k]??null)||!array_is_list($r[$k])||count($r[$k])>$max)throw new \RuntimeException('security_receipt_invalid');
        foreach($r['findings'] as $f)if(!is_array($f)||!CoreIntegrity::path($f['path']??'')||self::excluded($f['path'])||!preg_match('/^[a-f0-9]{32}$/D',$f['id']??'')||!in_array($f['kind']??'',[...self::COUNTS,'signature','suspicious'],true)||!preg_match('/^[a-f0-9]{64}$/D',$f['group']??'')||!is_string($f['rule']??null)||strlen($f['rule'])>160)throw new \RuntimeException('security_receipt_invalid');
        foreach($r['groups'] as $g)if(!is_array($g)||!preg_match('/^[a-f0-9]{64}$/D',$g['id']??'')||!is_string($g['label']??null)||strlen($g['label'])>480||!is_bool($g['reviewable']??null)||!is_int($g['files']??null)||$g['files']<0)throw new \RuntimeException('security_receipt_invalid');
        if(!is_array($r['scopes']??null)||array_keys($r['scopes'])!==self::SCOPES)throw new \RuntimeException('security_receipt_invalid');foreach($r['scopes'] as $v)if(!is_bool($v))throw new \RuntimeException('security_receipt_invalid');
        if(!is_array($r['signals']??null)||!is_int($r['signals']['signature']??null)||!is_int($r['signals']['suspicious']??null)||!is_array($r['av']??null)||!is_array($r['review']??null)||!preg_match('/^[a-f0-9]{64}$/D',$r['review_hash']??''))throw new \RuntimeException('security_receipt_invalid');
        foreach(['checked','errors','skipped'] as $k)if(!is_int($r['av'][$k]??null)||$r['av'][$k]<0||$r['av'][$k]>self::MAX_FILES)throw new \RuntimeException('security_receipt_invalid');
        if(!in_array($r['av']['mode']??'',['off','heuristic','clamav'],true)||!is_bool($r['av']['fresh']??null)||!is_string($r['av']['engine']??null)||strlen($r['av']['engine'])>120||!is_int($r['av']['database_at']??null))throw new \RuntimeException('security_receipt_invalid');
        if(!in_array($r['review']['state']??'',['none','queued','verifying','accepted','failed','cancelled'],true)||!is_string($r['review']['reason']??null)||strlen($r['review']['reason'])>1000)throw new \RuntimeException('security_receipt_invalid');
        foreach(['reason','coverage'] as $k)if(!is_string($r[$k]??null)||strlen($r[$k])>80)throw new \RuntimeException('security_receipt_invalid');
        if($r['status']==='complete'&&($r['checked']!==$r['total']||$r['completed_at']<$r['created_at']))throw new \RuntimeException('security_receipt_invalid');
        foreach(['signature','suspicious'] as $k)if($r['signals'][$k]<0||$r['signals'][$k]>self::MAX_FILES*10)throw new \RuntimeException('security_receipt_invalid');
        foreach(['rule_checked','rule_skipped'] as $k)if(!is_int($r['av'][$k]??null)||$r['av'][$k]<0||$r['av'][$k]>self::MAX_FILES)throw new \RuntimeException('security_receipt_invalid');
        if(!is_int($r['review']['completed_at']??null)||$r['review']['completed_at']<0||!in_array($r['coverage'],['pending','complete','incomplete'],true))throw new \RuntimeException('security_receipt_invalid');
        foreach($r['findings'] as &$f){if(!in_array($f['severity']??'',['warning','critical'],true))throw new \RuntimeException('security_receipt_invalid');$f=array_intersect_key($f,array_flip(['id','path','group','kind','rule','severity']));}unset($f);
        foreach($r['groups'] as &$g){if(!is_bool($g['reviewed']??null)||$g['files']>self::MAX_FILES)throw new \RuntimeException('security_receipt_invalid');$g=array_intersect_key($g,array_flip(['id','label','files','reviewable','reviewed']));}unset($g);
        $r['signals']=array_intersect_key($r['signals'],array_flip(['signature','suspicious']));$r['av']=array_intersect_key($r['av'],array_flip(['mode','engine','database_at','fresh','checked','errors','skipped','rule_checked','rule_skipped']));$r['review']=array_intersect_key($r['review'],array_flip(['state','reason','completed_at']));
        $result=array_intersect_key($r,array_flip(['operation','status','version','created_at','completed_at','checked','total','discovery_errors','last_tick','counts','findings','groups','scopes','signals','av','review','review_hash','reason','coverage']));
        if(strlen(json_encode($result,JSON_THROW_ON_ERROR))>900000)throw new \RuntimeException('security_receipt_limit');return $result;
    }
    public static function fault(array $r):?bool{
        if($r['signals']['signature']>0||$r['signals']['suspicious']>0)return true;
        foreach(['modified','missing','added','unreviewed'] as $k)if($r['counts'][$k]>0)return true;
        if($r['status']!=='complete'||$r['coverage']!=='complete'||($r['scopes']['malware']&&($r['av']['mode']!=='clamav'||!$r['av']['fresh']||$r['av']['errors']||$r['av']['skipped'])))return null;return false;
    }
}
