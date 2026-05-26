<?php
require_once __DIR__ . '/config.php';
$deepseek_key = getenv('DEEPSEEK_API_KEY') ?: 'sk-92ee2da2f01a4c35b056142d2bfe228f';
$deepseek_url = getenv('DEEPSEEK_API_URL') ?: 'https://api.deepseek.com/v1/chat/completions';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/deepseek_audit.php';
DB::initTables();
$pdo = DB::getPDO();

function generateAudit($deptName) {
    global $pdo;
    global $deepseek_key, $deepseek_url;
    if ($deptName === '全站总计') {
        $stmt = $pdo->prepare("SELECT * FROM reports ORDER BY report_date DESC, creator_name");
        $stmt->execute();
    } else {
        $stmt = $pdo->prepare("SELECT * FROM reports WHERE department = ? ORDER BY report_date DESC, creator_name");
        $stmt->execute([$deptName]);
    }
    $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($reports)) { echo "No reports for {$deptName}\n"; return; }
    
    $total = count($reports);
    $users = [];
    $wordCounts = [];
    $dates = [];
    
    $allContent = [];
    foreach ($reports as $r) {
        $uid = $r['creator_uid'];
        $name = $r['creator_name'];
        if (!isset($users[$uid])) { $users[$uid] = array('name' => $name, 'count' => 0); }
        $users[$uid]['count']++;

        $text = $r['content_text'] . '';
        $date = $r['report_date'] . '';
        if ($date) $dates[] = $date;
        $allContent[] = $text;

        $keywords = array('腰花', '新品', '试菜', '牛肉', '扣肉', '扇子骨', '库存', '客情', '拼多多', '快驴', '投诉', '退换', '质量', '擂饭', '蒸宫主');
        foreach ($keywords as $kw) {
            if (stripos($text, $kw) !== false) {
                $wordCounts[$kw] = (isset($wordCounts[$kw]) ? $wordCounts[$kw] : 0) + 1;
            }
        }
    }
    
    $userCount = count($users);
    $activeDays = round($total / max($userCount, 1), 1);
    $dateRange = (count($dates) > 0) ? (min($dates) . ' ~ ' . max($dates)) : '';
    
    // 调用deepseek审计
    $deepseek_summary = '';
    $auditor = new DeepseekAuditor($deepseek_key, $deepseek_url);
    $joinedContent = implode("\n\n", array_slice($allContent, 0, 100)); // 限制内容长度，防止超长
    $deepseek_summary = $auditor->audit($joinedContent, '请对以下日报内容进行合规性、异常、风险等自动审计，并给出简明结论：');

    $alerts = '';
    if (isset($wordCounts['腰花']) && $wordCounts['腰花'] > 0) {
        $alerts .= '<div class="alert alert-red"><strong>关键发现：</strong>腰花品质问题：共 ' . $wordCounts['腰花'] . ' 次提及，需重点关注产品质量与退换货流程</div>'."\n";
    }
    if (isset($wordCounts['拼多多']) && $wordCounts['拼多多'] > 0) {
        $alerts .= '<div class="alert"><strong>关键发现：</strong>拼多多低价冲击：共 ' . $wordCounts['拼多多'] . ' 次提及，低价平台对线下渠道造成压力</div>'."\n";
    }
    if (isset($wordCounts['快驴']) && $wordCounts['快驴'] > 0) {
        $alerts .= '<div class="alert"><strong>关键发现：</strong>快驴平台冲击：共 ' . $wordCounts['快驴'] . ' 次提及，平台补贴抢占市场份额</div>'."\n";
    }
    
    arsort($wordCounts);
    $topWords = array_slice($wordCounts, 0, 8, true);
    
    uasort($users, function($a, $b) { return $b['count'] - $a['count']; });
    $topUsers = array_slice($users, 0, 15);
    
    $uniqueDates = count(array_unique($dates));
    
    ob_start();
