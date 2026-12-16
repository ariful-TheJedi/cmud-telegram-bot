<?php
declare(strict_types=1);
namespace CMUD;
use CMUD\Handlers\{CallbackHandler,JoinRequestHandler,MessageHandler};
use CMUD\Repositories\JoinRequestRepository;
use CMUD\Services\TelegramService;
final class Bot {
 private JoinRequestRepository $repo; private TelegramService $tg;
 public function __construct(?TelegramService $tg=null,?\PDO $db=null){$this->tg=$tg??new TelegramService();$this->repo=new JoinRequestRepository($db??Database::connect());}
 public function handle(array $update):void{
  if(isset($update['chat_join_request'])){(new JoinRequestHandler($this->repo,$this->tg))->handle($update['chat_join_request']);return;}
  if(isset($update['callback_query'])){(new CallbackHandler($this->repo,$this->tg))->handle($update['callback_query']);return;}
  if(isset($update['message']))(new MessageHandler($this->repo,$this->tg))->handle($update['message']);
 }
 public function repository():JoinRequestRepository{return $this->repo;}
}
