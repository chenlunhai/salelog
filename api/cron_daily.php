<?php
/**
 * 每日定时任务入口：拉取昨天日报 → 更新数据库 → 重新生成 HTML
 *
 * 服务器 crontab 配置：
 *   0 9 * * * /usr/bin/php /path/to/api/cron_daily.php >> /path/to/logs/cron.log 2>&1
 *   （每天早上9点执行）
 */
define('LOG_FILE', __DIR__ . '/cron.log');

function log_msg($msg) {
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
    echo $line;
    file_put_contents(LOG_FILE, $line, FILE_APPEND);
}

log_msg('========== 日报同步任务开始 ==========');

try {
    // 1. 拉取昨天数据
    log_msg('步骤1: 拉取企业微信汇报数据...');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $fetchCmd = sprintf('php %s/fetch_reports.php --date=%s 2>&1', escapeshellarg(__DIR__), $yesterday);
    $fetchOutput = [];
    $fetchCode = 0;
    exec($fetchCmd, $fetchOutput, $fetchCode);

    foreach ($fetchOutput as $line) {
        log_msg('  [拉取] ' . $line);
    }

    if ($fetchCode !== 0) {
        log_msg("拉取失败，退出码: {$fetchCode}");
        // 即使拉取失败也继续生成HTML（数据库中可能有历史数据）
    }

    // 3. 执行分析审计 (DeepSeek)
    log_msg('步骤3: 执行分析审计(DeepSeek)...');
    $auditCmd = sprintf('php %s/generate_audit.php 2>&1', escapeshellarg(__DIR__));
    $auditOutput = [];
    $auditCode = 0;
    exec($auditCmd, $auditOutput, $auditCode);

    foreach ($auditOutput as $line) {
        log_msg('  [审计] ' . $line);
    }

    if ($auditCode !== 0) {
        log_msg("分析审计失败，退出码: {$auditCode}");
    }

    log_msg('========== 日报同步任务完成 ==========');

} catch (\Exception $e) {
    log_msg('任务异常: ' . $e->getMessage());
}

// 清理30天前的日志
if (file_exists(LOG_FILE)) {
    $lines = file(LOG_FILE);
    if (count($lines) > 5000) {
        file_put_contents(LOG_FILE, implode('', array_slice($lines, -3000)));
    }
}