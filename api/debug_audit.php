<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
$pdo = DB::getPDO();

// 检查数据
$stmt = $pdo->prepare("SELECT COUNT(*) as cnt, department FROM reports GROUP BY department");
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $r) {
    echo "department={$r['department']}, cnt={$r['cnt']}\n";
}

// 查看 TEMPLATE_NORTH 常量值
echo "TEMPLATE_NORTH=" . TEMPLATE_NORTH . "\n";
echo "TEMPLATE_SOUTH=" . TEMPLATE_SOUTH . "\n";
echo "TEMPLATE_FASTFOOD=" . TEMPLATE_FASTFOOD . "\n";
echo "HTML_AUDIT_DIR=" . HTML_AUDIT_DIR . "\n";
echo "HTML_ROOT=" . HTML_ROOT . "\n";
