<?php
declare(strict_types=1);
namespace CMUD\Services;
use CMUD\ChannelConfig;
final class TelegramAdminAuthorization {
 public static function globalIds():array{return array_values(array_filter(array_map('trim',explode(',',envv('TELEGRAM_ADMIN_IDS','')??''))));}
 public static function idsForConfig(string $json):array{$cfg=ChannelConfig::decode($json);$ids=$cfg['admin_ids']??[];return $ids?array_values(array_unique(array_map('strval',$ids))):self::globalIds();}
 public static function allowed(string $user,string $json):bool{return$user!==''&&in_array($user,self::idsForConfig($json),true);}
}
