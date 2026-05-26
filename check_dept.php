<?php
require_once __DIR__ . '/api/config.php';
require_once __DIR__ . '/api/db.php';
$pdo = DB::getPDO();
$s = $pdo->query("SELECT department, COUNT(*) cnt FROM reports GROUP BY department");
$rows = $s->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) echo $r['department'] . ': ' . $r['cnt'] . "\n";