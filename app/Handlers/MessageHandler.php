<?php
declare(strict_types=1);
namespace CMUD\Handlers;

use CMUD\ChannelConfig;
use CMUD\Repositories\JoinRequestRepository as Repo;
use CMUD\Services\TelegramService as Telegram;
use CMUD\StudentKeyboard;
use CMUD\Validator;

final class MessageHandler
{
    public function __construct(private Repo $repo,private Telegram $tg){}

    private function cfg(array $request):array{return ChannelConfig::decode((string)$request['config_json']);}
    private function msg(array $request,string $key,array $values=[]):string{$text=(string)$this->cfg($request)['messages'][$key];foreach($values as $name=>$value)$text=str_replace('{'.$name.'}',Validator::e((string)$value),$text);return$text;}

    public function handle(array $message):void
    {
        $user=(string)($message['from']['id']??'');$chat=(string)($message['chat']['id']??'');$text=trim((string)($message['text']??''));
        if($user===''||$text===''||($message['chat']['type']??'')!=='private')return;
        if(preg_match('/^\/(start|pending|approved|rejected|stats|help)(?:@\w+)?(?:\s|$)/i',$text)&&AdminCommandHandler::isAdmin($user,$this->repo)){
            (new AdminCommandHandler($this->repo,$this->tg))->handle($message,$text);return;
        }
        $applications=$this->repo->activeForUser($user);
        $selected=$this->repo->selectedForUser($user)??(count($applications)===1?$applications[0]:null);
        if(str_starts_with($text,'/')){
            $command=strtolower(strtok(substr($text,1),' @')?:'');
            if($command==='start'||$command==='status'){
                if(count($applications)>1){$this->tg->sendMessage($chat,'Select an application to continue:',StudentKeyboard::selectApplications($applications));return;}
                if($selected){$this->prompt($chat,$selected);return;}
                $history=$this->repo->latestForUserAll($user);
                if(count($history)>1){$this->tg->sendMessage($chat,'Select an application:',StudentKeyboard::selectApplications($history));return;}
                if($history){$this->tg->sendMessage($chat,'Application status: '.Validator::e((string)$history[0]['status']));return;}
                $this->tg->sendMessage($chat,'Request to join a configured channel first.');return;
            }
            if($command==='edit'&&$selected){$this->repo->update((int)$selected['id'],['conversation_step'=>'name']);$this->tg->sendMessage($chat,$this->msg($selected,'ask_name'));return;}
            if($command==='help'){$this->tg->sendMessage($chat,'Request to join a channel, then complete the application. Use /start to resume.');return;}
        }
        if(!$selected){if(count($applications)>1)$this->tg->sendMessage($chat,'Select an application first:',StudentKeyboard::selectApplications($applications));return;}
        $step=$selected['conversation_step'];$id=(int)$selected['id'];$config=$this->cfg($selected);
        if($step==='name'){
            if(!Validator::name($text)){$this->tg->sendMessage($chat,$this->msg($selected,'invalid_name'));return;}
            $this->repo->update($id,['student_name'=>$text,'conversation_step'=>'student_id']);$this->tg->sendMessage($chat,$this->msg($selected,'ask_student_id'));return;
        }
        if($step==='student_id'){
            if(!Validator::studentId($text)){$this->tg->sendMessage($chat,$this->msg($selected,'invalid_student_id'));return;}
            $next=$config['phone_mode']==='disabled'?'confirm':'phone';$this->repo->update($id,['student_id'=>$text,'conversation_step'=>$next]);$fresh=$this->repo->byId($id);
            if($next==='phone')$this->tg->sendMessage($chat,$this->msg($selected,'ask_phone'),$config['phone_mode']==='optional'?StudentKeyboard::skipPhone():null);else$this->confirm($chat,$fresh);return;
        }
        if($step==='phone'){
            if($text==='/skip'&&$config['phone_mode']==='optional'){$this->repo->update($id,['phone_number'=>null,'conversation_step'=>'confirm']);$this->confirm($chat,$this->repo->byId($id));return;}
            $phone=Validator::phone($text);if($phone===null){$this->tg->sendMessage($chat,$this->msg($selected,'invalid_phone'));return;}
            $this->repo->update($id,['phone_number'=>$phone,'conversation_step'=>'confirm']);$this->confirm($chat,$this->repo->byId($id));
        }
    }

    public function studentAction(string $chat,string $user,string $action):void
    {
        if(preg_match('/^select:(\d+)$/',$action,$match)){
            $request=$this->repo->byId((int)$match[1]);
            if(!$request||(string)$request['telegram_user_id']!==$user){$this->tg->sendMessage($chat,'Application unavailable.');return;}
            if($request['status']!=='collecting'){$this->tg->sendMessage($chat,'Application status: '.Validator::e((string)$request['status']));return;}
            if(!$this->repo->selectForUser((int)$match[1],$user)){$this->tg->sendMessage($chat,'Application unavailable.');return;}
            $this->repo->update((int)$request['id'],['telegram_private_chat_id'=>$chat]);$this->prompt($chat,$this->repo->byId((int)$request['id']));return;
        }
        if($action==='skip_phone'){
            $request=$this->repo->selectedForUser($user)??$this->selected($user);
            if($request&&$request['conversation_step']==='phone'&&$this->cfg($request)['phone_mode']==='optional'){$this->repo->update((int)$request['id'],['phone_number'=>null,'conversation_step'=>'confirm']);$this->confirm($chat,$this->repo->byId((int)$request['id']));}return;
        }
        if($action==='status'){
            $history=$this->repo->latestForUserAll($user);
            if(count($history)>1){$this->tg->sendMessage($chat,'Select an application:',StudentKeyboard::selectApplications($history));return;}
            if(!$history){$this->tg->sendMessage($chat,'No application was found.');return;}
            if($history[0]['status']==='collecting'){$this->prompt($chat,$history[0]);return;}
            $this->tg->sendMessage($chat,'Application status: '.Validator::e((string)$history[0]['status']));return;
        }
        if($action==='start_application'){$applications=$this->repo->activeForUser($user);if(count($applications)>1)$this->tg->sendMessage($chat,'Select an application:',StudentKeyboard::selectApplications($applications));elseif($applications)$this->prompt($chat,$applications[0]);else$this->tg->sendMessage($chat,'No active application was found.');return;}
        if($action==='help')$this->tg->sendMessage($chat,'Complete your channel application and wait for administrator review.');
    }

    private function selected(string $user):?array{$apps=$this->repo->activeForUser($user);return count($apps)===1?$apps[0]:null;}
    private function prompt(string $chat,array $request):void{$step=$request['conversation_step'];$keys=['name'=>'ask_name','student_id'=>'ask_student_id','phone'=>'ask_phone'];if($step==='confirm'){$this->confirm($chat,$request);return;}$config=$this->cfg($request);$this->tg->sendMessage($chat,$this->msg($request,$keys[$step]??'resume'),$step==='phone'&&$config['phone_mode']==='optional'?StudentKeyboard::skipPhone():null);}
    private function confirm(string $chat,array $request):void{$values=['channel_name'=>(string)$request['channel_name'],'student_name'=>(string)$request['student_name'],'student_id'=>(string)$request['student_id'],'phone_number'=>(string)($request['phone_number']??'Not provided')];$this->tg->sendMessage($chat,$this->msg($request,'confirmation',$values)."\n\n".Validator::e($values['student_name'])."\n".Validator::e($values['student_id'])."\n".Validator::e($values['phone_number']),StudentKeyboard::confirm((int)$request['id']));}
}
