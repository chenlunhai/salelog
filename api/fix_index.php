<?php
// 修复 index.html 页面
header('Content-Type: text/html; charset=utf-8');

$depts = [
    '北方事业部' => ['count' => 58, 'reports' => 866],
    '快餐事业部' => ['count' => 9, 'reports' => 136],
    '南方事业部' => ['count' => 13, 'reports' => 203]
];

$total_people = 80;
$total_reports = 1205;

$html = <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>日报系统 - 总览</title><style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:"Microsoft YaHei","PingFang SC",sans-serif;background:#f5f7fa;color:#333;line-height:1.6}
.header{background:linear-gradient(135deg,#1677ff,#0958d9);color:#fff;padding:24px 32px;text-align:center}
.header h1{font-size:24px;margin-bottom:4px}
.breadcrumb{padding:12px 32px;background:#fff;border-bottom:1px solid #e8e8e8;font-size:14px}
.breadcrumb a{color:#1677ff;text-decoration:none}
.breadcrumb span{color:#999}
.container{max-width:1200px;margin:24px auto;padding:0 24px}
.stats{display:flex;gap:16px;margin-bottom:24px;flex-wrap:wrap}
.stat-box{background:#fff;border-radius:8px;padding:24px;text-align:center;min-width:140px;box-shadow:0 2px 8px rgba(0,0,0,0.06);flex:1}
.stat-box .num{font-size:32px;font-weight:700;color:#1677ff}
.stat-box .label{font-size:14px;color:#999;margin-top:4px}
.card,.person-grid{background:#fff;border-radius:8px;padding:24px;box-shadow:0 2px 8px rgba(0,0,0,0.06);margin-bottom:16px}
.card h2{font-size:18px;margin-bottom:16px;padding-bottom:8px;border-bottom:2px solid #1677ff}
.person-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px}
.person-card{background:#fafafa;border-radius:6px;padding:16px;transition:all .2s}
.person-card:hover{background:#e6f4ff;transform:translateY(-2px)}
.person-card a{color:#1677ff;text-decoration:none;font-size:15px;font-weight:500;display:block}
.person-card .badge{font-size:12px;color:#999;margin-top:4px}
.report-block{border:1px solid #e8e8e8;border-radius:8px;padding:16px;margin-bottom:16px}
.report-block h3{font-size:14px;color:#999;margin-bottom:8px}
.report-content{font-size:15px;line-height:1.8;white-space:pre-wrap}
.dept-list{display:flex;gap:16px;flex-wrap:wrap;margin-bottom:24px}
.dept-item{background:#fff;border-radius:8px;padding:24px;text-align:center;min-width:200px;box-shadow:0 2px 8px rgba(0,0,0,0.06);flex:1;text-decoration:none;color:inherit;transition:all .2s}
.dept-item:hover{box-shadow:0 4px 16px rgba(22,119,255,0.15);transform:translateY(-2px)}
.dept-item .dname{font-size:20px;font-weight:700;color:#1677ff}
.dept-item .dstat{font-size:13px;color:#999;margin-top:8px}
.audit-link{text-align:center;margin-bottom:16px}
.audit-link a{display:inline-block;padding:10px 24px;background:#1677ff;color:#fff;border-radius:6px;text-decoration:none;font-size:14px}
.footer{text-align:center;padding:24px;color:#999;font-size:13px}
</style></head>
<body>
<div class="header"><h1>日报系统</h1><p>企业微信汇报数据自动拉取</p></div>
<div class="container">
    <div class="stats">
        <div class="stat-box"><div class="num">{$total_people}</div><div class="label">总人数</div></div>
        <div class="stat-box"><div class="num">{$total_reports}</div><div class="label">日报总数</div></div>
        <div class="stat-box"><div class="num">3</div><div class="label">事业部</div></div>
    </div>
    <div class="card"><h2>事业部</h2><div class="dept-list">
HTML;

foreach ($depts as $name => $data) {
    $html .= <<<HTML
<a href="/{$name}/" class="dept-item"><div class="dname">{$name}</div><div class="dstat">{$data['count']}人 · {$data['reports']}条日报</div></a>
HTML;
}

$html .= <<<HTML
    </div></div>
    <div class="card"><h2>审计报告</h2>
        <div class="audit-link"><a href="/audit_reports/">查看所有事业部审计报告</a></div>
        <div class="dept-list">
            <a href="/audit_reports/北方事业部审计.html" class="dept-item"><div class="dname">北方事业部审计</div><div class="dstat">58人 · 866条日报</div></a>
            <a href="/audit_reports/快餐事业部审计.html" class="dept-item"><div class="dname">快餐事业部审计</div><div class="dstat">9人 · 136条日报</div></a>
            <a href="/audit_reports/南方事业部审计.html" class="dept-item"><div class="dname">南方事业部审计</div><div class="dstat">13人 · 203条日报</div></a>
        </div>
    </div>
</div>
<div class="footer">日报系统 &copy; 2026 · 数据来源: 企业微信汇报</div>
</body></html>
HTML;

// 写入 index.html
file_put_contents('/www/wwwroot/salelog.congchu.com/index.html', $html);

// 为每个事业部创建 index.html
foreach ($depts as $name => $data) {
    $dept_dir = "/www/wwwroot/salelog.congchu.com/{$name}/";
    if (!is_dir($dept_dir)) mkdir($dept_dir, 0755, true);
    
    // 获取人员列表
    $people_files = glob($dept_dir . "*_日报详情.html");
    $people_list = '';
    foreach ($people_files as $file) {
        $basename = basename($file);
        $person_name = str_replace('_日报详情.html', '', $basename);
        $people_list .= <<<HTML
<div class="person-card"><a href="{$basename}">{$person_name}</a></div>
HTML;
    }
    
    $dept_html = <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>{$name} - 日报系统</title><style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:"Microsoft YaHei","PingFang SC",sans-serif;background:#f5f7fa;color:#333;line-height:1.6}
.header{background:linear-gradient(135deg,#1677ff,#0958d9);color:#fff;padding:24px 32px;text-align:center}
.header h1{font-size:24px;margin-bottom:4px}
.breadcrumb{padding:12px 32px;background:#fff;border-bottom:1px solid #e8e8e8;font-size:14px}
.breadcrumb a{color:#1677ff;text-decoration:none}
.breadcrumb span{color:#999}
.container{max-width:1200px;margin:24px auto;padding:0 24px}
.stats{display:flex;gap:16px;margin-bottom:24px;flex-wrap:wrap}
.stat-box{background:#fff;border-radius:8px;padding:24px;text-align:center;min-width:140px;box-shadow:0 2px 8px rgba(0,0,0,0.06);flex:1}
.stat-box .num{font-size:32px;font-weight:700;color:#1677ff}
.stat-box .label{font-size:14px;color:#999;margin-top:4px}
.card,.person-grid{background:#fff;border-radius:8px;padding:24px;box-shadow:0 2px 8px rgba(0,0,0,0.06);margin-bottom:16px}
.card h2{font-size:18px;margin-bottom:16px;padding-bottom:8px;border-bottom:2px solid #1677ff}
.person-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px}
.person-card{background:#fafafa;border-radius:6px;padding:16px;transition:all .2s}
.person-card:hover{background:#e6f4ff;transform:translateY(-2px)}
.person-card a{color:#1677ff;text-decoration:none;font-size:15px;font-weight:500;display:block}
.person-card .badge{font-size:12px;color:#999;margin-top:4px}
.footer{text-align:center;padding:24px;color:#999;font-size:13px}
</style></head>
<body>
<div class="header"><h1>{$name}</h1><p>企业微信汇报数据</p></div>
<div class="breadcrumb"><a href="/index.html">首页</a> &gt; <span>{$name}</span></div>
<div class="container">
    <div class="stats">
        <div class="stat-box"><div class="num">{$data['count']}</div><div class="label">总人数</div></div>
        <div class="stat-box"><div class="num">{$data['reports']}</div><div class="label">日报总数</div></div>
        <div class="stat-box"><div class="dname"><a href="/audit_reports/{$name}审计.html">查看审计报告</a></div><div class="label">深度分析</div></div>
    </div>
    <div class="card"><h2>人员列表</h2><div class="person-grid">
{$people_list}
    </div></div>
</div>
<div class="footer">日报系统 &copy; 2026 · 数据来源: 企业微信汇报</div>
</body></html>
HTML;
    
    file_put_contents($dept_dir . 'index.html', $dept_html);
}

echo "修复完成！主页: <a href='/index.html'>/index.html</a><br>";
echo "审计报告: <a href='/audit_reports/'>/audit_reports/</a>";
?>