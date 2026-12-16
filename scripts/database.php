<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';

use CMUD\Database;
use CMUD\Migrator;

$action=$argv[1]??'help';
$path=Database::path();

try{
    if($action==='init'){
        $db=Database::open($path);
        Migrator::migrate($db);
        Migrator::assertCurrent($db);
        echo "Database initialized/upgraded at $path (schema ".Migrator::VERSION.").\n";
        exit(0);
    }

    if($action==='status'){
        if(!is_file($path)){
            fwrite(STDERR,"Database file is missing: $path\nRun php scripts/database.php init to initialize a new installation.\n");
            exit(1);
        }
        $db=Database::readOnly();
        $status=Migrator::status($db);
        echo "Database: $path\n";
        echo 'Integrity: '.(string)$db->query('PRAGMA integrity_check')->fetchColumn()."\n";
        echo 'Schema version: '.$status['current_version'].' / '.$status['expected_version']."\n";
        echo 'Applied migrations: '.($status['applied_versions']?implode(',',$status['applied_versions']):'none')."\n";
        echo 'Pending migrations: '.($status['pending_versions']?implode(',',$status['pending_versions']):'none')."\n";
        echo 'Application tables: '.($status['application_tables']?implode(', ',$status['application_tables']):'none')."\n";
        if($status['missing_tables'])echo 'Missing tables: '.implode(', ',$status['missing_tables'])."\n";
        if($status['missing_columns'])echo 'Missing columns: '.implode(', ',$status['missing_columns'])."\n";
        if($status['unexpected_tables'])echo 'Unexpected application tables: '.implode(', ',$status['unexpected_tables'])."\n";
        if($status['compatible']&&in_array('lease_token',$db->query('PRAGMA table_info(processed_updates)')->fetchAll(PDO::FETCH_COLUMN,1),true)){
            $now=time();
            $counts=$db->query("SELECT SUM(CASE WHEN state='processing' AND lease_until>$now THEN 1 ELSE 0 END) active,SUM(CASE WHEN state='processing' AND (lease_until IS NULL OR lease_until<=$now) THEN 1 ELSE 0 END) expired,SUM(CASE WHEN state='processed' THEN 1 ELSE 0 END) completed FROM processed_updates")->fetch(PDO::FETCH_ASSOC);
            echo 'Webhook updates: active leases '.(int)($counts['active']??0).', expired leases '.(int)($counts['expired']??0).', completed '.(int)($counts['completed']??0)."\n";
        }
        exit($status['compatible']?0:1);
    }

    if($action==='backup'){
        $destination=isset($argv[2])?(string)$argv[2]:null;
        $backup=Database::backup($destination);
        echo "Consistent SQLite backup created: $backup\n";
        exit(0);
    }

    if($action==='reset'){
        $confirm=$argv[2]??'';$expected='RESET:'.$path;
        if($confirm!==$expected){fwrite(STDERR,"Refusing reset. Confirm the full database path exactly: php scripts/database.php reset \"$expected\"\n");exit(2);}
        foreach([$path,$path.'-wal',$path.'-shm'] as $file)if(is_file($file))unlink($file);
        $db=Database::open($path);Migrator::migrate($db);Migrator::assertCurrent($db);
        echo "Reset and initialized database at $path\n";
        exit(0);
    }
}catch(Throwable $e){
    fwrite(STDERR,'Database command failed: '.$e->getMessage().PHP_EOL);
    exit(1);
}

fwrite(STDERR,"Usage: php scripts/database.php status | backup [PATH] | init | reset RESET:<database path>\n");
exit(2);
