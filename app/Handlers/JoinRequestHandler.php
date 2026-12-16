<?php
declare(strict_types=1);
namespace CMUD\Handlers;
use CMUD\Repositories\JoinRequestRepository as Repo;
use CMUD\Services\TelegramService as Telegram;
use CMUD\Services\TelegramApiException;
use CMUD\StudentKeyboard;
use CMUD\Repositories\ChannelRepository;
final class JoinRequestHandler {
 public function __construct(private Repo $repo, private Telegram $tg){}
 public function handle(array $u):void{
  $channel=(string)($u['chat']['id']??'');$channelRow=(new ChannelRepository($this->repo->database()))->configByTelegramId($channel);if(!$channelRow){\app_log('component=join_request ignored=channel_not_active channel_id=' . ($channel!==''?$channel:'unknown'));return;}$config=$channelRow['config'];
  $from=$u['from']??[];$uid=(string)($from['id']??'');$priv=(string)($u['user_chat_id']??'');if($uid===''){\app_log('component=join_request ignored=missing_user_id channel_id=' . $channel);return;}
  [$r,$created]=$this->repo->createActiveIfMissing(['user'=>$uid,'private'=>$priv!==''?$priv:null,'username'=>$from['username']??null,'first'=>$from['first_name']??null,'last'=>$from['last_name']??null,'channel'=>(int)$channelRow['id']]);
  if(!$created)$this->repo->update((int)$r['id'],['telegram_private_chat_id'=>$priv!==''?$priv:null,'telegram_username'=>$from['username']??null,'telegram_first_name'=>$from['first_name']??null,'telegram_last_name'=>$from['last_name']??null]);
  if($r['status']==='collecting'&&$priv!==''){
   try{$welcome=str_replace('{channel_name}',\CMUD\Validator::e((string)$config['name']),(string)$config['messages']['welcome']);$this->tg->sendMessage($priv,$welcome,StudentKeyboard::afterJoin((string)$config['invitation_link']));}
   catch(TelegramApiException $e){if(!$e->isPermanentMessageDeliveryFailure())throw $e;\app_log('component=join_request notification=permanent_failure channel_id=' . $channel . ' http_status=' . $e->httpStatus . ' reason=' . $e->description);}
  }
  elseif($r['status']==='collecting'){\app_log('component=join_request saved_without_private_chat channel_id=' . $channel);}
 }
}
