<?php
declare(strict_types=1);
namespace Nicode\Maintenance;

/** Fixed frontend account operations. No passwords, MFA, API tokens or arbitrary user parameters. */
final class RemoteUsers
{
 public const ACTIONS=['create','edit','block','unblock','groups','reset_required','delete'];
 public const ERRORS=[
  'users_not_allowed'=>'El Conector no autoriza esta consulta o cambio. Revisa sus permisos de usuarios.',
  'users_protected'=>'Cuenta o grupo protegido: utiliza el administrador local de Joomla.',
  'users_changed'=>'La cuenta, grupos o autorización han cambiado. Prepara y revisa un plan nuevo.',
  'users_invalid'=>'Revisa los datos de la cuenta y los grupos elegidos.',
  'users_conflict'=>'El nombre de acceso o correo ya está en uso.',
  'users_busy'=>'Hay una operación pendiente para esta cuenta o se ha alcanzado el límite. Revisa los intentos existentes.',
  'users_content_owner'=>'La cuenta figura como autora de contenido Joomla. Reasigna el contenido localmente o bloquéala.',
  'users_confirmation_required'=>'Revisa la cuenta, los cambios y confirma el plan exacto.',
  'users_unavailable'=>'No se ha confirmado el resultado. Consulta el mismo intento; no repitas el cambio con otro identificador.',
  'users_already_desired'=>'La cuenta ya tiene esos datos o ese estado. No se ha preparado otro cambio.',
  'users_directory_limit'=>'La consulta supera 1.000 cuentas. Añade una búsqueda más concreta.',
 ];
 public static function hash(array $v):string{return hash('sha256',json_encode($v,JSON_THROW_ON_ERROR));}
 public static function operation(string $op):string{if(!preg_match('/^users-[a-f0-9]{32}$/D',$op))throw new \InvalidArgumentException('users_invalid');return $op;}
 public static function ids(array $v):array{if(!array_is_list($v)||!$v||count($v)>20)throw new \InvalidArgumentException('users_invalid');foreach($v as $id)if(!is_int($id)||$id<1)throw new \InvalidArgumentException('users_invalid');$v=array_values(array_unique($v));sort($v,SORT_NUMERIC);return $v;}
 public static function text(mixed $v,int $length):string{if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||preg_match('/[\x00-\x1f\x7f]/',$v)||mb_strlen(trim($v))<1||mb_strlen(trim($v))>$length)throw new \InvalidArgumentException('users_invalid');return trim($v);}
 public static function intent(string $action,int $id,array $data):array{
  if(!in_array($action,self::ACTIONS,true)||($action==='create'?$id!==0:$id<1))throw new \InvalidArgumentException('users_invalid');
  $fields=match($action){'create'=>['username','name','email','groups'],'edit'=>['name','email'],'groups'=>['groups'],default=>[]};if(array_diff(array_keys($data),$fields)||array_diff($fields,array_keys($data)))throw new \InvalidArgumentException('users_invalid');$out=[];
  foreach($fields as $f){$out[$f]=$f==='groups'?self::ids($data[$f]):self::text($data[$f],$f==='name'?120:100);}
  if(isset($out['username'])&&(mb_strlen($out['username'])<2||preg_match('/[\s<>"\x27%;()&]/u',$out['username'])))throw new \InvalidArgumentException('users_invalid');
  if(isset($out['email'])&&!filter_var($out['email'],FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('users_invalid');
  return ['action'=>$action,'user'=>$id,'data'=>$out];
 }
 public static function account(mixed $v):?array{
  if($v===null)return null;$keys=['id','username','name','email','blocked','reset_required','groups'];if(!is_array($v)||array_diff(array_keys($v),$keys)||array_diff($keys,array_keys($v))||!is_int($v['id'])||$v['id']<0||!is_bool($v['blocked'])||!is_bool($v['reset_required'])||!is_array($v['groups'])||self::ids($v['groups'])!==$v['groups'])throw new \RuntimeException('users_changed');
  foreach(['username','name','email'] as $f)if(($v[$f]!==null||$f==='username')&&(!is_string($v[$f])||!mb_check_encoding($v[$f],'UTF-8')||mb_strlen($v[$f])>255||preg_match('/[\x00-\x1f\x7f]/',$v[$f])))throw new \RuntimeException('users_changed');return $v;
 }
 public static function receiptPlan(array $p):void{
  $keys=['action','user','data','before','after','policy_revision','group_names'];if(array_diff(array_keys($p),$keys)||array_diff($keys,array_keys($p))||!is_array($p['group_names'])||count($p['group_names'])>20||!is_string($p['policy_revision'])||!preg_match('/^[a-f0-9]{32}$/D',$p['policy_revision']))throw new \RuntimeException('users_changed');
  $before=self::account($p['before']);$after=self::account($p['after']);if(($p['action']==='create'?($before!==null||($after['id']??-1)!==0):(($before['id']??0)!==$p['user']))||($p['action']==='delete'?($after!==null):($after===null)))throw new \RuntimeException('users_changed');
  if($p['action']!=='create'&&$after&&($after['id']!==$p['user']||$after['username']!==$before['username']))throw new \RuntimeException('users_changed');
  foreach($p['group_names'] as $id=>$name)if(!ctype_digit((string)$id)||!is_string($name)||!mb_check_encoding($name,'UTF-8')||mb_strlen($name)>255)throw new \RuntimeException('users_changed');
  foreach([...($before['groups']??[]),...($after['groups']??[])] as $id)if(!isset($p['group_names'][$id]))throw new \RuntimeException('users_changed');
  $expected=$before;switch($p['action']){case 'create':$d=$p['data'];$expected=['id'=>0,'username'=>$d['username'],'name'=>$d['name'],'email'=>$d['email'],'blocked'=>true,'reset_required'=>true,'groups'=>$d['groups']];break;case 'edit':$expected['name']=$p['data']['name'];$expected['email']=$p['data']['email'];break;case 'groups':$expected['groups']=$p['data']['groups'];break;case 'block':$expected['blocked']=true;break;case 'unblock':$expected['blocked']=false;break;case 'reset_required':$expected['reset_required']=true;break;case 'delete':$expected=null;break;default:throw new \RuntimeException('users_changed');}
  if($expected!==null){foreach($expected as $key=>$value)if($after[$key]!==$value)throw new \RuntimeException('users_changed');}
 }
}
