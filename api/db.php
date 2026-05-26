<?php
/**
 * 数据库操作类
 */
class DB {
    private static $pdo = null;

    public static function getPDO() {
        if (self::$pdo === null) {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                DB_HOST, DB_PORT, DB_NAME);
            self::$pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        }
        return self::$pdo;
    }

    public static function initTables() {
        $pdo = self::getPDO();
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS reports (
                id            INT AUTO_INCREMENT PRIMARY KEY,
                journal_uuid  VARCHAR(64)  NOT NULL UNIQUE,
                template_id   VARCHAR(64)  NOT NULL,
                department    VARCHAR(32)  NOT NULL DEFAULT '',
                creator_name  VARCHAR(64)  NOT NULL DEFAULT '',
                creator_uid   VARCHAR(64)  NOT NULL DEFAULT '',
                dept_name     VARCHAR(128) NOT NULL DEFAULT '',
                create_time   DATETIME     NULL,
                report_date   DATE         NULL,
                content_text  TEXT,
                content_json  JSON,
                raw_json      JSON,
                is_new        TINYINT(1)   NOT NULL DEFAULT 1,
                created_at    TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_template  (template_id),
                INDEX idx_creator   (creator_uid),
                INDEX idx_date      (report_date),
                INDEX idx_department (department),
                INDEX idx_is_new    (is_new)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS fetch_log (
                id          INT AUTO_INCREMENT PRIMARY KEY,
                template_id VARCHAR(64)  NOT NULL,
                fetch_date  DATE         NOT NULL,
                records_new INT          DEFAULT 0,
                records_total INT        DEFAULT 0,
                status      VARCHAR(16)  DEFAULT 'ok',
                message     TEXT,
                fetched_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_fetch_date (fetch_date),
                INDEX idx_template (template_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS daily_audits (
                id INT AUTO_INCREMENT PRIMARY KEY,
                department VARCHAR(64) NOT NULL,
                report_date DATE NOT NULL,
                deepseek_summary TEXT,
                alerts_html TEXT,
                stats_json JSON,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_dept_date (department, report_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}