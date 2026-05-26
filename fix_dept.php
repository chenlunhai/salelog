<?php
require_once __DIR__ . '/api/config.php';
require_once __DIR__ . '/api/db.php';
$pdo = DB::getPDO();

$pdo->exec("UPDATE reports SET department = '_TEMP_' WHERE department = '北方事业部'");
echo "北方 → _TEMP_: " . $pdo->query("SELECT COUNT(*) FROM reports WHERE department='_TEMP_'")->fetchColumn() . "\n";

$pdo->exec("UPDATE reports SET department = '北方事业部' WHERE department = '南方事业部'");
echo "南方 → 北方: " . $pdo->query("SELECT COUNT(*) FROM reports WHERE department='北方事业部'")->fetchColumn() . "\n";

$pdo->exec("UPDATE reports SET department = '南方事业部' WHERE department = '_TEMP_'");
echo "_TEMP_ → 南方: " . $pdo->query("SELECT COUNT(*) FROM reports WHERE department='南方事业部'")->fetchColumn() . "\n";

echo "Done\n";