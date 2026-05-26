<?php
/**
 * 动态页面控制器
 * 所有页面请求都通过此文件路由，从数据库实时读取数据
 * 
 * 路由规则（通过 .htaccess 重写）：
 * - / 或 /index.html → 首页
 * - /北方事业部/ → 部门人员列表页
 * - /北方事业部/吴小磊_日报详情.html → 人员详情页
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$pdo = DB::getPDO();
$request_uri = $_SERVER['REQUEST_URI'] ?? '';
$path = parse_url($request_uri, PHP_URL_PATH);
// 部分 Apache 会把中文二次编码，先解码一次
$path = rawurldecode($path);

// ==================== 路由1: 首页 ====================
if ($path === '/' || $path === '/index.html' || $path === '/index.php') {
    render_index($pdo);
    exit;
}

// ==================== 路由1.5: 审计报告页 ====================
if (preg_match('#^/audit/([^/]+)$#u', $path, $matches)) {
    $dept = $matches[1];
    render_audit($pdo, $dept);
    exit;
}

// ==================== 路由2: 人员详情页 /事业部/姓名_日报详情.html ====================
if (preg_match('#^/([^/]+)/([^/]+)_日报详情\.html$#u', $path, $matches)) {
    $dept        = $matches[1];
    $person_name = $matches[2];
    render_person_detail($pdo, $dept, $person_name);
    exit;
}

// ==================== 路由3: 部门列表页 /事业部/ ====================
if (preg_match('#^/([^/]+)/?$#u', $path, $matches)) {
    $dept = $matches[1];
    // 排除已知非部门目录
    $non_depts = ['audit', 'audit_reports', 'logs', 'api', 'config.php', 'db.php', 'wechat_api.php',
                  'fetch_reports.php', 'generate_html.php', 'cron_daily.php', 'dynamic_pages.php',
                  'index.php', 'index.html', 'favicon.ico', '.htaccess', 'fix_index.php'];
    if (in_array($dept, $non_depts)) {
        http_response_code(404);
        echo '404 Not Found';
        exit;
    }
    render_dept_list($pdo, $dept);
    exit;
}

// ==================== 404 ====================
http_response_code(404);
echo '404 Not Found';

// ==================== 渲染函数 ====================

/**
 * 首页：三个事业部概览 + 审计报告入口
 */
