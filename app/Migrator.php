<?php
declare(strict_types=1);
namespace CMUD;
use PDO;

final class Migrator
{
    public const VERSION=4;

    public static function status(PDO $db):array
    {
        $tableRows=$db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        $tables=array_fill_keys($tableRows,true);
        $versions=isset($tables['schema_migrations'])?$db->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN):[];
        $applied=array_map('intval',$versions);$current=$applied?(int)max($applied):0;$pendingVersions=array_values(array_diff(range(1,self::VERSION),$applied));
        $required=[
            'channels'=>['id','telegram_chat_id','status','config_json','created_at','updated_at','deleted_at'],
            'join_requests'=>['id','telegram_user_id','telegram_private_chat_id','channel_id','request_config_json','conversation_step','status','created_at','updated_at'],
            'processed_updates'=>['update_id','state','started_at','processed_at','lease_token','lease_until'],
            'admin_notifications'=>['id','request_id','admin_user_id','status','attempts','created_at','updated_at'],
            'schema_migrations'=>['version','applied_at'],
        ];
        $expectedTables=array_keys($required);$unexpectedTables=array_values(array_diff($tableRows,$expectedTables));
        $missingTables=[];$missingColumns=[];
        foreach($required as $table=>$columns){
            if(!isset($tables[$table])){$missingTables[]=$table;continue;}
            $actual=$db->query('PRAGMA table_info('.$table.')')->fetchAll(PDO::FETCH_COLUMN,1);
            foreach($columns as $column)if(!in_array($column,$actual,true))$missingColumns[]=$table.'.'.$column;
        }
        return [
            'current_version'=>$current,
            'expected_version'=>self::VERSION,
            'applied_versions'=>$applied,
            'pending_versions'=>$pendingVersions,
            'future_version'=>$current>self::VERSION,
            'missing_tables'=>$missingTables,
            'missing_columns'=>$missingColumns,
            'unexpected_tables'=>$unexpectedTables,
            'compatible'=>$current===self::VERSION&&!$pendingVersions&&!$missingTables&&!$missingColumns&&!$unexpectedTables,
            'application_tables'=>array_values(array_intersect($tableRows,array_keys($required))),
        ];
    }

    public static function assertCurrent(PDO $db):void
    {
        $status=self::status($db);
        if($status['compatible'])return;
        $details=[];
        if($status['pending_versions'])$details[]='pending migrations '.implode(',',$status['pending_versions']);
        if($status['future_version'])$details[]='database schema is newer than this application';
        if($status['missing_tables'])$details[]='missing tables '.implode(',',$status['missing_tables']);
        if($status['missing_columns'])$details[]='missing columns '.implode(',',$status['missing_columns']);
        if($status['unexpected_tables'])$details[]='unexpected tables '.implode(',',$status['unexpected_tables']);
        throw new DatabaseSchemaException('Database schema is incompatible: '.implode('; ',$details).'. Run php scripts/database.php init as the PHP-FPM user; this applies forward migrations and does not reset data.');
    }

    public static function migrate(PDO $db): void
    {
        $before=$db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        $hadHistory=in_array('schema_migrations',$before,true);
        $existingCore=array_values(array_intersect($before,['channels','join_requests','processed_updates','admin_notifications']));
        if($existingCore && count($existingCore)!==4){
            throw new DatabaseSchemaException('Cannot safely upgrade this partial legacy database. Existing tables: '.implode(', ',$existingCore).'; required legacy tables: channels, join_requests, processed_updates, admin_notifications. No tables or data were changed. Create a backup and inspect the database before any manual recovery.');
        }
        if($existingCore){
            $columns=[];
            foreach(['channels'=>['id','telegram_chat_id','status','config_json','created_at','updated_at'],'join_requests'=>['id','telegram_user_id','telegram_private_chat_id','channel_id','conversation_step','status','requested_at','created_at','updated_at'],'processed_updates'=>['update_id','state','started_at','processed_at'],'admin_notifications'=>['id','request_id','admin_user_id','status','attempts','created_at','updated_at']] as $table=>$required){
                $actual=$db->query('PRAGMA table_info('.$table.')')->fetchAll(PDO::FETCH_COLUMN,1);
                $missing=array_values(array_diff($required,$actual));
                if($missing)$columns[]=$table.'.'.implode(',',$missing);
            }
            if($columns)throw new DatabaseSchemaException('Cannot safely adopt existing database schema; missing required legacy columns: '.implode('; ',$columns).'. No data was changed.');
        }
        $db->exec('CREATE TABLE IF NOT EXISTS schema_migrations(version INTEGER PRIMARY KEY,applied_at TEXT NOT NULL)');
        $current=(int)$db->query('SELECT COALESCE(MAX(version),0) FROM schema_migrations')->fetchColumn();
        if($current===0 && $existingCore){
            // Adopt complete installations whose old initializer created tables but failed to record a version.
            $db->prepare('INSERT INTO schema_migrations(version,applied_at) VALUES(1,CURRENT_TIMESTAMP)')->execute();
            $current=1;
        }
        if($current<1){
            $db->beginTransaction();
            try {
                $db->exec("CREATE TABLE channels(id INTEGER PRIMARY KEY AUTOINCREMENT,telegram_chat_id TEXT NOT NULL UNIQUE,status TEXT NOT NULL DEFAULT 'inactive' CHECK(status IN ('active','inactive')),config_json TEXT NOT NULL CHECK(json_valid(config_json)),created_at TEXT NOT NULL,updated_at TEXT NOT NULL,deleted_at TEXT)");
                $db->exec("CREATE TABLE join_requests(id INTEGER PRIMARY KEY AUTOINCREMENT,telegram_user_id TEXT NOT NULL,telegram_private_chat_id TEXT,telegram_username TEXT,telegram_first_name TEXT,telegram_last_name TEXT,channel_id INTEGER NOT NULL REFERENCES channels(id),student_name TEXT,student_id TEXT,phone_number TEXT,conversation_step TEXT NOT NULL DEFAULT 'name',selected_at TEXT,status TEXT NOT NULL DEFAULT 'collecting' CHECK(status IN ('collecting','pending','processing','approved','rejected','expired')),decision_started_at TEXT,admin_message_id INTEGER,requested_at TEXT NOT NULL,submitted_at TEXT,processed_by TEXT,processed_at TEXT,created_at TEXT NOT NULL,updated_at TEXT NOT NULL)");
                $db->exec('CREATE INDEX idx_requests_status ON join_requests(status,submitted_at DESC);CREATE INDEX idx_requests_user_channel ON join_requests(telegram_user_id,channel_id,status);CREATE INDEX idx_requests_claim ON join_requests(status,decision_started_at)');
                $db->exec("CREATE TABLE processed_updates(update_id TEXT PRIMARY KEY,state TEXT NOT NULL CHECK(state IN ('processing','processed')),started_at TEXT NOT NULL,processed_at TEXT)");
                $db->exec("CREATE TABLE admin_notifications(id INTEGER PRIMARY KEY AUTOINCREMENT,request_id INTEGER NOT NULL REFERENCES join_requests(id),admin_user_id TEXT NOT NULL,status TEXT NOT NULL CHECK(status IN ('sent','failed')),telegram_message_id INTEGER,error_code TEXT,error_message TEXT,attempts INTEGER NOT NULL DEFAULT 1,created_at TEXT NOT NULL,updated_at TEXT NOT NULL,UNIQUE(request_id,admin_user_id))");
                $db->exec('CREATE INDEX idx_notifications_status ON admin_notifications(status,updated_at)');
                $db->exec("INSERT INTO schema_migrations(version,applied_at) VALUES(1,CURRENT_TIMESTAMP)");
                $db->commit();
            } catch(\Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
            $current=1;
        }
        if($current<2){
            $db->beginTransaction();
            try {
                $columns=$db->query('PRAGMA table_info(join_requests)')->fetchAll(PDO::FETCH_COLUMN,1);
                if(!in_array('request_config_json',$columns,true))$db->exec('ALTER TABLE join_requests ADD COLUMN request_config_json TEXT');
                $db->exec('UPDATE join_requests SET request_config_json=(SELECT config_json FROM channels WHERE channels.id=join_requests.channel_id) WHERE request_config_json IS NULL');
                $db->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_one_active_request_per_user_channel ON join_requests(telegram_user_id,channel_id) WHERE status IN ('collecting','pending','processing')");
                $db->exec("INSERT INTO schema_migrations(version,applied_at) VALUES(2,CURRENT_TIMESTAMP)");
                $db->commit();
            } catch(\Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
        }
        if($current<3){
            $db->beginTransaction();
            try {
                $columns=$db->query('PRAGMA table_info(processed_updates)')->fetchAll(PDO::FETCH_COLUMN,1);
                if(!in_array('lease_token',$columns,true))$db->exec('ALTER TABLE processed_updates ADD COLUMN lease_token TEXT');
                if(!in_array('lease_until',$columns,true))$db->exec('ALTER TABLE processed_updates ADD COLUMN lease_until INTEGER');
                $pending=$db->query("SELECT update_id,started_at FROM processed_updates WHERE state='processing' AND lease_until IS NULL")->fetchAll(PDO::FETCH_ASSOC);
                $backfill=$db->prepare('UPDATE processed_updates SET lease_until=? WHERE update_id=?');
                $leaseSeconds=max(30,min(3600,(int)(\envv('WEBHOOK_PROCESSING_LEASE_SECONDS','300')??300)));
                foreach($pending as $row){
                    try{$expires=(new \DateTimeImmutable((string)$row['started_at']))->getTimestamp()+$leaseSeconds;}
                    catch(\Throwable){$expires=0;}
                    $backfill->execute([$expires,(string)$row['update_id']]);
                }
                $db->exec("INSERT INTO schema_migrations(version,applied_at) VALUES(3,CURRENT_TIMESTAMP)");
                $db->commit();
            } catch(\Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
        }
        if($current<4){
            $db->beginTransaction();
            try {
                $columns=$db->query('PRAGMA table_info(channels)')->fetchAll(PDO::FETCH_COLUMN,1);
                if(!in_array('deleted_at',$columns,true))$db->exec('ALTER TABLE channels ADD COLUMN deleted_at TEXT');
                $db->exec("INSERT INTO schema_migrations(version,applied_at) VALUES(4,CURRENT_TIMESTAMP)");
                $db->commit();
            } catch(\Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
        }
    }
}
