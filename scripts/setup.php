<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use CMUD\Database;use CMUD\Services\TelegramService;
$action=$argv[1]??'help';
if($action==='secret'){echo rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=').PHP_EOL;exit;}
if($action==='check'){
 $errors=[];if(PHP_VERSION_ID<80100)$errors[]='PHP 8.1+ required';foreach(['curl','pdo_sqlite','mbstring'] as $ext)if(!extension_loaded($ext))$errors[]="Missing extension: $ext";
 foreach(['TELEGRAM_BOT_TOKEN','TELEGRAM_WEBHOOK_URL','TELEGRAM_WEBHOOK_SECRET'] as $key)if(!(envv($key,'')??''))$errors[]="Missing $key";
 try{
  $db=Database::connect();
  if((string)$db->query('PRAGMA integrity_check')->fetchColumn()!=='ok')$errors[]='SQLite integrity check failed';
  $tables=$db->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
  foreach(['channels','join_requests','processed_updates','admin_notifications','schema_migrations'] as $table)if(!in_array($table,$tables,true))$errors[]="Database table is missing: $table";
  $logDir=dirname(app_log_path());if(!is_dir($logDir)||!is_writable($logDir))$errors[]='Application log directory is not writable by this PHP user: '.$logDir;
  if(!$errors){
   $tg=new TelegramService();$me=$tg->getMe();
   $channels=$db->query("SELECT telegram_chat_id FROM channels WHERE status='active' AND deleted_at IS NULL")->fetchAll(PDO::FETCH_COLUMN);
   if(!$channels)$errors[]='No active channels configured';
   foreach($channels as $channel){try{$chat=$tg->getChat((string)$channel);$member=$tg->getChatMember((string)$channel,(string)$me['id']);if(($chat['type']??'')!=='channel')$errors[]="Configured chat $channel is not a channel";if(!in_array($member['status']??'', ['administrator','creator'],true)||(($member['can_invite_users']??false)!==true))$errors[]="Bot lacks administrator/invite permission for channel $channel";}catch(Throwable $e){$errors[]="Channel $channel check failed: ".$e->getMessage();}}
   $webhook=$tg->getWebhookInfo();$expected=envv('TELEGRAM_WEBHOOK_URL','')??'';$actual=(string)($webhook['url']??'');
   if($actual!==$expected)$errors[]='Telegram webhook URL does not match TELEGRAM_WEBHOOK_URL in .env. Run php scripts/setup.php install after correcting it.';
   foreach(['message','callback_query','chat_join_request'] as $requiredUpdate)if(!in_array($requiredUpdate,$webhook['allowed_updates']??[],true))$errors[]='Webhook is missing allowed update type: '.$requiredUpdate;
   echo 'Bot: @'.($me['username']??'unknown').'; active channels verified: '.count($channels).PHP_EOL;
   echo 'Webhook URL matches configuration; pending updates: '.(int)($webhook['pending_update_count']??0).PHP_EOL;
   if(!empty($webhook['last_error_message']))echo 'Telegram reports a last webhook error (may be historical): '.(string)$webhook['last_error_message'].PHP_EOL;
  }
 }catch(Throwable $e){$errors[]='Configuration/database/Telegram check failed: '.$e->getMessage();}
 if($errors){foreach($errors as $e)fwrite(STDERR,"ERROR: $e\n");exit(1);}echo "Configuration checks passed.\n";exit;
}
if($action==='install'){if(!(envv('TELEGRAM_WEBHOOK_URL','')??'')||!(envv('TELEGRAM_WEBHOOK_SECRET','')??'')){fwrite(STDERR,"Set webhook URL and secret in .env first.\n");exit(1);}$tg=new TelegramService();$tg->setWebhook(envv('TELEGRAM_WEBHOOK_URL','')??'',envv('TELEGRAM_WEBHOOK_SECRET','')??'');$tg->setMyCommands([['command'=>'start','description'=>'Start or resume application'],['command'=>'status','description'=>'Check application status'],['command'=>'edit','description'=>'Edit before submission'],['command'=>'help','description'=>'Get help']]);echo "Webhook installed.\n";exit;}
if($action==='status'){print_r((new TelegramService())->getWebhookInfo());exit;}
if($action==='remove'){(new TelegramService())->deleteWebhook();echo "Webhook removed; pending updates retained.\n";exit;}
fwrite(STDERR,"Usage: php scripts/setup.php secret|check|install|status|remove\n");exit(2);
