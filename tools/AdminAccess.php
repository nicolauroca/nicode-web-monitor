<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Fixed access and activity wire contracts; never accept an arbitrary redirect or user supplied command. */
final class AdminAccess
{
    public const STATES=['issued','consuming','mfa_pending','active','existing_session','cancelled','expired','revoked','failed'];
    public const EVENTS=['credentials_accepted','login_completed','login_failed','logout','sso_requested','sso_redeemed','sso_expired','sso_revoked','user_changed','extension_changed'];
    public const ERRORS=[
        'access_not_prepared'=>'Un superusuario local debe elegir una cuenta sin privilegios de superusuario y con MFA activo en Conector → Acceso al administrador.',
        'access_mfa_required'=>'Esta cuenta necesita un método MFA activo y no puede pertenecer a grupos excluidos de MFA. Configúralo en el propio Joomla.',
        'access_account_unavailable'=>'La cuenta elegida está bloqueada, requiere cambio de contraseña, es superusuario o no puede entrar al administrador.',
        'access_scope_changed'=>'Ha cambiado la autorización local. Consulta y revisa de nuevo las opciones.',
        'access_confirmation_required'=>'Revisa la cuenta, la duración y confirma expresamente el acceso.',
        'access_ticket_unavailable'=>'El pase no está disponible, ha caducado o ya se ha utilizado. Consulta su estado antes de solicitar otro.',
        'access_request_changed'=>'Ese intento no coincide con la solicitud registrada. No se ha generado otro pase.',
        'access_existing_session'=>'Ya hay una sesión abierta en este navegador. Se conserva esa identidad; no se cambia de cuenta.',
        'access_permission_revoked'=>'Se ha retirado la autorización. No se admite el pase y se revocan sus sesiones Nicode.',
        'access_login_failed'=>'Joomla no ha confirmado el acceso. El pase se ha consumido y no puede reutilizarse.',
        'access_busy'=>'Hay demasiados accesos pendientes o una operación concurrente. Consulta los existentes.',
        'access_rate_limited'=>'Se han alcanzado las consultas permitidas. Espera un minuto y vuelve al mismo pase mientras siga vigente.',
        'access_session_revoke_failed'=>'No se ha podido confirmar la retirada de alguna sesión. Conserva el motor habilitado y revisa el almacenamiento de sesiones del hosting.',
        'activity_not_shared'=>'El Conector no permite compartir actividad administrativa. La información anterior queda oculta.',
        'activity_invalid_response'=>'No se ha confirmado un lote completo de actividad. No se avanza el seguimiento.',
    ];
    public static function hex(mixed $v,int $length=64):string{if(!is_string($v)||!preg_match('/^[a-f0-9]{'.$length.'}$/D',$v))throw new \InvalidArgumentException('access_request_changed');return $v;}
    public static function operation(string $op):string{if(!preg_match('/^access-[a-f0-9]{32}$/D',$op))throw new \InvalidArgumentException('access_request_changed');return $op;}
    public static function text(mixed $v,int $length=160):string{return is_string($v)&&mb_check_encoding($v,'UTF-8')?mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/u',' ',$v)),0,$length):'';}
    public static function hash(array $v):string{return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR));}
    public static function receipt(array $r,string $op):array{
        self::operation($op);if(($r['operation']??'')!==$op||!in_array($r['state']??'',self::STATES,true))throw new \RuntimeException('access_request_changed');
        foreach(['issued_at','expires_at','session_expires_at'] as $k)if(!is_int($r[$k]??null)||$r[$k]<0)throw new \RuntimeException('access_request_changed');
        if(!is_string($r['account']??null)||strlen($r['account'])>640||!is_bool($r['mfa_required']??null)||!is_string($r['reason']??null)||strlen($r['reason'])>80)throw new \RuntimeException('access_request_changed');
        return array_intersect_key($r,array_flip(['operation','state','issued_at','expires_at','session_expires_at','account','mfa_required','reason']));
    }
    public static function activity(array $r):array{
        self::hex($r['epoch']??'',32);self::hex($r['revision']??'');foreach(['oldest','latest','after','next','dropped','observed_at'] as $k)if(!is_int($r[$k]??null)||$r[$k]<0)throw new \RuntimeException('activity_invalid_response');
        if($r['after']>$r['next']||$r['next']>$r['latest']||!is_bool($r['has_more']??null)||!is_bool($r['identities']??null)||!is_bool($r['sources']??null)||!is_array($r['items']??null)||!array_is_list($r['items'])||count($r['items'])>100)throw new \RuntimeException('activity_invalid_response');$last=$r['after'];
        foreach($r['items'] as &$item){if(!is_array($item)||!is_int($item['id']??null)||$item['id']<=$last||$item['id']>$r['next']||!is_int($item['at']??null)||$item['at']<0||!in_array($item['type']??'',self::EVENTS,true))throw new \RuntimeException('activity_invalid_response');$last=$item['id'];
            foreach(['subject','actor','source','detail'] as $k)if(!is_string($item[$k]??null)||!mb_check_encoding($item[$k],'UTF-8')||mb_strlen($item[$k])>160)throw new \RuntimeException('activity_invalid_response');
            foreach(['actor','source'] as $k)if($item[$k]!==''&&!preg_match('/^[a-f0-9]{24}$/D',$item[$k]))throw new \RuntimeException('activity_invalid_response');if($item['at']>time()+60)throw new \RuntimeException('activity_invalid_response');
            if(!$r['identities']&&$item['subject']!=='')throw new \RuntimeException('activity_invalid_response');if(!$r['sources']&&$item['source']!=='')throw new \RuntimeException('activity_invalid_response');$item=array_intersect_key($item,array_flip(['id','at','type','subject','actor','source','detail']));
        }unset($item);if(($r['items']&&$last!==$r['next'])||(!$r['items']&&$r['next']!==$r['latest'])||($r['has_more']&&(count($r['items'])!==100||$r['next']>=$r['latest']))||(!$r['has_more']&&$r['next']!==$r['latest'])||$r['oldest']>$r['latest']||(($r['oldest']===0)!==($r['latest']===0))||$r['observed_at']>time()+60)throw new \RuntimeException('activity_invalid_response');return array_intersect_key($r,array_flip(['epoch','revision','oldest','latest','after','next','dropped','observed_at','has_more','identities','sources','items']));
    }
}
