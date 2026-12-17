<?php
declare(strict_types=1);
namespace Nicode\Maintenance;
require_once __DIR__.'/CloneDatabase.php';

/** Provision one new local administrator in an owned private clone, without loading its plugins. */
final class CloneIdentity
{
    public static function plan(string $username,string $name,string $email,#[\SensitiveParameter] string $passwordHash):array {
        if(!preg_match('/^nwm_clone_[a-f0-9]{16}$/D',$username)||!mb_check_encoding($name,'UTF-8')||mb_strlen($name)<1||mb_strlen($name)>120||preg_match('/[\x00-\x1f\x7f]/',$name)||strlen($email)>100||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/^clone-user-[0-9]+@example\.invalid$/iD',$email)||strlen($passwordHash)>512||!in_array(password_get_info($passwordHash)['algoName'],['bcrypt','argon2id','argon2i'],true))throw new \RuntimeException('clone_identity_invalid');
        return ['username'=>$username,'name'=>$name,'email'=>$email,'password_hash'=>$passwordHash];
    }
    private static function quote(string $name):string {return '`'.CloneDatabaseContract::identifier($name).'`';}
    /** Detect unsupported core-table customisations before an export/import approval. No writes. */
    public static function preflight(\mysqli $database,string $prefix,\Closure $checkRules):void {
        CloneDatabaseContract::prefix($prefix);self::rootGroup($database,$prefix,$checkRules);
        $provided=['users'=>['id','name','username','email','password','block','sendEmail','registerDate','lastvisitDate','activation','params','lastResetTime','resetCount','requireReset'],'user_usergroup_map'=>['user_id','group_id']];
        foreach($provided as $suffix=>$fields){
            $table=$prefix.$suffix;$q=self::quote($table);$columns=$database->query('SHOW FULL COLUMNS FROM '.$q)->fetch_all(MYSQLI_ASSOC);
            if(array_diff($fields,array_column($columns,'Field')))throw new \RuntimeException('clone_identity_unsupported');
            foreach($columns as $column)if(!in_array($column['Field'],$fields,true)&&$column['Null']!=='YES'&&$column['Default']===null&&!str_contains(strtolower($column['Extra']),'auto_increment'))throw new \RuntimeException('clone_identity_unsupported');
            $stmt=$database->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$stmt->bind_param('s',$table);$stmt->execute();$engine=$stmt->get_result()->fetch_row()[0]??'';$stmt->close();if(strcasecmp($engine,'InnoDB')!==0)throw new \RuntimeException('clone_identity_unsupported');
        }
    }
    /** The checker is installed PHP code using Joomla Access Rules, never a remote option. */
    private static function rootGroup(\mysqli $target,string $prefix,\Closure $checkRules):int {
        $rules=$target->query("SELECT rules FROM ".self::quote($prefix.'assets')." WHERE name='root.1'")->fetch_row()[0]??null;if(!is_string($rules))throw new \RuntimeException('clone_identity_unsupported');$parsed=json_decode($rules,true,32,JSON_THROW_ON_ERROR);$candidates=$parsed['core.admin']??[];if(!is_array($candidates))throw new \RuntimeException('clone_identity_unsupported');$ids=[];
        foreach($candidates as $id=>$allowed)if(ctype_digit((string)$id)&&in_array($allowed,[true,1,'1'],true))$ids[]=(int)$id;sort($ids,SORT_NUMERIC);
        foreach($ids as $id){$g=$target->query('SELECT lft,rgt FROM '.self::quote($prefix.'usergroups').' WHERE id='.$id)->fetch_assoc();if(!$g)continue;$groups=array_map('intval',array_column($target->query('SELECT id FROM '.self::quote($prefix.'usergroups').' WHERE lft<='.(int)$g['lft'].' AND rgt>='.(int)$g['rgt'])->fetch_all(MYSQLI_NUM),0));if($checkRules($rules,$groups)===true)return $id;}
        throw new \RuntimeException('clone_identity_unsupported');
    }
    public static function seed(\mysqli $target,string $prefix,string $operation,#[\SensitiveParameter] string $nonce,string $payload,#[\SensitiveParameter] array $plan,\Closure $checkRules,bool $confirmed):array {
        if(PHP_SAPI!=='cli'||!$confirmed)throw new \RuntimeException('clone_identity_not_allowed');CloneDatabaseContract::prefix($prefix);if(array_diff(array_keys($plan),['username','name','email','password_hash'])||array_diff(['username','name','email','password_hash'],array_keys($plan)))throw new \RuntimeException('clone_identity_invalid');$plan=self::plan($plan['username'],$plan['name'],$plan['email'],$plan['password_hash']);$planHash=hash('sha256',json_encode($plan,JSON_THROW_ON_ERROR));$owner=CloneDatabase::requireOwner($target,$operation,$nonce,$payload);
        return CloneDatabase::exclusive($target,function()use($target,$prefix,$operation,$nonce,$payload,$plan,$planHash,$checkRules){$owner=CloneDatabase::requireOwner($target,$operation,$nonce,$payload);
        if((int)$owner['admin_id']>0){if(!hash_equals($owner['admin_plan'],$planHash)||!hash_equals($owner['admin_fingerprint'],CloneDatabase::adminFingerprint($target,$prefix,(int)$owner['admin_id'])))throw new \RuntimeException('clone_identity_changed');return ['state'=>'ready','id'=>(int)$owner['admin_id']];}
        if($owner['state']!=='verified')throw new \RuntimeException('clone_identity_not_allowed');self::preflight($target,$prefix,$checkRules);$group=self::rootGroup($target,$prefix,$checkRules);$table=self::quote($prefix.'users');$map=self::quote($prefix.'user_usergroup_map');$date=gmdate('Y-m-d H:i:s');
        foreach(['users','user_usergroup_map'] as $name){$stmt=$target->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$full=$prefix.$name;$stmt->bind_param('s',$full);$stmt->execute();$engine=$stmt->get_result()->fetch_row()[0]??'';$stmt->close();if(strcasecmp($engine,'InnoDB')!==0)throw new \RuntimeException('clone_identity_unsupported');}
        $target->begin_transaction();try{
            // Lock the ownership row and recheck after acquiring the transaction lock.
            $target->query('SELECT operation FROM `__nwm_clone_owner` FOR UPDATE');$owner=CloneDatabase::requireOwner($target,$operation,$nonce,$payload);if((int)$owner['admin_id']>0)throw new \RuntimeException('clone_identity_changed');
            $stmt=$target->prepare('SELECT id FROM '.$table.' WHERE username=? OR email=? LIMIT 1');$stmt->bind_param('ss',$plan['username'],$plan['email']);$stmt->execute();$exists=$stmt->get_result()->num_rows;$stmt->close();if($exists)throw new \RuntimeException('clone_identity_conflict');
            $stmt=$target->prepare('INSERT INTO '.$table.' (name,username,email,password,block,sendEmail,registerDate,lastvisitDate,activation,params,lastResetTime,resetCount,requireReset) VALUES (?,?,?,?,0,0,?,?,\'\',\'{}\',?,0,1)');$stmt->bind_param('sssssss',$plan['name'],$plan['username'],$plan['email'],$plan['password_hash'],$date,$date,$date);$stmt->execute();$id=(int)$target->insert_id;$stmt->close();if($id<1)throw new \RuntimeException('clone_identity_uncertain');
            $stmt=$target->prepare('INSERT INTO '.$map.' (user_id,group_id) VALUES (?,?)');$stmt->bind_param('ii',$id,$group);$stmt->execute();$stmt->close();$fingerprint=CloneDatabase::adminFingerprint($target,$prefix,$id);$stmt=$target->prepare('UPDATE `__nwm_clone_owner` SET admin_id=?,admin_plan=?,admin_fingerprint=?');$stmt->bind_param('iss',$id,$planHash,$fingerprint);$stmt->execute();$stmt->close();$target->commit();return ['state'=>'ready','id'=>$id];
        }catch(\Throwable){$target->rollback();throw new \RuntimeException('clone_identity_uncertain');}
        });
    }
}
