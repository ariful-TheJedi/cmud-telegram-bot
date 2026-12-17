<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

use CMUD\ChannelConfig;
use CMUD\Database;
use CMUD\Migrator;
use CMUD\Repositories\ChannelRepository;

$channels = [
    ['DMU_AMDU 70th batch 2nd semister', '-1005926716580'],
    ['DMU & AMDU 70th batch 3rd semister', '-1005763452644'],
    ['DMU & AMDU 70th batch 1st semister', '-1005929974975'],
    ['DMU & AMDU 71th batch 1st semister', '-1005804435915'],
    ['DMU & AMDU 71th batch 2nd semister', '-1005605832170'],
    ['DMU & AMDU 72th batch 1st semister', '-1005737150616'],
    ['DMU & AMDU 72th batch 2nd semister', '-1005917227974'],
    ['DMU & ADMU 74th Batch 1st Semester', '-1005988901592'],
    ['CMU October 2026 online', '-1005638153407'],
    ['CMU November 2026 online', '-1005673418575'],
    ['CMU December 2026 Online', '-1005983758299'],
    ['CMU January 2027 Online', '-1005813696914'],
];

try {
    $db = Database::open(Database::path());
    Migrator::assertCurrent($db);
    $repo = new ChannelRepository($db);

    $db->beginTransaction();
    $inserted = 0;
    $skipped = 0;
    foreach ($channels as [$name, $chatId]) {
        $stmt = $db->prepare('SELECT id FROM channels WHERE telegram_chat_id = ?');
        $stmt->execute([$chatId]);
        if ($stmt->fetchColumn() !== false) {
            echo "SKIP already exists: {$name} ({$chatId})\n";
            $skipped++;
            continue;
        }

        $id = $repo->save(null, $chatId, 'inactive', ChannelConfig::defaults($name));
        echo "ADDED inactive: {$name} ({$chatId}), local record #{$id}\n";
        $inserted++;
    }
    $db->commit();
    echo "Done. Added {$inserted}; skipped existing {$skipped}. All entries use default messages and required phone collection.\n";
} catch (Throwable $e) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Channel import failed; no partial changes were kept: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
