<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

header('Content-Type: text/plain; charset=utf-8');

$pdo = DB::getPDO();

$pdo->exec("ALTER TABLE reports MODIFY COLUMN journal_uuid VARCHAR(128) NOT NULL");
echo "journal_uuid -> VARCHAR(128) OK\n";

$pdo->exec("ALTER TABLE reports MODIFY COLUMN template_id VARCHAR(128) NOT NULL");
echo "template_id -> VARCHAR(128) OK\n";

$pdo->exec("ALTER TABLE reports MODIFY COLUMN department VARCHAR(64) NOT NULL DEFAULT ''");
echo "department -> VARCHAR(64) OK\n";

echo "\nDone.\n";
