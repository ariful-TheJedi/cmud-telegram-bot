<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
use CMUD\Database;use CMUD\Migrator;
$action=$argv[1]??'help';$path=Database::path();
if($action==='init'){$db=Database::open($path);Migrator::migrate($db);echo "Initialized database at $path\n";exit;}
if($action==='reset'){$expected=basename($path);$confirm=$argv[2]??'';if($confirm!=="RESET:$expected"){fwrite(STDERR,"Refusing reset. Run: php scripts/database.php reset RESET:$expected\n");exit(2);}foreach([$path,$path.'-wal',$path.'-shm'] as $f)if(is_file($f))unlink($f);$db=Database::open($path);Migrator::migrate($db);echo "Reset and initialized database at $path\n";exit;}
fwrite(STDERR,"Usage: php scripts/database.php init | reset RESET:<database filename>\n");exit(2);
