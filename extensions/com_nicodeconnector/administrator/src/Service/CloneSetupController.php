<?php
declare(strict_types=1);
namespace Nicode\Component\NicodeConnector\Administrator\Service;

/** Local two-step profile form. Only the server session carries paths between steps. */
final class CloneSetupController
{
    public function __construct(private CloneSetup $setup,private \Joomla\CMS\User\User $user,private $app) {}
    private function context():string {return 'clone-profile-draft:'.(int)$this->user->id;}
    public function draft():?array {
        $sealed=$this->app->getSession()->get('nwm.clone.profile.draft');if(!is_string($sealed))return null;
        try{$draft=json_decode((new CredentialVault($this->app->get('secret')))->open($this->context(),$sealed),true,16,JSON_THROW_ON_ERROR);if(!is_array($draft)||($draft['actor']??0)!==(int)$this->user->id||($draft['until']??0)<time())return null;return $draft;}catch(\Throwable){return null;}
    }
    public function post(string $task,$post):string {
        $state=$this->setup->state();$confirmed=$post->getString('confirmed', '')==='1';
        if($task==='cloneStorage'){$this->setup->storage($post->getString('storage', ''),rtrim(\Joomla\CMS\Uri\Uri::root(),'/'),$confirmed);return 'overview';}
        if($task==='cloneSource'){$this->setup->source($post->getString('enabled', '')==='1',$post->getString('targets', ''),$post->getString('revision', ''),$confirmed);return 'overview';}
        if($task==='cloneProfileDraft'){
            $slot=$post->getString('slot', '');$revision=$post->getString('revision', '');$existing=null;if($slot!==''){foreach($state['profiles'] as $profile)if($profile['id']===$slot&&$profile['revision']===$revision)$existing=$profile;if(!$existing)throw new \RuntimeException('clone_plan_changed');}
            $label=$post->getString('label', '');$root=$post->getString('root', '');$email=$post->getString('email', '');$sources=$post->getString('sources', '');if(mb_strlen(trim($label))<1||mb_strlen($label)>120||strlen($root)>2048||strlen($sources)>32768||strlen($email)>100||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new \RuntimeException('clone_plan_invalid');
            $draft=['actor'=>(int)$this->user->id,'until'=>time()+600,'slot'=>$slot,'revision'=>$revision,'label'=>$label,'root'=>$root,'email'=>$email,'sources'=>$sources,'database'=>$existing['database']??['host'=>'localhost','port'=>3306,'user'=>'','database'=>'','ca'=>'']];$sealed=(new CredentialVault($this->app->get('secret')))->seal($this->context(),json_encode($draft,JSON_THROW_ON_ERROR));$this->app->getSession()->set('nwm.clone.profile.draft',$sealed);return 'database';
        }
        if($task==='cloneProfileSave'){
            $draft=$this->draft()??throw new \RuntimeException('clone_plan_expired');$database=['host'=>$post->getString('db_host', ''),'port'=>$post->getInt('db_port'),'user'=>$post->getString('db_user', ''),'password'=>$post->get('db_password','','RAW'),'database'=>$post->getString('db_name', ''),'ca'=>$post->getString('db_ca', '')];$this->setup->profile($draft['slot'],$draft['label'],$draft['root'],$database,$draft['email'],$draft['sources'],$draft['revision'],$confirmed);$this->app->getSession()->remove('nwm.clone.profile.draft');return 'profiles';
        }
        if($task==='cloneProfileDisable'){$this->setup->disable($post->getString('slot', ''),$post->getString('revision', ''),$confirmed);return 'profiles';}
        if($task==='cloneProfileRetire'){$this->setup->retireProfile($post->getString('slot', ''),$post->getString('revision', ''),$confirmed);return 'profiles';}
        if($task==='cloneRetireAccess'){$this->setup->retireAccess($post->getString('operation', ''),$confirmed);return 'history';}
        if($task==='cloneCancelLocal'){$this->setup->cancel($post->getCmd('role', ''),$post->getString('operation', ''),$confirmed);return 'history';}
        if($task==='cloneResolveLocal'){$this->setup->resolve($post->getCmd('role', ''),$post->getString('operation', ''),$post->getString('review_hash', ''),$confirmed);return 'history';}
        throw new \RuntimeException('clone_plan_invalid');
    }
}
