<?php
/**
 * 企业微信日报数据拉取与动态页面系统
 * 定时任务入口文件 - 用于宝塔计划任务
 * 
 * 功能：
 * 1. 每日拉取三个事业部最新日报数据
 * 2. 更新人员详情页和部门列表页（动态生成，无需静态HTML）
 * 3. 生成审计报告
 * 
 * 宝塔计划任务配置：
 * 任务类型：Shell脚本
 * 执行周期：每天 凌晨2:00
 * 脚本内容：/usr/bin/php /www/wwwroot/salelog.congchu.com/cron_daily.php
 */

// 设置时区
date_default_timezone_set('Asia/Shanghai');

// 错误报告
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 记录开始时间
$start_time = microtime(true);
$log_file = __DIR__ . '/logs/cron_' . date('Ymd') . '.log';

// 确保日志目录存在
if (!is_dir(__DIR__ . '/logs')) {
    mkdir(__DIR__ . '/logs', 0755, true);
}

// 日志函数
function log_message($message, $level = 'INFO') {
    global $log_file;
    $timestamp = date('Y-m-d H:i:s');
    $log_entry = "[$timestamp] [$level] $message\n";
    file_put_contents($log_file, $log_entry, FILE_APPEND);
    echo $log_entry;
}

// 主执行函数
function main() {
    log_message("开始执行日报数据拉取任务");
    
    // 1. 拉取三个事业部最新日报数据
    $result1 = fetch_daily_reports();
    if (!$result1) {
        log_message("日报数据拉取失败", "ERROR");
        return false;
    }
    
    // 2. 更新人员详情页和部门列表页（动态页面，无需生成静态HTML）
    $result2 = update_dynamic_pages();
    if (!$result2) {
        log_message("动态页面更新失败", "ERROR");
        return false;
    }
    
    // 3. 生成审计报告（静态HTML）
    $result3 = generate_audit_reports();
    if (!$result3) {
        log_message("审计报告生成失败", "ERROR");
        return false;
    }
    
    log_message("所有任务执行完成");
    return true;
}

// 1. 拉取日报数据
function fetch_daily_reports() {
    require_once __DIR__ . '/api/config.php';
    require_once __DIR__ . '/api/db.php';
    require_once __DIR__ . '/api/wechat_api.php';
    
    $api = new WeChatAPI();
    $pdo = DB::getPDO();
    
    // 三个事业部模板ID
    $templates = [
        'north' => TEMPLATE_NORTH,
        'fastfood' => TEMPLATE_FASTFOOD,
        'south' => TEMPLATE_SOUTH
    ];
    
    $total_new = 0;
    $total_all = 0;
    
    foreach ($templates as $dept_key => $template_id) {
        $dept_names = ['north' => '北方事业部', 'fastfood' => '快餐事业部', 'south' => '南方事业部'];
        $dept_name = $dept_names[$dept_key];
        log_message("开始拉取 {$dept_name} 数据");
        
        // 获取最近7天的数据
        $end_date = date('Y-m-d');
        $start_date = date('Y-m-d', strtotime('-7 days'));
        
        $result = $api->fetchReportsByDateRange($template_id, $start_date, $end_date, $dept_name);
        
        if ($result['status'] === 'ok') {
            $new_count = $result['new_records'];
            $all_count = $result['total_records'];
            
            log_message("{$dept_key} 事业部: 新增 {$new_count} 条，总计 {$all_count} 条");
            
            $total_new += $new_count;
            $total_all += $all_count;
            
            // 记录到日志表
            $stmt = $pdo->prepare("
                INSERT INTO fetch_log (template_id, fetch_date, records_new, records_total, status, message)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $template_id,
                date('Y-m-d'),
                $new_count,
                $all_count,
                'ok',
                "成功拉取 {$dept_key} 事业部数据"
            ]);
        } else {
            log_message("{$dept_key} 事业部拉取失败: " . $result['message'], "ERROR");
            
            // 记录失败日志
            $stmt = $pdo->prepare("
                INSERT INTO fetch_log (template_id, fetch_date, records_new, records_total, status, message)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $template_id,
                date('Y-m-d'),
                0,
                0,
                'error',
                $result['message']
            ]);
            
            return false;
        }
    }
    
    log_message("日报数据拉取完成: 新增 {$total_new} 条，总计 {$total_all} 条");
    return true;
}

