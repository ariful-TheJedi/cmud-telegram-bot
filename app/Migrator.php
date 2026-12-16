<?php
declare(strict_types=1);
namespace CMUD;
use PDO;

final class Migrator
{
    public const VERSION=3;

    public static function migrate(PDO $db): void
    {
        $db->exec('CREATE TABLE IF NOT EXISTS schema_migrations(version INTEGER PRIMARY KEY,applied_at TEXT NOT NULL)');
        $current=(int)$db->query('SELECT COALESCE(MAX(version),0) FROM schema_migrations')->fetchColumn();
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
                $db->exec('ALTER TABLE join_requests ADD COLUMN request_config_json TEXT');
                $db->exec('UPDATE join_requests SET request_config_json=(SELECT config_json FROM channels WHERE channels.id=join_requests.channel_id)');
                $db->exec("CREATE UNIQUE INDEX idx_one_active_request_per_user_channel ON join_requests(telegram_user_id,channel_id) WHERE status IN ('collecting','pending','processing')");
                $db->exec("INSERT INTO schema_migrations(version,applied_at) VALUES(2,CURRENT_TIMESTAMP)");
                $db->commit();
            } catch(\Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
        }
        if($current<3){
            $db->beginTransaction();
            try {
                $db->exec('ALTER TABLE processed_updates ADD COLUMN lease_token TEXT');
                $db->exec('ALTER TABLE processed_updates ADD COLUMN lease_until INTEGER');
                $pending=$db->query("SELECT update_id,started_at FROM processed_updates WHERE state='processing'")->fetchAll(PDO::FETCH_ASSOC);
                $backfill=$db->prepare('UPDATE processed_updates SET lease_until=? WHERE update_id=?');
                foreach($pending as $row){
                    try{$expires=(new \DateTimeImmutable((string)$row['started_at']))->getTimestamp()+300;}
                    catch(\Throwable){$expires=0;}
                    $backfill->execute([$expires,(string)$row['update_id']]);
                }
                $db->exec("INSERT INTO schema_migrations(version,applied_at) VALUES(3,CURRENT_TIMESTAMP)");
                $db->commit();
            } catch(\Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
        }
    }
}
