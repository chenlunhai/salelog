<?php
/**
 * 企业微信日报数据拉取与动态页面系统
 * 每周审计汇总定时任务 - 用于宝塔计划任务
 * 
 * 功能：
 * 1. 汇总三个事业部本周所有日报数据
 * 2. 跨部门对比分析（人员/关键词/趋势）
 * 3. 生成每周综合审计报告（静态HTML）
 * 4. 更新 audit_weekly 缓存表供首页读取
 * 
 * 宝塔计划任务配置：
 * 任务类型：Shell脚本
 * 执行周期：每周一 凌晨2:30
 * 脚本内容：/usr/bin/php /www/wwwroot/salelog.congchu.com/cron_weekly.php
 */

date_default_timezone_set('Asia/Shanghai');
error_reporting(E_ALL);
ini_set('display_errors', 1);

$start_time = microtime(true);
$log_dir = __DIR__ . '/logs';
if (!is_dir($log_dir)) {
    mkdir($log_dir, 0755, true);
}
$log_file = $log_dir . '/cron_weekly_' . date('Ymd') . '.log';

function log_message($message, $level = 'INFO') {
    global $log_file;
    $timestamp = date('Y-m-d H:i:s');
    $entry = "[$timestamp] [$level] $message\n";
    file_put_contents($log_file, $entry, FILE_APPEND);
    echo $entry;
}

// ============ 主函数 ============
function main() {
    log_message("=== 每周审计汇总任务开始 ===");
    
    // 1. 初始化表结构
    $step1 = init_tables();
    if (!$step1) {
        log_message("表初始化失败", "ERROR");
        return false;
    }
    
    // 2. 拉取本周数据并汇总
    $weekly_data = collect_weekly_data();
    if (!$weekly_data) {
        log_message("本周数据汇总失败", "ERROR");
        return false;
    }
    
    // 3. 生成每周综合审计报告
    $step3 = generate_weekly_audit($weekly_data);
    if (!$step3) {
        log_message("每周审计报告生成失败", "ERROR");
        return false;
    }
    
    // 4. 更新缓存表
    $step4 = update_weekly_cache($weekly_data);
    if (!$step4) {
        log_message("缓存表更新失败", "ERROR");
        return false;
    }
    
    log_message("=== 每周审计汇总任务完成 ===");
    return true;
}

