<?php
declare(strict_types=1);
namespace CMUD;
use PDO;
final class Database {
 public static function path():string{$path=envv('DB_PATH','storage/database.sqlite')?:'storage/database.sqlite';return str_starts_with($path,'/')||preg_match('/^[A-Za-z]:[\\\\\/]/',$path)?$path:APP_ROOT.'/'.$path;}
 public static function connect():PDO{$path=self::path();if(!is_file($path))throw new \RuntimeException('Database is not initialized. Run: php scripts/database.php init');return self::open($path);}
 public static function open(string $path):PDO{@mkdir(dirname($path),0750,true);$db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$db->exec('PRAGMA foreign_keys=ON;PRAGMA busy_timeout=10000;PRAGMA journal_mode=WAL;');return $db;}
}
