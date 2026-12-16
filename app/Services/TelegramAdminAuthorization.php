<?php
declare(strict_types=1);
namespace CMUD\Services;
use CMUD\ChannelConfig;
final class TelegramAdminAuthorization {
 public static function globalIds():array{return array_values(array_filter(array_map('trim',explode(',',envv('TELEGRAM_ADMIN_IDS','')??''))));}
 public static function idsForConfig(string $json):array{$cfg=ChannelConfig::decode($json);return array_values(array_unique(array_merge(self::globalIds(),array_map('strval',$cfg['admin_ids']??[]))));}
 public static function allowed(string $user,string $json):bool{return$user!==''&&in_array($user,self::idsForConfig($json),true);}
}