// ============ 1. 初始化 audit_weekly 表 ============
function init_tables() {
    require_once __DIR__ . '/api/config.php';
    require_once __DIR__ . '/api/db.php';
    
    try {
        $pdo = DB::getPDO();
        
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS audit_weekly (
                id INT AUTO_INCREMENT PRIMARY KEY,
                week_start DATE NOT NULL COMMENT '周起始日(周一)',
                week_end DATE NOT NULL COMMENT '周结束日(周日)',
                dept_key VARCHAR(20) NOT NULL COMMENT '事业部key: north/fastfood/south/combined',
                report_count INT DEFAULT 0 COMMENT '日报数',
                person_count INT DEFAULT 0 COMMENT '人数',
                keywords_json TEXT COMMENT '关键词JSON',
                stats_json TEXT COMMENT '统计JSON',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uk_week_dept (week_start, dept_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='每周审计汇总表'
        ");
        
        log_message("audit_weekly 表就绪");
        return true;
    } catch (Exception $e) {
        log_message("初始化表失败: " . $e->getMessage(), "ERROR");
        return false;
    }
}

// ============ 2. 汇总本周数据 ============
function collect_weekly_data() {
    require_once __DIR__ . '/api/config.php';
    require_once __DIR__ . '/api/db.php';
    
    $pdo = DB::getPDO();
    
    // 本周一 ~ 本周日
    $week_start = date('Y-m-d', strtotime('monday this week'));
    $week_end   = date('Y-m-d', strtotime('sunday this week'));
    log_message("数据范围: {$week_start} ~ {$week_end}");
    
    $depts = [
        'north'    => '北方事业部',
        'fastfood' => '快餐事业部',
        'south'    => '南方事业部'
    ];
    
    $result = [
        'week_start' => $week_start,
        'week_end'   => $week_end,
        'depts'      => []
    ];
    
    foreach ($depts as $key => $name) {
        // 人员统计
        $stmt = $pdo->prepare("
            SELECT 
                creator_name,
                COUNT(*) as report_count,
                MIN(report_date) as first_date,
                MAX(report_date) as last_date
            FROM reports 
            WHERE department = :dept
              AND report_date BETWEEN :start AND :end
            GROUP BY creator_name
            ORDER BY report_count DESC
        ");
        $stmt->execute([':dept' => $name, ':start' => $week_start, ':end' => $week_end]);
        $people = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // 日报内容（用于关键词分析）
        $stmt = $pdo->prepare("
            SELECT content_text, report_date, creator_name
            FROM reports 
            WHERE department = :dept
              AND report_date BETWEEN :start AND :end
            ORDER BY report_date DESC
        ");
        $stmt->execute([':dept' => $name, ':start' => $week_start, ':end' => $week_end]);
        $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // 每日日报数统计
        $daily_counts = [];
        foreach ($reports as $r) {
            $d = $r['report_date'];
            $daily_counts[$d] = ($daily_counts[$d] ?? 0) + 1;
        }
        ksort($daily_counts);
        
        // 关键词分析
        $keywords = analyze_keywords($reports);
        
        $result['depts'][$key] = [
            'name'         => $name,
            'people'       => $people,
            'report_count' => count($reports),
            'person_count' => count($people),
            'daily_counts' => $daily_counts,
            'keywords'     => $keywords
        ];
        
        log_message("{$name}: {$result['depts'][$key]['report_count']} 条日报, "
                   . "{$result['depts'][$key]['person_count']} 人");
    }
    
    log_message("数据汇总完成");
    return $result;
}

// ============ 3. 生成每周综合审计 HTML ============
function generate_weekly_audit($data) {
    if (!defined('HTML_AUDIT_DIR')) {
        require_once __DIR__ . '/api/config.php';
    }
    
    $audit_dir = HTML_AUDIT_DIR . '/weekly';
    if (!is_dir($audit_dir)) {
        mkdir($audit_dir, 0755, true);
    }
    
    $week_start = $data['week_start'];
    $week_end   = $data['week_end'];
    $depts      = $data['depts'];
    
    ob_start();
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>综合审计周报 | <?php echo $week_start; ?> ~ <?php echo $week_end; ?></title>
    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:"Microsoft YaHei","PingFang SC",sans-serif;background:#f5f7fa;color:#333;line-height:1.6}
        .header{background:linear-gradient(135deg,#1a1a2e,#16213e,#0f3460);color:#fff;padding:40px 32px;text-align:center}
        .header h1{font-size:30px;margin-bottom:8px}
        .header .subtitle{opacity:0.85;font-size:16px}
        .container{max-width:1200px;margin:32px auto;padding:0 24px}
        .section-title{font-size:22px;font-weight:700;color:#1a1a2e;margin:32px 0 16px;padding-left:12px;border-left:3px solid #1677ff}

        /* 总览卡片 */
        .overview-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:24px}
        .ov-card{background:#fff;border-radius:12px;padding:20px;text-align:center;box-shadow:0 2px 8px rgba(0,0,0,0.06)}
        .ov-card .num{font-size:32px;font-weight:700;color:#1677ff}
        .ov-card .label{font-size:13px;color:#999;margin-top:4px}

        /* 对比表格 */
        .compare-table{width:100%;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.06);border-collapse:collapse}
        .compare-table th{background:#f0f5ff;padding:12px 16px;text-align:left;font-weight:600;color:#1a1a2e;font-size:14px}
        .compare-table td{padding:12px 16px;border-bottom:1px solid #f0f0f0;font-size:14px}
        .compare-table tr:last-child td{border-bottom:none}
        .highlight{background:#fffbe6;font-weight:600}

        /* 关键词 */
        .keyword-section{margin:16px 0}
        .kw-dept-label{font-weight:600;font-size:15px;margin-bottom:8px;color:#1a1a2e}
        .keyword-tag{display:inline-block;background:#e6f4ff;color:#1677ff;padding:4px 12px;border-radius:16px;margin:0 8px 8px 0;font-size:13px}
        .keyword-tag.hot{background:#fff2f0;color:#ff4d4f}
        .card{background:#fff;border-radius:12px;padding:20px;margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,0.06)}

        /* 图表占位 */
        .chart-box{background:#fff;border-radius:12px;padding:24px;margin:16px 0;box-shadow:0 2px 8px rgba(0,0,0,0.06);min-height:200px;display:flex;align-items:center;justify-content:center;color:#999;font-size:14px}

        .footer{text-align:center;padding:32px;color:#999;font-size:14px}
    </style>
</head>
<body>
    <div class="header">
        <h1>综合审计周报</h1>
        <div class="subtitle">
            <?php echo $week_start; ?> ~ <?php echo $week_end; ?>  ·  三个事业部日报数据汇总分析
        </div>
    </div>

    <div class="container">
        <!-- 总览 -->
        <div class="section-title">本周总览</div>
        <?php
        $total_reports  = 0;
        $total_people   = 0;
        $all_keywords   = [];
        foreach ($depts as $dk => $dv) {
            $total_reports += $dv['report_count'];
            $total_people  += $dv['person_count'];
            foreach ($dv['keywords'] as $kw => $cnt) {
                $all_keywords[$kw] = ($all_keywords[$kw] ?? 0) + $cnt;
            }
        }
        arsort($all_keywords);
        $top_kw = array_slice($all_keywords, 0, 10, true);
        ?>
        <div class="overview-grid">
            <div class="ov-card"><div class="num"><?php echo $total_reports; ?></div><div class="label">日报总数</div></div>
            <div class="ov-card"><div class="num"><?php echo $total_people; ?></div><div class="label">汇报人数</div></div>
            <div class="ov-card"><div class="num">3</div><div class="label">事业部</div></div>
            <div class="ov-card"><div class="num">7</div><div class="label">统计天数</div></div>
        </div>

        <!-- 跨部门对比 -->
        <div class="section-title">事业部对比</div>
        <table class="compare-table">
            <thead>
                <tr>
                    <th>事业部</th>
                    <th>日报数</th>
                    <th>汇报人数</th>
                    <th>人均日报</th>
                    <th>活跃天数</th>
                    <th>热门关键词</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($depts as $dk => $dv): 
                    $avg = $dv['person_count'] > 0 ? round($dv['report_count'] / $dv['person_count'], 1) : 0;
                    $active_days = count($dv['daily_counts']);
                    $top3 = array_slice($dv['keywords'], 0, 3, true);
                ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($dv['name']); ?></strong></td>
                    <td class="highlight"><?php echo $dv['report_count']; ?></td>
                    <td><?php echo $dv['person_count']; ?></td>
                    <td><?php echo $avg; ?></td>
                    <td><?php echo $active_days; ?>天</td>
                    <td><?php echo implode(' · ', array_keys($top3)); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- 各事业部关键词 -->
        <div class="section-title">关键词分布</div>
        <?php foreach ($depts as $dk => $dv): ?>
        <div class="card">
            <div class="kw-dept-label"><?php echo htmlspecialchars($dv['name']); ?></div>
            <?php 
            $cnt = 0;
            foreach ($dv['keywords'] as $kw => $freq): 
                $cls = ($cnt < 5) ? 'hot' : '';
            ?>
                <span class="keyword-tag <?php echo $cls; ?>"><?php echo htmlspecialchars($kw); ?>(<?php echo $freq; ?>)</span>
            <?php 
                $cnt++;
            endforeach; 
            ?>
        </div>
        <?php endforeach; ?>

        <!-- 每日趋势 -->
        <div class="section-title">本周每日日报数趋势</div>
        <table class="compare-table">
            <thead>
                <tr>
                    <th>日期</th>
                    <?php foreach ($depts as $dk => $dv): ?>
                    <th><?php echo htmlspecialchars($dv['name']); ?></th>
                    <?php endforeach; ?>
                    <th>合计</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $period = new DatePeriod(
                    new DateTime($week_start),
                    new DateInterval('P1D'),
                    (new DateTime($week_end))->modify('+1 day')
                );
                foreach ($period as $date):
                    $d = $date->format('Y-m-d');
                    $row_total = 0;
                ?>
                <tr>
                    <td><?php echo $d; ?></td>
                    <?php foreach ($depts as $dk => $dv): 
                        $cnt = $dv['daily_counts'][$d] ?? 0;
                        $row_total += $cnt;
                    ?>
                    <td><?php echo $cnt; ?></td>
                    <?php endforeach; ?>
                    <td class="highlight"><?php echo $row_total; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- 各事业部人员排行 -->
        <div class="section-title">人员汇报排行</div>
        <?php foreach ($depts as $dk => $dv): ?>
        <div class="card">
            <div class="kw-dept-label"><?php echo htmlspecialchars($dv['name']); ?></div>
            <table class="compare-table" style="margin-top:12px">
                <thead>
                    <tr><th>姓名</th><th>日报数</th><th>首次日期</th><th>最后日期</th></tr>
                </thead>
                <tbody>
                    <?php foreach (array_slice($dv['people'], 0, 10) as $p): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($p['creator_name']); ?></td>
                        <td class="highlight"><?php echo $p['report_count']; ?></td>
                        <td><?php echo $p['first_date']; ?></td>
                        <td><?php echo $p['last_date']; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endforeach; ?>

        <!-- 跨部门共用关键词 -->
        <?php
        // 找出在2个及以上部门出现的关键词
        $cross_kw = [];
        foreach ($all_keywords as $kw => $cnt) {
            $dept_count = 0;
            foreach ($depts as $dk => $dv) {
                if (isset($dv['keywords'][$kw])) $dept_count++;
            }
            if ($dept_count >= 2) $cross_kw[$kw] = $cnt;
        }
        arsort($cross_kw);
        ?>
        <?php if (!empty($cross_kw)): ?>
        <div class="section-title">跨部门共用关键词</div>
        <div class="card">
            <?php foreach ($cross_kw as $kw => $cnt): ?>
                <span class="keyword-tag hot"><?php echo htmlspecialchars($kw); ?>(<?php echo $cnt; ?>)</span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="footer">
        <p>数据来源: 企业微信汇报  ·  自动生成于 <?php echo date('Y-m-d H:i:s'); ?>  ·  salelog.congchu.com</p>
    </div>
</body>
</html>
    <?php
    $html = ob_get_clean();
    
    $file_path = $audit_dir . '/weekly_' . date('Y_W', strtotime($week_start)) . '.html';
    file_put_contents($file_path, $html);
    
    // 同时生成 latest.html 快捷入口
    copy($file_path, $audit_dir . '/latest.html');
    
    log_message("综合审计报告已生成: " . $file_path);
    log_message("快捷入口: " . $audit_dir . '/latest.html');
    return true;
}

// ============ 4. 更新缓存表 ============
function update_weekly_cache($data) {
    require_once __DIR__ . '/api/config.php';
    require_once __DIR__ . '/api/db.php';
    
    $pdo = DB::getPDO();
    $week_start = $data['week_start'];
    $week_end   = $data['week_end'];
    
    foreach ($data['depts'] as $key => $dv) {
        $stmt = $pdo->prepare("
            INSERT INTO audit_weekly (week_start, week_end, dept_key, report_count, person_count, keywords_json, stats_json)
            VALUES (:ws, :we, :dk, :rc, :pc, :kw, :st)
            ON DUPLICATE KEY UPDATE
                report_count = VALUES(report_count),
                person_count = VALUES(person_count),
                keywords_json = VALUES(keywords_json),
                stats_json = VALUES(stats_json)
        ");
        
        $stats = [
            'daily_counts' => $dv['daily_counts'],
            'people_rank'  => array_map(function($p) {
                return ['name' => $p['creator_name'], 'count' => $p['report_count']];
            }, array_slice($dv['people'], 0, 20))
        ];
        
        $stmt->execute([
            ':ws' => $week_start,
            ':we' => $week_end,
            ':dk' => $key,
            ':rc' => $dv['report_count'],
            ':pc' => $dv['person_count'],
            ':kw' => json_encode($dv['keywords'], JSON_UNESCAPED_UNICODE),
            ':st' => json_encode($stats, JSON_UNESCAPED_UNICODE)
        ]);
    }
    
    log_message("缓存表已更新 (audit_weekly)");
    return true;
}

// ============ 关键词分析（与 index.php 一致） ============
function analyze_keywords($reports) {
    $keywords = [];
    $common_words = ['的','了','在','是','我','有','和','就','不','人','都','一','一个',
                     '上','也','很','到','说','要','去','你','会','着','没有','看','好',
                     '自己','这','没有','目前','今天','昨天','本周','上周','现在','进行',
                     '对于','通过','可以','需要','已经','因为','所以','但是','如果','虽然',
                     '而且','并且','或者','以及','不仅','同时','另外','此外','因此'];
    
    foreach ($reports as $report) {
        $text = $report['content_text'] ?? '';
        if (empty($text)) continue;
        
        $text = preg_replace('/<br\s*\/?>/i', "\n", $text);
        $text = strip_tags($text);
        
        $lines = preg_split('/\r\n|\r|\n/', $text);
        $filtered_text = '';
        foreach ($lines as $line) {
            $line = trim($line);
            if (preg_match('/^【.+】/', $line)) continue;
            if (empty($line)) continue;
            $filtered_text .= $line . ' ';
        }
        
        $words = preg_split('/[\s,，。！？；：、]+/u', $filtered_text);
        
        foreach ($words as $word) {
            $word = trim($word);
            if (mb_strlen($word) < 2 || mb_strlen($word) > 6) continue;
            if (in_array($word, $common_words)) continue;
            if (preg_match('/^\d+$/', $word)) continue;
            
            if (!isset($keywords[$word])) {
                $keywords[$word] = 0;
            }
            $keywords[$word]++;
        }
    }
    
    arsort($keywords);
    return array_slice($keywords, 0, 20, true);
}

// ============ 执行 ============
$result = main();

$end_time = microtime(true);
$execution_time = round($end_time - $start_time, 2);
log_message("任务总耗时: {$execution_time} 秒");

exit($result ? 0 : 1);