?>
        <div class="section">
            <h2>AI智能审计结论</h2>
            <div class="alert-green"><?php echo nl2br(htmlspecialchars($deepseek_summary)); ?></div>
        </div>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title><?php echo $deptName; ?> · 审计报告</title>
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
        .tag-green{background:#f6ffed;color:#389e0d}
        .alert{background:#fff7e6;border-left:4px solid #fa8c16;padding:16px;border-radius:4px;margin:16px 0}
        .alert-red{background:#fff1f0;border-left-color:#f5222d}
        .alert-green{background:#f6ffed;border-left-color:#52c41a}
        .footer{text-align:center;padding:24px;color:#999;font-size:13px}
        a{color:#1677ff;text-decoration:none}
    </style>
</head>
<body>
    <div class="header"><h1><?php echo $deptName; ?> · 审计报告</h1><p>日报数据分析 · <?php echo $dateRange; ?></p></div>
    <div class="breadcrumb"><a href="/audit_reports/">审计报告总览</a> &gt; <span><?php echo $deptName; ?></span></div>
    <div class="container">
        <div class="section">
            <h2>概览</h2>
            <div class="stats-grid">
                <div class="stat-item"><div class="num"><?php echo $total; ?></div><div class="label">日报总数</div></div>
                <div class="stat-item"><div class="num"><?php echo $userCount; ?></div><div class="label">成员数</div></div>
                <div class="stat-item"><div class="num"><?php echo $uniqueDates; ?></div><div class="label">有效日期</div></div>
                <div class="stat-item"><div class="num"><?php echo $activeDays; ?></div><div class="label">人均活跃天数</div></div>
            </div>
        </div>
        <?php echo $alerts; ?>
        <div class="section">
            <h2>关键词分析（Top 8）</h2>
            <table>
                <thead><tr><th>类别</th><th>关键词</th><th>提及次数</th><th>占比</th></tr></thead>
                <tbody>
<?php foreach ($topWords as $word => $cnt): 
    $pct = round($cnt / $total * 100, 1);
    $cls = $pct > 25 ? 'tag-red' : ($pct > 10 ? 'tag-orange' : 'tag-blue');
?>
                    <tr><td>产品推广</td><td><span class="tag <?php echo $cls; ?>"><?php echo $word; ?></span></td><td><?php echo $cnt; ?>次</td><td><?php echo $pct; ?>%</td></tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="section">
            <h2>活跃度排名（Top 15）</h2>
            <table>
                <thead><tr><th>排名</th><th>姓名</th><th>日报数</th><th>活跃度</th></tr></thead>
                <tbody>
<?php $rank = 1; foreach ($topUsers as $u): 
    $rate = round($u['count'] / $total * 100, 1);
?>
                    <tr><td><?php echo $rank++; ?></td><td><?php echo htmlspecialchars($u['name']); ?></td><td><?php echo $u['count']; ?></td><td><?php echo $rate; ?>%</td></tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="section">
            <h2>时间分布</h2>
            <p>数据覆盖 <?php echo $dateRange; ?>，共 <?php echo $uniqueDates; ?> 个有效日期。</p>
        </div>
    </div>
    <div class="footer">审计报告 &copy; 2026 · 基于企业微信日报自动生成</div>
</body>
</html>
<?php
    $html = ob_get_clean();
    
    $auditDir = HTML_AUDIT_DIR;
    if (!is_dir($auditDir)) mkdir($auditDir, 0755, true);
    $filePath = $auditDir . '/' . $fileName;
    file_put_contents($filePath, $html);
    echo "生成审计: " . $filePath . "\n";
    // 自动上传到FTP
    $remoteFile = basename($filePath);
    uploadToFtp($filePath, $remoteFile);
}

function generateIndex() {
    global $pdo;
    $depts = array('北方事业部', '南方事业部', '快餐事业部');
    $stats = array();
    foreach ($depts as $d) {
        $stmt = $pdo->prepare("SELECT COUNT(*) as cnt, COUNT(DISTINCT creator_uid) as users, MIN(report_date) as min_date, MAX(report_date) as max_date FROM reports WHERE department = ?");
        $stmt->execute([$d]);
        $stats[$d] = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    $totalReports = 0; $totalUsers = 0;
    foreach ($stats as $s) { $totalReports += $s['cnt']; $totalUsers += $s['users']; }
    
    ob_start();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title>审计报告总览</title>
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
        .dept-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px}
        .dept-card{background:#fff;border-radius:8px;padding:24px;text-align:center;text-decoration:none;color:inherit;box-shadow:0 2px 8px rgba(0,0,0,.06);transition:all .2s}
        .dept-card:hover{box-shadow:0 4px 16px rgba(22,119,255,.15);transform:translateY(-2px)}
        .dept-card .dname{font-size:20px;font-weight:700;color:#1677ff}
        .dept-card .dstat{font-size:14px;color:#666;margin-top:8px}
        .dept-card .ddate{font-size:12px;color:#999;margin-top:4px}
        .nav-links{display:flex;gap:16px;flex-wrap:wrap;margin-top:16px}
        .nav-link{display:inline-block;padding:10px 24px;background:#e6f7ff;color:#1677ff;border-radius:6px;text-decoration:none;font-size:14px;transition:all .2s}
        .nav-link:hover{background:#1677ff;color:#fff}
        .footer{text-align:center;padding:24px;color:#999;font-size:13px}
        a{color:#1677ff;text-decoration:none}
    </style>
</head>
<body>
    <div class="header"><h1>审计报告总览</h1><p>企业微信汇报数据综合分析</p></div>
    <div class="breadcrumb"><span>审计报告总览</span></div>
    <div class="container">
        <div class="section">
            <h2>总览</h2>
            <div class="stats-grid">
                <div class="stat-item"><div class="num"><?php echo $totalReports; ?></div><div class="label">日报总数</div></div>
                <div class="stat-item"><div class="num"><?php echo $totalUsers; ?></div><div class="label">总人数</div></div>
                <div class="stat-item"><div class="num">3</div><div class="label">事业部</div></div>
            </div>
        </div>
        <div class="section">
            <h2>各事业部审计报告</h2>
            <div class="dept-grid">
<?php foreach ($depts as $d): 
    $s = $stats[$d];
    $dateRange = $s['min_date'] ? ($s['min_date'] . ' ~ ' . $s['max_date']) : '';
?>
                <a href="<?php echo $d === '北方事业部' ? 'audit_north.html' : ($d === '南方事业部' ? 'audit_south.html' : 'audit_fastfood.html'); ?>" class="dept-card">
                    <div class="dname"><?php echo $d; ?></div>
                    <div class="dstat"><?php echo $s['users']; ?>人 · <?php echo $s['cnt']; ?>条日报</div>
                    <div class="ddate"><?php echo $dateRange; ?></div>
                </a>
<?php endforeach; ?>
            </div>
        </div>
        <div class="section">
            <h2>事业部汇总页</h2>
            <div class="nav-links">
                <a href="/北方事业部/" class="nav-link">北方事业部（58人）</a>
                <a href="/快餐事业部/" class="nav-link">快餐事业部（9人）</a>
                <a href="/南方事业部/" class="nav-link">南方事业部（13人）</a>
            </div>
        </div>
    </div>
    <div class="footer">审计报告 &copy; 2026 · 基于企业微信日报自动生成</div>
</body>
</html>
<?php
    $html = ob_get_clean();
    
    $auditDir = HTML_AUDIT_DIR;
    if (!is_dir($auditDir)) mkdir($auditDir, 0755, true);
    file_put_contents($auditDir . '/index.html', $html);
    echo "生成审计索引: " . $auditDir . "/index.html\n";
    // 自动上传到FTP
    uploadToFtp($auditDir . '/index.html', 'index.html');
}

generateAudit('北方事业部', 'audit_north.html');
generateAudit('南方事业部', 'audit_south.html');
generateAudit('快餐事业部', 'audit_fastfood.html');
generateIndex();
echo "完成\n";