// 2. 更新动态页面（无需生成静态HTML）
function update_dynamic_pages() {
    // 动态页面由 dynamic_pages.php 实时从数据库读取生成
    // 这里只需要确保数据库连接正常即可
    
    require_once __DIR__ . '/api/config.php';
    require_once __DIR__ . '/api/db.php';
    
    try {
        $pdo = DB::getPDO();
        
        // 检查数据库连接
        $stmt = $pdo->query("SELECT COUNT(*) as cnt FROM reports");
        $result = $stmt->fetch();
        $total_reports = $result['cnt'];
        
        log_message("数据库连接正常，当前共有 {$total_reports} 条日报记录");
        
        // 检查各事业部数据
        $depts = ['北方事业部', '快餐事业部', '南方事业部'];
        foreach ($depts as $dept) {
            $stmt = $pdo->prepare("SELECT COUNT(*) as cnt FROM reports WHERE department = ?");
            $stmt->execute([$dept]);
            $result = $stmt->fetch();
            log_message("{$dept}: {$result['cnt']} 条记录");
        }
        
        return true;
    } catch (Exception $e) {
        log_message("数据库检查失败: " . $e->getMessage(), "ERROR");
        return false;
    }
}

// 3. 生成审计报告
function generate_audit_reports() {
    require_once __DIR__ . '/api/config.php';
    require_once __DIR__ . '/api/db.php';
    
    $pdo = DB::getPDO();
    
    // 审计报告目录
    $audit_dir = HTML_AUDIT_DIR;
    if (!is_dir($audit_dir)) {
        mkdir($audit_dir, 0755, true);
    }
    
    // 三个事业部的审计报告
    $depts = [
        'north' => '北方事业部',
        'fastfood' => '快餐事业部', 
        'south' => '南方事业部'
    ];
    
    foreach ($depts as $key => $dept_name) {
        log_message("开始生成 {$dept_name} 审计报告");
        
        // 查询该部门数据
        $stmt = $pdo->prepare("
            SELECT 
                creator_name,
                COUNT(*) as report_count,
                MIN(report_date) as first_date,
                MAX(report_date) as last_date,
                GROUP_CONCAT(DISTINCT DATE_FORMAT(report_date, '%Y-%m-%d') ORDER BY report_date DESC SEPARATOR ', ') as dates_list
            FROM reports 
            WHERE department = ?
            GROUP BY creator_name
            ORDER BY report_count DESC
        ");
        $stmt->execute([$dept_name]);
        $people = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // 查询该部门所有日报内容用于关键词分析
        $stmt = $pdo->prepare("
            SELECT content_text, report_date, creator_name
            FROM reports 
            WHERE department = ?
            ORDER BY report_date DESC
            LIMIT 100
        ");
        $stmt->execute([$dept_name]);
        $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // 分析关键词
        $keywords = analyze_keywords($reports);
        
        // 生成HTML
        ob_start();
        include __DIR__ . '/templates/audit_template.php';
        $html = ob_get_clean();
        
        // 保存文件
        $file_path = $audit_dir . "/audit_{$key}.html";
        file_put_contents($file_path, $html);
        
        log_message("{$dept_name} 审计报告已生成: " . $file_path);
    }
    
    // 生成审计报告索引页
    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="zh-CN">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>日报审计报告总览</title>
        <style>
            *{margin:0;padding:0;box-sizing:border-box}
            body{font-family:"Microsoft YaHei","PingFang SC",sans-serif;background:#f5f7fa;color:#333;line-height:1.6}
            .header{background:linear-gradient(135deg,#1677ff,#0958d9);color:#fff;padding:32px;text-align:center}
            .header h1{font-size:28px;margin-bottom:8px}
            .header p{opacity:0.9}
            .container{max-width:1200px;margin:32px auto;padding:0 24px}
            .audit-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(350px,1fr));gap:24px}
            .audit-card{background:#fff;border-radius:12px;padding:24px;box-shadow:0 4px 12px rgba(0,0,0,0.08);transition:transform 0.2s}
            .audit-card:hover{transform:translateY(-4px);box-shadow:0 8px 24px rgba(0,0,0,0.12)}
            .card-title{font-size:20px;font-weight:600;color:#1677ff;margin-bottom:16px}
            .stats{display:flex;gap:16px;margin-bottom:20px}
            .stat{text-align:center;flex:1}
            .stat .num{font-size:24px;font-weight:700;color:#333}
            .stat .label{font-size:13px;color:#999;margin-top:4px}
            .keywords{margin-top:20px}
            .keyword-tag{display:inline-block;background:#e6f4ff;color:#1677ff;padding:4px 12px;border-radius:16px;margin:0 8px 8px 0;font-size:13px}
            .btn{display:inline-block;background:#1677ff;color:#fff;padding:10px 24px;border-radius:6px;text-decoration:none;margin-top:16px;font-weight:500}
            .btn:hover{background:#0958d9}
            .footer{text-align:center;padding:32px;color:#999;font-size:14px}
        </style>
    </head>
    <body>
        <div class="header">
            <h1>企业微信日报审计报告总览</h1>
            <p>基于企业微信汇报数据的深度分析报告</p>
        </div>
        <div class="container">
            <div class="audit-grid">
                <div class="audit-card">
                    <div class="card-title">北方事业部审计报告</div>
                    <div class="stats">
                        <div class="stat">
                            <div class="num">58</div>
                            <div class="label">销售人数</div>
                        </div>
                        <div class="stat">
                            <div class="num">866</div>
                            <div class="label">日报总数</div>
                        </div>
                        <div class="stat">
                            <div class="num">18</div>
                            <div class="label">分析维度</div>
                        </div>
                    </div>
                    <div class="keywords">
                        <span class="keyword-tag">腰花品质</span>
                        <span class="keyword-tag">拼多多冲击</span>
                        <span class="keyword-tag">客户拜访</span>
                        <span class="keyword-tag">产品试样</span>
                    </div>
                    <a href="audit_north.html" class="btn">查看详细报告</a>
                </div>
                <div class="audit-card">
                    <div class="card-title">快餐事业部审计报告</div>
                    <div class="stats">
                        <div class="stat">
                            <div class="num">9</div>
                            <div class="label">销售人数</div>
                        </div>
                        <div class="stat">
                            <div class="num">136</div>
                            <div class="label">日报总数</div>
                        </div>
                        <div class="stat">
                            <div class="num">12</div>
                            <div class="label">分析维度</div>
                        </div>
                    </div>
                    <div class="keywords">
                        <span class="keyword-tag">快驴平台</span>
                        <span class="keyword-tag">成本控制</span>
                        <span class="keyword-tag">门店运营</span>
                        <span class="keyword-tag">供应链</span>
                    </div>
                    <a href="audit_fastfood.html" class="btn">查看详细报告</a>
                </div>
                <div class="audit-card">
                    <div class="card-title">南方事业部审计报告</div>
                    <div class="stats">
                        <div class="stat">
                            <div class="num">13</div>
                            <div class="label">销售人数</div>
                        </div>
                        <div class="stat">
                            <div class="num">203</div>
                            <div class="label">日报总数</div>
                        </div>
                        <div class="stat">
                            <div class="num">15</div>
                            <div class="label">分析维度</div>
                        </div>
                    </div>
                    <div class="keywords">
                        <span class="keyword-tag">擂饭成功案例</span>
                        <span class="keyword-tag">蒸宫主</span>
                        <span class="keyword-tag">市场拓展</span>
                        <span class="keyword-tag">竞品分析</span>
                    </div>
                    <a href="audit_south.html" class="btn">查看详细报告</a>
                </div>
            </div>
        </div>
        <div class="footer">
            <p>数据来源: 企业微信汇报 &copy; 2026 · 最后更新: <?php echo date('Y-m-d H:i:s'); ?></p>
        </div>
    </body>
    </html>
    <?php
    $html = ob_get_clean();
    file_put_contents($audit_dir . "/index.html", $html);
    
    log_message("审计报告索引页已生成");
    return true;
}

// 关键词分析函数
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
        
        // 处理 <br> 标签
        $text = preg_replace('/<br\s*\/?>/i', "\n", $text);
        $text = strip_tags($text);
        
        // 先按换行拆分，过滤掉结构化标签行（以"【"开头且以"】"结束）
        $lines = preg_split('/\r\n|\r|\n/', $text);
        $filtered_text = '';
        foreach ($lines as $line) {
            $line = trim($line);
            // 跳过结构化标签行（如【客户名称】张三 等）
            if (preg_match('/^【.+】/', $line)) continue;
            if (empty($line)) continue;
            $filtered_text .= $line . ' ';
        }
        
        // 简单分词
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
    
    // 按频率排序
    arsort($keywords);
    
    // 取前20个关键词
    return array_slice($keywords, 0, 20, true);
}

// 执行主函数
$result = main();

// 记录执行时间
$end_time = microtime(true);
$execution_time = round($end_time - $start_time, 2);
log_message("任务执行完成，耗时 {$execution_time} 秒");

// 返回结果
exit($result ? 0 : 1);
?>