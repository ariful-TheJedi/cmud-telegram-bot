<?php
declare(strict_types=1);
namespace CMUD;
use PDO;
final class Database {
 public static function path():string{$path=envv('DB_PATH','storage/database.sqlite')?:'storage/database.sqlite';return str_starts_with($path,'/')||preg_match('/^[A-Za-z]:[\\\\\/]/',$path)?$path:APP_ROOT.'/'.$path;}
 public static function connect():PDO{$path=self::path();if(!is_file($path))throw new DatabaseUnavailableException('Database is not initialized. Run: php scripts/database.php init');return self::open($path);}
 public static function readOnly():PDO{$path=self::path();if(!is_file($path))throw new DatabaseUnavailableException('Database is not initialized. Run: php scripts/database.php init');$db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$db->exec('PRAGMA busy_timeout=10000;PRAGMA query_only=ON;');return$db;}
 public static function open(string $path):PDO{@mkdir(dirname($path),0750,true);$db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$db->exec('PRAGMA foreign_keys=ON;PRAGMA busy_timeout=10000;PRAGMA journal_mode=WAL;');return $db;}
 public static function backup(?string $destination=null):string{
  $source=self::path();if(!is_file($source))throw new \RuntimeException('Database file does not exist; nothing to back up.');
  $destination??=APP_ROOT.'/storage/backups/admissions-'.date('Ymd-His').'.sqlite';
  if(!str_starts_with($destination,'/')&&!preg_match('/^[A-Za-z]:[\\\\\/]/',$destination))$destination=APP_ROOT.'/'.$destination;
  if(str_contains($destination,"\0"))throw new \InvalidArgumentException('Invalid backup path.');
  $parent=dirname($destination);if(!is_dir($parent)&&!@mkdir($parent,0750,true)&&!is_dir($parent))throw new \RuntimeException('Unable to create backup directory.');
  $parentReal=realpath($parent);if($parentReal===false)throw new \RuntimeException('Unable to resolve backup directory.');
  $target=rtrim($parentReal,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.basename($destination);
  $sourceReal=realpath($source)?:$source;if($target===$sourceReal)throw new \InvalidArgumentException('Backup destination cannot be the live database file.');
  if(file_exists($target))throw new \RuntimeException('Backup destination already exists; choose a different filename.');
  $db=new PDO('sqlite:'.$source,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$db->exec('PRAGMA busy_timeout=10000');
  try{$db->exec('VACUUM INTO '.$db->quote($target));}catch(\Throwable $e){throw new \RuntimeException('SQLite backup failed: '.$e->getMessage(),0,$e);}
  @chmod($target,0640);return$target;
 }
}
