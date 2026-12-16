<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
$db=CMUD\Database::connect();$days=max(1,(int)(envv('REQUEST_EXPIRATION_DAYS','30')?:30));$cutoff=(new DateTimeImmutable("-$days days"))->format(DATE_ATOM);
$db->beginTransaction();try{$s=$db->prepare("UPDATE join_requests SET status='expired',updated_at=? WHERE status='collecting' AND updated_at<?");$s->execute([date(DATE_ATOM),$cutoff]);$expired=$s->rowCount();$s=$db->prepare('DELETE FROM processed_updates WHERE processed_at<?');$s->execute([(new DateTimeImmutable('-14 days'))->format(DATE_ATOM)]);$db->commit();echo "Expired $expired incomplete applications.\n";}catch(Throwable $e){$db->rollBack();throw $e;}