function render_index($pdo) {
    $depts = ['北方事业部', '快餐事业部', '南方事业部'];
    $stats = [];
    $total_reports = 0;
    $total_people  = 0;
    foreach ($depts as $dept) {
        $s = $pdo->prepare("SELECT 
            COUNT(DISTINCT creator_name) as people_cnt,
            COUNT(*) as report_cnt,
            MIN(report_date) as first_date,
            MAX(report_date) as last_date
        FROM reports WHERE department = ?");
        $s->execute([$dept]);
        $stats[$dept] = $s->fetch(PDO::FETCH_ASSOC);
        $total_reports += $stats[$dept]['report_cnt'];
        $total_people  += $stats[$dept]['people_cnt'];
    }

    $dept_icons = [
        '北方事业部' => ['bg' => '#1677ff', 'label' => 'NORTH'],
        '快餐事业部' => ['bg' => '#52c41a', 'label' => 'FASTFOOD'],
        '南方事业部' => ['bg' => '#fa8c16', 'label' => 'SOUTH'],
    ];
    $dept_audit = [
        '北方事业部' => 'north',
        '快餐事业部' => 'fastfood',
        '南方事业部' => 'south',
    ];

    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>企业微信日报系统</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:"Microsoft YaHei","PingFang SC",sans-serif;background:#f0f2f5;color:#333;line-height:1.6}
.top-bar{background:#fff;padding:16px 32px;display:flex;align-items:center;justify-content:space-between;box-shadow:0 1px 4px rgba(0,0,0,0.06)}
.top-bar .logo{font-size:18px;font-weight:700;color:#1677ff}
.top-bar .update{font-size:13px;color:#999}
.hero{background:linear-gradient(135deg,#1677ff,#0958d9);color:#fff;padding:40px 32px;text-align:center}
.hero h1{font-size:28px;margin-bottom:8px}
.hero p{opacity:0.85;font-size:15px}
.hero .total-stats{display:flex;justify-content:center;gap:40px;margin-top:24px}
.hero .total-stat .num{font-size:32px;font-weight:700}
.hero .total-stat .label{font-size:13px;opacity:0.8}
.container{max-width:1200px;margin:24px auto;padding:0 24px}
.section-title{font-size:18px;font-weight:600;margin-bottom:16px;display:flex;align-items:center;gap:8px}
.section-title::before{content:'';width:4px;height:20px;background:#1677ff;border-radius:2px;display:inline-block}
.dept-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:20px;margin-bottom:32px}
.dept-card{background:#fff;border-radius:12px;padding:24px;box-shadow:0 2px 8px rgba(0,0,0,0.06);transition:all .2s}
.dept-card:hover{transform:translateY(-4px);box-shadow:0 8px 24px rgba(0,0,0,0.1)}
.dept-card .card-top{display:flex;align-items:center;gap:12px;margin-bottom:16px}
.dept-card .card-icon{width:44px;height:44px;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:12px}
.dept-card .card-name{font-size:18px;font-weight:600}
.dept-card .stats-row{display:flex;gap:16px;margin-bottom:16px}
.dept-card .stat-item{flex:1;text-align:center}
.dept-card .stat-item .val{font-size:24px;font-weight:700;color:#1677ff}
.dept-card .stat-item .lbl{font-size:12px;color:#999;margin-top:2px}
.dept-card .card-actions{display:flex;gap:10px}
.dept-card .btn{flex:1;text-align:center;padding:8px 0;border-radius:6px;font-size:14px;text-decoration:none;font-weight:500;transition:all .2s}
.dept-card .btn-primary{background:#1677ff;color:#fff}
.dept-card .btn-primary:hover{background:#0958d9}
.dept-card .btn-outline{border:1px solid #1677ff;color:#1677ff}
.dept-card .btn-outline:hover{background:#e6f4ff}
.audit-section{margin-bottom:32px}
.audit-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:20px}
.audit-card{background:#fff;border-radius:12px;padding:24px;box-shadow:0 2px 8px rgba(0,0,0,0.06);transition:all .2s}
.audit-card:hover{transform:translateY(-4px);box-shadow:0 8px 24px rgba(0,0,0,0.1)}
.audit-card .audit-title{font-size:16px;font-weight:600;color:#333;margin-bottom:8px}
.audit-card .audit-desc{font-size:13px;color:#999;margin-bottom:16px}
.audit-card .audit-link{display:inline-block;background:#f5f5f5;color:#1677ff;padding:6px 16px;border-radius:6px;text-decoration:none;font-size:13px}
.audit-card .audit-link:hover{background:#e6f4ff}
.footer{text-align:center;padding:32px;color:#bbb;font-size:13px}
</style>
</head>
<body>
<div class="top-bar">
    <div class="logo">企业微信日报系统</div>
    <div class="update">数据更新至 <?php echo date('Y-m-d H:i:s'); ?></div>
</div>
<div class="hero">
    <h1>日报数据总览</h1>
    <p>基于企业微信汇报 · 三大事业部 · 实时数据</p>
    <div class="total-stats">
        <div class="total-stat"><div class="num"><?php echo $total_people; ?></div><div class="label">销售人数</div></div>
        <div class="total-stat"><div class="num"><?php echo $total_reports; ?></div><div class="label">日报总数</div></div>
        <div class="total-stat"><div class="num">3</div><div class="label">事业部</div></div>
    </div>
</div>
<div class="container">
    <div class="section-title">事业部概览</div>
    <div class="dept-grid">
    <?php foreach ($stats as $dept => $s): 
        $d = $dept_icons[$dept];
        $encoded_dept = urlencode($dept);
    ?>
        <div class="dept-card">
            <div class="card-top">
                <div class="card-icon" style="background:<?php echo $d['bg']; ?>"><?php echo $d['label']; ?></div>
                <div class="card-name"><?php echo htmlspecialchars($dept); ?></div>
            </div>
            <div class="stats-row">
                <div class="stat-item"><div class="val"><?php echo $s['people_cnt']; ?></div><div class="lbl">人数</div></div>
                <div class="stat-item"><div class="val"><?php echo $s['report_cnt']; ?></div><div class="lbl">日报数</div></div>
                <div class="stat-item"><div class="val"><?php echo $s['first_date']; ?></div><div class="lbl">最早</div></div>
                <div class="stat-item"><div class="val"><?php echo $s['last_date']; ?></div><div class="lbl">最近</div></div>
            </div>
            <div class="card-actions">
                <a href="/<?php echo $encoded_dept; ?>/" class="btn btn-primary">查看人员</a>
                <a href="/audit/<?php echo $encoded_dept; ?>" class="btn btn-outline">审计报告</a>
            </div>
        </div>
    <?php endforeach; ?>
    </div>

    <div class="section-title">审计报告</div>
    <div class="audit-grid">
        <?php foreach ($dept_audit as $dept => $key): $encoded_dept = urlencode($dept); ?>
        <div class="audit-card">
            <div class="audit-title"><?php echo htmlspecialchars($dept); ?> 审计报告</div>
            <div class="audit-desc">深度分析日报数据，发现趋势与异常</div>
            <a href="/audit/<?php echo $encoded_dept; ?>" class="audit-link">查看报告 </a>
        </div>
        <?php endforeach; ?>
    </div>
    
    <div class="section-title">全站综合审计</div>
    <div style="background:#fff;border-radius:12px;padding:24px;box-shadow:0 2px 8px rgba(0,0,0,0.06);margin-bottom:32px;">
        <h2 style="font-size:18px;margin-bottom:12px;color:#1677ff;">全站数据总计与 AI 深度分析</h2>
        <p style="color:#666;margin-bottom:16px;">对三大事业部数据进行穿透分析，结合 DeepSeek 获取总评。</p>
        <a href="/audit/<?php echo urlencode('全站总计'); ?>" style="display:inline-block;background:#1677ff;color:#fff;padding:8px 20px;border-radius:6px;text-decoration:none;">🚀 查看全站深度 AI 审计</a>
    </div>
</div>
<div class="footer">企业微信日报系统 &copy; 2026 · 全部数据实时读取自数据库</div>
</body>
</html>
    <?php
}

/**
 * 部门人员列表页：/事业部/
 */
function render_dept_list($pdo, $dept) {
    $stmt = $pdo->prepare("
        SELECT creator_name, COUNT(*) as cnt,
               MIN(report_date) as first_date,
               MAX(report_date) as last_date
        FROM reports WHERE department = ?
        GROUP BY creator_name ORDER BY cnt DESC
    ");
    $stmt->execute([$dept]);
    $people = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($people)) {
        http_response_code(404);
        echo '<!DOCTYPE html><meta charset="UTF-8"><h1>404</h1><p>事业部 "' . htmlspecialchars($dept) . '" 没有数据</p>';
        exit;
    }

    $total_people  = count($people);
    $total_reports = array_sum(array_column($people, 'cnt'));

    // 审计文件映射
    $audit_map = ['北方事业部'=>'north','快餐事业部'=>'fastfood','南方事业部'=>'south'];
    $audit_key = $audit_map[$dept] ?? '';

    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title><?php echo htmlspecialchars($dept); ?> - 日报系统</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:"Microsoft YaHei","PingFang SC",sans-serif;background:#f0f2f5;color:#333;line-height:1.6}
.top-bar{background:#fff;padding:16px 32px;display:flex;align-items:center;justify-content:space-between;box-shadow:0 1px 4px rgba(0,0,0,0.06)}
.top-bar .logo{font-size:18px;font-weight:700;color:#1677ff}
.breadcrumb{padding:12px 32px;background:#fff;border-bottom:1px solid #eee;font-size:14px}
.breadcrumb a{color:#1677ff;text-decoration:none}
.breadcrumb span{color:#999}
.header{background:linear-gradient(135deg,#1677ff,#0958d9);color:#fff;padding:32px;text-align:center}
.header h1{font-size:24px;margin-bottom:4px}
.container{max-width:1200px;margin:24px auto;padding:0 24px}
.stats{display:flex;gap:16px;margin-bottom:24px;flex-wrap:wrap}
.stat-box{background:#fff;border-radius:8px;padding:20px;text-align:center;min-width:120px;box-shadow:0 2px 8px rgba(0,0,0,0.06);flex:1}
.stat-box .num{font-size:28px;font-weight:700;color:#1677ff}
.stat-box .lbl{font-size:13px;color:#999;margin-top:4px}
.person-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px}
.person-card{background:#fff;border-radius:8px;padding:20px;box-shadow:0 2px 6px rgba(0,0,0,0.04);transition:all .2s}
.person-card:hover{box-shadow:0 4px 12px rgba(0,0,0,0.1);transform:translateY(-2px)}
.person-card a{color:#1677ff;text-decoration:none;font-size:15px;font-weight:500}
.person-card .meta{font-size:12px;color:#999;margin-top:6px}
.person-card .date-range{font-size:11px;color:#bbb;margin-top:4px}
.footer{text-align:center;padding:32px;color:#bbb;font-size:13px}
</style>
</head>
<body>
<div class="top-bar"><div class="logo">企业微信日报系统</div></div>
<div class="breadcrumb"><a href="/">首页</a> &gt; <span><?php echo htmlspecialchars($dept); ?></span></div>
<div class="header">
    <h1><?php echo htmlspecialchars($dept); ?></h1>
    <p>企业微信汇报数据</p>
</div>
<div class="container">
    <div class="stats">
        <div class="stat-box"><div class="num"><?php echo $total_people; ?></div><div class="lbl">总人数</div></div>
        <div class="stat-box"><div class="num"><?php echo $total_reports; ?></div><div class="lbl">日报总数</div></div>
        <div class="stat-box"><div class="num"><?php echo round($total_reports / max($total_people, 1), 1); ?></div><div class="lbl">人均日报</div></div>
        <?php if ($audit_key): ?>
        <div class="stat-box"><div class="num"><a href="/audit_reports/audit_<?php echo $audit_key; ?>.html">查看</a></div><div class="lbl">审计报告</div></div>
        <?php endif; ?>
    </div>
    <div class="person-grid">
    <?php foreach ($people as $p): 
        $encoded_name = urlencode($p['creator_name']);
        $encoded_dept = urlencode($dept);
    ?>
        <div class="person-card">
            <a href="/<?php echo $encoded_dept; ?>/<?php echo $encoded_name; ?>_日报详情.html"><?php echo htmlspecialchars($p['creator_name']); ?></a>
            <div class="meta"><?php echo $p['cnt']; ?> 篇日报</div>
            <div class="date-range"><?php echo $p['first_date']; ?> ~ <?php echo $p['last_date']; ?></div>
        </div>
    <?php endforeach; ?>
    </div>
</div>
<div class="footer">企业微信日报系统 &copy; 2026 · 数据实时读取</div>
</body>
</html>
    <?php
}

/**
 * 人员详情页：/事业部/姓名_日报详情.html
 */
function render_person_detail($pdo, $dept, $person_name) {
    $stmt = $pdo->prepare("
        SELECT * FROM reports
        WHERE department = ? AND creator_name = ?
        ORDER BY report_date DESC
    ");
    $stmt->execute([$dept, $person_name]);
    $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($reports)) {
        http_response_code(404);
        echo '<!DOCTYPE html><meta charset="UTF-8"><h1>404</h1><p>未找到 "' . htmlspecialchars($person_name) . '" 的日报数据</p>';
        exit;
    }

    $total       = count($reports);
    $first_date  = $reports[$total-1]['report_date'];
    $last_date   = $reports[0]['report_date'];
    $encoded_dept = urlencode($dept);

    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title><?php echo htmlspecialchars($person_name); ?> - 日报详情</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:"Microsoft YaHei","PingFang SC",sans-serif;background:#f0f2f5;color:#333;line-height:1.8}
.top-bar{background:#fff;padding:16px 32px;display:flex;align-items:center;justify-content:space-between;box-shadow:0 1px 4px rgba(0,0,0,0.06)}
.top-bar .logo{font-size:18px;font-weight:700;color:#1677ff}
.breadcrumb{padding:12px 32px;background:#fff;border-bottom:1px solid #eee;font-size:14px}
.breadcrumb a{color:#1677ff;text-decoration:none}
.breadcrumb span{color:#999}
.header{background:linear-gradient(135deg,#1677ff,#0958d9);color:#fff;padding:32px;text-align:center}
.header h1{font-size:24px;margin-bottom:4px}
.header p{opacity:0.85}
.container{max-width:900px;margin:24px auto;padding:0 24px}
.stats{display:flex;gap:16px;margin-bottom:24px;flex-wrap:wrap}
.stat-box{background:#fff;border-radius:8px;padding:20px;text-align:center;min-width:100px;box-shadow:0 2px 8px rgba(0,0,0,0.06);flex:1}
.stat-box .num{font-size:26px;font-weight:700;color:#1677ff}
.stat-box .lbl{font-size:12px;color:#999;margin-top:4px}
.report-card{background:#fff;border-radius:10px;padding:24px;margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,0.06)}
.report-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid #f0f0f0}
.report-date{font-size:16px;font-weight:600;color:#1677ff}
.report-time{font-size:13px;color:#999}
.section{margin-bottom:16px}
.section-title{font-size:14px;font-weight:600;color:#666;margin-bottom:8px;padding-left:8px;border-left:3px solid #1677ff}
.section-content{font-size:14px;line-height:1.8;white-space:pre-wrap;background:#fafafa;padding:14px 16px;border-radius:8px}
.footer{text-align:center;padding:32px;color:#bbb;font-size:13px}
</style>
</head>
<body>
<div class="top-bar"><div class="logo">企业微信日报系统</div></div>
<div class="breadcrumb"><a href="/">首页</a> &gt; <a href="/<?php echo $encoded_dept; ?>/"><?php echo htmlspecialchars($dept); ?></a> &gt; <span><?php echo htmlspecialchars($person_name); ?></span></div>
<div class="header">
    <h1><?php echo htmlspecialchars($person_name); ?></h1>
    <p><?php echo htmlspecialchars($dept); ?> · 共 <?php echo $total; ?> 条日报</p>
</div>
<div class="container">
    <div class="stats">
        <div class="stat-box"><div class="num"><?php echo $total; ?></div><div class="lbl">日报总数</div></div>
        <div class="stat-box"><div class="num"><?php echo $first_date; ?></div><div class="lbl">最早日期</div></div>
        <div class="stat-box"><div class="num"><?php echo $last_date; ?></div><div class="lbl">最近日期</div></div>
    </div>
    <?php foreach ($reports as $report): 
        $content      = json_decode($report['content_json'] ?? '[]', true);
        if (!is_array($content)) $content = [];
        $plan         = trim(strip_tags($content['plan'] ?? ''));
        $result       = trim(strip_tags($content['result'] ?? ''));
        $pain         = trim(strip_tags($content['pain'] ?? ''));
        $support      = trim(strip_tags($content['support'] ?? ''));
        $other        = trim(strip_tags($content['other'] ?? ''));
        $report_date  = $report['report_date'] ?? '';
        $create_time  = $report['create_time'] ?? '';
    ?>
    <div class="report-card">
        <div class="report-header">
            <div class="report-date"><?php echo $report_date; ?></div>
            <div class="report-time"><?php echo $create_time; ?></div>
        </div>
        <?php if ($plan): ?>
        <div class="section"><div class="section-title">计划</div><div class="section-content"><?php echo nl2br(htmlspecialchars($plan)); ?></div></div>
        <?php endif; ?>
        <?php if ($result): ?>
        <div class="section"><div class="section-title">结果</div><div class="section-content"><?php echo nl2br(htmlspecialchars($result)); ?></div></div>
        <?php endif; ?>
        <?php if ($pain): ?>
        <div class="section"><div class="section-title">痛点</div><div class="section-content"><?php echo nl2br(htmlspecialchars($pain)); ?></div></div>
        <?php endif; ?>
        <?php if ($support): ?>
        <div class="section"><div class="section-title">支持</div><div class="section-content"><?php echo nl2br(htmlspecialchars($support)); ?></div></div>
        <?php endif; ?>
        <?php if ($other): ?>
        <div class="section"><div class="section-title">其他</div><div class="section-content"><?php echo nl2br(htmlspecialchars($other)); ?></div></div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<div class="footer">企业微信日报系统 &copy; 2026 · 数据实时读取</div>
</body>
</html>
    <?php
}

/**
 * 渲染动态审计页
 */
function render_audit($pdo, $dept) {
    $stmt = $pdo->prepare("SELECT * FROM daily_audits WHERE department = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$dept]);
    $audit = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$audit) {
        http_response_code(404);
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><title>审计生成中</title><style>body{font-family:sans-serif;text-align:center;padding:50px;}</style></head><body><h1>报告正在生成</h1><p>尚未生成 ' . htmlspecialchars($dept) . ' 的 AI 审计报告，请等待每日定时任务拉取完毕。</p><br><a href="/">返回首页</a></body></html>';
        exit;
    }

    $stats = json_decode($audit['stats_json'], true) ?: [];
    $total = $stats['total'] ?? 0;
    $userCount = $stats['userCount'] ?? 0;
    $uniqueDates = $stats['uniqueDates'] ?? 0;
    $activeDays = $stats['activeDays'] ?? 0;
    $dateRange = $stats['dateRange'] ?? '';
    $alerts = $audit['alerts_html'] ?? '';
    $topWords = $stats['topWords'] ?? [];
    $topUsers = $stats['topUsers'] ?? [];
    $deepseek_summary = $audit['deepseek_summary'] ?? '';

    header('Content-Type: text/html; charset=utf-8');
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title><?php echo htmlspecialchars($dept); ?> · AI审计报告</title>
    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:"Microsoft YaHei","PingFang SC",sans-serif;background:#f5f7fa;color:#333;line-height:1.8}
        .header{background:linear-gradient(135deg,#1677ff,#0958d9);color:#fff;padding:24px 32px;text-align:center}
        .header h1{font-size:24px;margin-bottom:4px}
        .header p{font-size:14px;opacity:.9}
        .breadcrumb{padding:12px 32px;background:#fff;border-bottom:1px solid #e8e8e8;font-size:14px}
        .breadcrumb a{color:#1677ff;text-decoration:none}
        .breadcrumb span{color:#999}
        .container{max-width:1200px;margin:24px auto;padding:0 24px}
        .section{background:#fff;border-radius:8px;padding:24px;margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.06)}
        .section h2{font-size:18px;color:#1677ff;margin-bottom:16px;padding-bottom:8px;border-bottom:2px solid #f0f0f0}
        .stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:16px}
        .stat-item{text-align:center;padding:16px;background:#f8f9ff;border-radius:6px}
        .stat-item .num{font-size:28px;font-weight:700;color:#1677ff}
        .stat-item .label{font-size:13px;color:#999;margin-top:4px}
        table{width:100%;border-collapse:collapse}
        th{background:#fafafa;padding:12px 16px;text-align:left;font-weight:600;color:#666;border-bottom:1px solid #e8e8e8;font-size:14px}
        td{padding:12px 16px;border-bottom:1px solid #f5f5f5;font-size:14px}
        tr:hover{background:#fafafa}
        .tag{display:inline-block;padding:2px 10px;border-radius:12px;font-size:12px}
        .tag-red{background:#fff1f0;color:#cf1322}
        .tag-orange{background:#fff7e6;color:#d46b08}
        .tag-blue{background:#e6f7ff;color:#096dd9}
        .alert{background:#fff7e6;border-left:4px solid #fa8c16;padding:16px;border-radius:4px;margin:16px 0}
        .alert-red{background:#fff1f0;border-left-color:#f5222d}
        .alert-green{background:#f6ffed;border-left-color:#52c41a}
        .footer{text-align:center;padding:24px;color:#999;font-size:13px}
    </style>
</head>
<body>
    <div class="header"><h1><?php echo htmlspecialchars($dept); ?> · AI审计报告</h1><p>智能审计时间：<?php echo $audit['created_at']; ?> · 分析范围：<?php echo $dateRange; ?></p></div>
    <div class="breadcrumb"><a href="/">首页</a> &gt; <span><?php echo htmlspecialchars($dept); ?> 审计报告</span></div>
    <div class="container">
        <div class="section">
            <h2>🤖 DeepSeek 智能审计结论</h2>
            <div class="alert-green"><?php echo nl2br(htmlspecialchars($deepseek_summary)); ?></div>
        </div>
        <div class="section">
            <h2>基础数据概览</h2>
            <div class="stats-grid">
                <div class="stat-item"><div class="num"><?php echo $total; ?></div><div class="label">分析日报总数</div></div>
                <div class="stat-item"><div class="num"><?php echo $userCount; ?></div><div class="label">覆盖成员数</div></div>
                <div class="stat-item"><div class="num"><?php echo $uniqueDates; ?></div><div class="label">有效天数</div></div>
                <div class="stat-item"><div class="num"><?php echo $activeDays; ?></div><div class="label">人均活跃度</div></div>
            </div>
        </div>
        <?php echo $alerts; ?>
    </div>
    <div class="footer">审计报告 &copy; 2026 · 基于企业微信日报及 DeepSeek AI 自动生成</div>
</body>
</html>
    <?php
}
?>