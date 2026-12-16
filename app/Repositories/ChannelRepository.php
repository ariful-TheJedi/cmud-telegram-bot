<?php
declare(strict_types=1);
namespace CMUD\Repositories;
use PDO;use CMUD\ChannelConfig;
final class ChannelRepository {
 public function __construct(private PDO $db){}
 public function all(bool $includeDeleted=false):array{return $this->db->query('SELECT * FROM channels'.($includeDeleted?'':' WHERE deleted_at IS NULL').' ORDER BY id DESC')->fetchAll();}
 public function get(int $id):?array{$s=$this->db->prepare('SELECT * FROM channels WHERE id=? AND deleted_at IS NULL');$s->execute([$id]);$r=$s->fetch();if(!$r)return null;$r['config']=ChannelConfig::decode($r['config_json']);return $r;}
 public function save(?int $id,string $chatId,string $status,array $config):int{if(!preg_match('/^-?\d{5,20}$/',$chatId))throw new \InvalidArgumentException('Telegram channel ID must be numeric.');if(!in_array($status,['active','inactive'],true))throw new \InvalidArgumentException('Invalid channel status.');$config=ChannelConfig::decode(json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));$json=json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if($status==='active'&&!\CMUD\Services\TelegramAdminAuthorization::idsForConfig($json))throw new \InvalidArgumentException('Configure at least one global or channel Telegram administrator before activation.');$now=date(DATE_ATOM);if($id){$s=$this->db->prepare('UPDATE channels SET telegram_chat_id=?,status=?,config_json=?,updated_at=? WHERE id=? AND deleted_at IS NULL');$s->execute([$chatId,$status,$json,$now,$id]);if($s->rowCount()!==1)throw new \RuntimeException('Channel not found or unchanged.');return $id;}$s=$this->db->prepare('INSERT INTO channels(telegram_chat_id,status,config_json,created_at,updated_at) VALUES(?,?,?,?,?)');$s->execute([$chatId,$status,$json,$now,$now]);return (int)$this->db->lastInsertId();}
 public function delete(int $id):void{$s=$this->db->prepare("UPDATE channels SET status='inactive',deleted_at=?,updated_at=? WHERE id=?");$now=date(DATE_ATOM);$s->execute([$now,$now,$id]);}
 public function byTelegramId(string $id):?array{$s=$this->db->prepare('SELECT * FROM channels WHERE telegram_chat_id=? AND status=\'active\' AND deleted_at IS NULL');$s->execute([$id]);return $s->fetch()?:null;}
 public function configByTelegramId(string $id):?array{$r=$this->byTelegramId($id);if(!$r)return null;$r['config']=ChannelConfig::decode($r['config_json']);return$r;}
}
