<?php
/**
 * 前端路由入口 (Nginx try_files 专用)
 * 
 * Nginx 配置（宝塔 -> 网站 -> 伪静态）：
 *   location / {
 *       try_files $uri $uri/ /index.php?$args;
 *   }
 * 
 * 所有 .html 请求和目录请求都由此文件动态处理，直接从数据库读取。
 */

require_once __DIR__ . '/api/config.php';
require_once __DIR__ . '/api/db.php';

$pdo = DB::getPDO();
$request_uri = $_SERVER['REQUEST_URI'] ?? '';
$path = parse_url($request_uri, PHP_URL_PATH);
$path = rawurldecode($path);

// ==================== 首页 ====================
if ($path === '/' || $path === '/index.html' || $path === '/index.php') {
    render_index($pdo);
    exit;
}

// ==================== 人员详情页 ====================
if (preg_match('#^/([^/]+)/([^/]+)_日报详情\.html$#u', $path, $m)) {
    render_person_detail($pdo, $m[1], $m[2]);
    exit;
}

// ==================== 审计报告页 ====================
if (preg_match('#^/audit/([^/]+)$#u', $path, $m)) {
    render_audit($pdo, $m[1]);
    exit;
}

// ==================== 部门列表页 ====================
if (preg_match('#^/([^/]+)/?$#u', $path, $m)) {
    $skip = ['audit','audit_reports','logs','api','.well-known','style.css','test.php',
             '404.html','cron_daily.php','dynamic_pages.php','index.php',
             'favicon.ico','.user.ini','.htaccess'];
    if (in_array($m[1], $skip)) {
        http_response_code(404); echo '404'; exit;
    }
    render_dept_list($pdo, $m[1]);
    exit;
}

http_response_code(404);
echo '404 Not Found';

// ==================== 渲染函数 ====================

function render_index($pdo) {
    $depts = ['北方事业部','快餐事业部','南方事业部'];
    $stats = []; $tr = 0; $tp = 0;
    foreach ($depts as $d) {
        $s = $pdo->prepare("SELECT COUNT(DISTINCT creator_name) pc, COUNT(*) rc, MIN(report_date) fd, MAX(report_date) ld FROM reports WHERE department=?");
        $s->execute([$d]); $r = $s->fetch(PDO::FETCH_ASSOC);
        $stats[$d] = $r; $tr += $r['rc']; $tp += $r['pc'];
    }
    $icons = ['北方事业部'=>['bg'=>'#1677ff','lb'=>'NORTH'],'快餐事业部'=>['bg'=>'#52c41a','lb'=>'FASTFOOD'],'南方事业部'=>['bg'=>'#fa8c16','lb'=>'SOUTH']];
    $audit = ['北方事业部'=>'north','快餐事业部'=>'fastfood','南方事业部'=>'south'];

    // ===== 总审计报告数据 =====
    $all_text = $pdo->query("SELECT content_text, department, creator_name FROM reports")->fetchAll(PDO::FETCH_ASSOC);
    
    // 全站关键词统计
    // 先清洗文本：移除结构化标签
    $strip_patterns = [
        '/^(今日执行|问题、卡点、需求|明日事项)[：:]\s*/mu',
        '/^(战略执行|汇报内容[：:]\s*(计划|结果|痛点|支持)|现场照片)[：:]\s*/mu',
        '/^[一二三四五六七八九十\d]+[\.、，,]/mu',
        '/^(计划|结果|痛点|支持)[：:]\s*/mu',
    ];
    $stop_words = ['的','了','在','是','我','有','和','就','不','人','都','一','一个','上','也','很','到','说','要','去','你','会','着','没有','看','好','自己','这','把','被','让','给','从','对','以','之','而','能','将','已','为','中','大','更','又','再','还','做','可以','觉得','比较','还是','非常','特别','然后','如果','所以','因为','但是','不过','虽然','而且','或者','并且','相关','进行','主要','通过','需要','目前','情况','问题','工作','汇报内容','暂无','战略执行','现场照片','支持','痛点','计划','结果'];
    $kw_total = []; $kw_dept = []; // 全站 + 分部门关键词
    foreach ($all_text as $row) {
        $text = $row['content_text'] ?? ''; if (empty($text)) continue;
        $text = preg_replace($strip_patterns, '', $text); // 清洗结构化标签
        $dept = $row['department'];
        $words = preg_split('/[\s,，。！？；：、\.\n\r\t]+/u', strip_tags($text));
        $seen = [];
        foreach ($words as $w) {
            $w = trim($w); if (mb_strlen($w) < 2 || mb_strlen($w) > 6) continue;
            if (in_array($w, $stop_words) || preg_match('/^\d+$/', $w) || preg_match('/^\d+[\.、，,\-]$/', $w) || preg_match('/\d{4}-\d{2}-\d{2}/', $w)) continue;
            if (!isset($kw_total[$w])) $kw_total[$w] = 0; $kw_total[$w]++;
            if (!isset($kw_dept[$dept][$w])) $kw_dept[$dept][$w] = 0; $kw_dept[$dept][$w]++;
        }
    }
    arsort($kw_total); $top_keywords = array_slice($kw_total, 0, 15, true);
    // 全站各部门对比数据
    $dept_comp = []; foreach ($depts as $dept) {
        $s2 = $pdo->prepare("SELECT COUNT(*) rc, COUNT(DISTINCT creator_name) pc, COUNT(DISTINCT report_date) dc, MIN(report_date) fd, MAX(report_date) ld FROM reports WHERE department=?");
        $s2->execute([$dept]); $r2 = $s2->fetch(PDO::FETCH_ASSOC);
        $dept_comp[$dept] = $r2;
    }
    // 全站日期范围
    $dr = $pdo->query("SELECT MIN(report_date) fd, MAX(report_date) ld FROM reports")->fetch(PDO::FETCH_ASSOC);
    $all_fd = $dr['fd']; $all_ld = $dr['ld'];
    // 全站活跃度统计
    $act = $pdo->query("SELECT creator_name, department, COUNT(*) cnt FROM reports GROUP BY creator_name, department ORDER BY cnt DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
    // 关键发现：基于关键词
    $findings = [];
    if (isset($kw_total['腰花'])) $findings[] = ['red', "「腰花」全站提及 {$kw_total['腰花']} 次，是关注度最高的产品，品质与推广是核心议题"];
    if (isset($kw_total['拜访'])) $findings[] = ['', "「拜访」全站提及 {$kw_total['拜访']} 次，日均外勤覆盖密度高"];
    if (isset($kw_total['试样']) || isset($kw_total['试菜'])) { $c = ($kw_total['试样']??0)+($kw_total['试菜']??0); $findings[] = ['', "「试样/试菜」全站提及 {$c} 次，新品推广动作频繁"]; }
    if (isset($kw_total['库存'])) $findings[] = ['orange', "「库存」全站提及 {$kw_total['库存']} 次，部分区域存在库存周转压力"];
    if (isset($kw_total['扣肉'])) $findings[] = ['', "「扣肉」全站提及 {$kw_total['扣肉']} 次，经典产品持续走量"];
    if (isset($kw_total['定制'])) $findings[] = ['orange', "「定制」全站提及 {$kw_total['定制']} 次，餐饮连锁定制需求突出"];
    // 找出南北快餐各自最热关键词
    $top_by_dept = [];
    foreach ($depts as $dept) {
        $dk = $kw_dept[$dept] ?? []; arsort($dk);
        $top3 = array_slice(array_keys($dk), 0, 3);
        $top_by_dept[$dept] = $top3;
    }
    // ========================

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
.footer{text-align:center;padding:32px;color:#bbb;font-size:13px}
/* 总审计报告 */
.audit-combined{margin-top:32px;padding-top:24px;border-top:2px solid #f0f0f0}
.comp-table{width:100%;border-collapse:collapse;margin:16px 0}
.comp-table th{background:#1677ff;color:#fff;padding:12px 16px;text-align:center;font-weight:600;font-size:14px}
.comp-table th:first-child{text-align:left}
.comp-table td{padding:12px 16px;text-align:center;border-bottom:1px solid #f0f0f0;font-size:14px}
.comp-table td:first-child{text-align:left;font-weight:600}
.comp-table tr:hover td{background:#f8f9ff}
.comp-table .rank-1{color:#cf1322;font-weight:700}
.comp-table .rank-2{color:#d46b08;font-weight:600}
.comp-table .rank-3{color:#999}
.keyword-bar{display:flex;align-items:center;margin-bottom:8px;gap:12px}
.keyword-bar .kw-name{width:100px;text-align:right;font-size:14px;font-weight:600;flex-shrink:0}
.keyword-bar .kw-count{font-size:13px;color:#1677ff;font-weight:600;min-width:60px}
.keyword-bar .kw-bar{flex:1;height:20px;border-radius:4px;background:linear-gradient(90deg,#1677ff,#69b1ff);min-width:20px}
.keyword-bar .kw-dept{font-size:12px;color:#999;min-width:100px;text-align:left}
.findings-list{list-style:none;padding:0}
.findings-list li{padding:10px 16px;margin-bottom:8px;border-radius:6px;background:#f8f9ff;border-left:4px solid #1677ff;font-size:14px}
.findings-list li.alert-red{border-left-color:#f5222d;background:#fff1f0}
.findings-list li.alert-orange{border-left-color:#fa8c16;background:#fff7e6}
</style>
</head>
<body>
<div class="top-bar"><div class="logo">企业微信日报系统</div><div class="update">数据更新至 <?php echo date('Y-m-d H:i:s'); ?></div></div>
<div class="hero">
  <h1>日报数据总览</h1>
  <p>基于企业微信汇报 · 三大事业部 · 实时数据</p>
  <div class="total-stats">
    <div class="total-stat"><div class="num"><?php echo $tp; ?></div><div class="label">销售人数</div></div>
    <div class="total-stat"><div class="num"><?php echo $tr; ?></div><div class="label">日报总数</div></div>
    <div class="total-stat"><div class="num">3</div><div class="label">事业部</div></div>
  </div>
</div>
<div class="container">
  <div class="section-title">事业部概览</div>
  <div class="dept-grid">
  <?php foreach ($stats as $dept => $s): $d=$icons[$dept]; $ed=urlencode($dept); ?>
    <div class="dept-card">
      <div class="card-top">
        <div class="card-icon" style="background:<?php echo $d['bg']; ?>"><?php echo $d['lb']; ?></div>
        <div class="card-name"><?php echo htmlspecialchars($dept); ?></div>
      </div>
      <div class="stats-row">
        <div class="stat-item"><div class="val"><?php echo $s['pc']; ?></div><div class="lbl">人数</div></div>
        <div class="stat-item"><div class="val"><?php echo $s['rc']; ?></div><div class="lbl">日报数</div></div>
        <div class="stat-item"><div class="val"><?php echo $s['fd']; ?></div><div class="lbl">最早</div></div>
        <div class="stat-item"><div class="val"><?php echo $s['ld']; ?></div><div class="lbl">最近</div></div>
      </div>
      <div class="card-actions">
        <a href="/<?php echo $ed; ?>/" class="btn btn-primary">查看人员</a>
        <a href="/audit/<?php echo $ed; ?>" class="btn btn-outline">审计报告</a>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
  <div class="section-title">审计报告</div>
  <div class="audit-grid">
  <?php foreach ($audit as $dept => $key): $ed=urlencode($dept); ?>
    <div class="audit-card">
      <div class="audit-title"><?php echo htmlspecialchars($dept); ?> 审计报告</div>
      <div class="audit-desc">深度分析日报数据，发现趋势与异常</div>
      <a href="/audit/<?php echo $ed; ?>" class="audit-link">查看报告 &rarr;</a>
    </div>
  <?php endforeach; ?>
  </div>
  <!-- 总审计报告 -->
  <div class="audit-combined">
    <div class="section-title">全站审计总览</div>
    <a href="/audit/<?php echo urlencode('全站总计'); ?>" style="display:inline-block; margin-bottom:16px; background:#1677ff; color:#fff; padding:10px 24px; border-radius:6px; text-decoration:none; font-weight:500;">🚀 查看基于 DeepSeek 的全站综合 AI 审计报告</a>
    <p style="color:#666;margin-bottom:20px">基于三大事业部 <?php echo $tr; ?> 条日报的交叉分析（<?php echo $all_fd; ?> ~ <?php echo $all_ld; ?>）</p>
    
    <div class="section" style="background:#fff;border-radius:8px;padding:24px;margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.06)">
      <h2 style="font-size:18px;color:#1677ff;margin-bottom:16px;padding-bottom:8px;border-bottom:2px solid #f0f0f0">关键发现</h2>
      <ul class="findings-list">
      <?php foreach($findings as $f): $cls = $f[0] ? 'alert-'.$f[0] : ''; ?>
        <li class="<?php echo $cls; ?>"><?php echo $f[1]; ?></li>
      <?php endforeach; ?>
      </ul>
    </div>
    
    <div class="section" style="background:#fff;border-radius:8px;padding:24px;margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.06)">
      <h2 style="font-size:18px;color:#1677ff;margin-bottom:16px;padding-bottom:8px;border-bottom:2px solid #f0f0f0">三大事业部对比</h2>
      <table class="comp-table">
        <thead><tr><th>维度</th><th>北方事业部</th><th>快餐事业部</th><th>南方事业部</th></tr></thead>
        <tbody>
          <tr><td>日报总数</td><td class="rank-1"><?php echo $dept_comp['北方事业部']['rc']; ?></td><td class="rank-3"><?php echo $dept_comp['快餐事业部']['rc']; ?></td><td class="rank-2"><?php echo $dept_comp['南方事业部']['rc']; ?></td></tr>
          <tr><td>销售人数</td><td class="rank-1"><?php echo $dept_comp['北方事业部']['pc']; ?></td><td class="rank-3"><?php echo $dept_comp['快餐事业部']['pc']; ?></td><td class="rank-2"><?php echo $dept_comp['南方事业部']['pc']; ?></td></tr>
          <tr><td>人均日报</td><td><?php echo round($dept_comp['北方事业部']['rc']/max($dept_comp['北方事业部']['pc'],1),1); ?></td><td><?php echo round($dept_comp['快餐事业部']['rc']/max($dept_comp['快餐事业部']['pc'],1),1); ?></td><td><?php echo round($dept_comp['南方事业部']['rc']/max($dept_comp['南方事业部']['pc'],1),1); ?></td></tr>
          <tr><td>覆盖天数</td><td><?php echo $dept_comp['北方事业部']['dc']; ?></td><td><?php echo $dept_comp['快餐事业部']['dc']; ?></td><td><?php echo $dept_comp['南方事业部']['dc']; ?></td></tr>
          <tr><td>最热关键词</td><td><?php echo implode('、', $top_by_dept['北方事业部']); ?></td><td><?php echo implode('、', $top_by_dept['快餐事业部']); ?></td><td><?php echo implode('、', $top_by_dept['南方事业部']); ?></td></tr>
        </tbody>
      </table>
    </div>
    
    <div class="section" style="background:#fff;border-radius:8px;padding:24px;margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.06)">
      <h2 style="font-size:18px;color:#1677ff;margin-bottom:16px;padding-bottom:8px;border-bottom:2px solid #f0f0f0">全站关键词热度（Top 15）</h2>
      <?php $max_kw = max($top_keywords); foreach($top_keywords as $kw => $cnt): $w = round($cnt/$max_kw*100,1); ?>
      <div class="keyword-bar">
        <div class="kw-name"><?php echo htmlspecialchars($kw); ?></div>
        <div class="kw-count"><?php echo $cnt; ?>次</div>
        <div class="kw-bar" style="width:<?php echo $w; ?>%"></div>
        <div class="kw-dept">
          <?php 
            $dept_rank = [];
            foreach($depts as $d) $dept_rank[$d] = $kw_dept[$d][$kw] ?? 0;
            arsort($dept_rank); $top_dept = array_keys($dept_rank)[0];
            echo $top_dept . ' ' . $dept_rank[$top_dept] . '次';
          ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    
    <div class="section" style="background:#fff;border-radius:8px;padding:24px;margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,.06)">
      <h2 style="font-size:18px;color:#1677ff;margin-bottom:16px;padding-bottom:8px;border-bottom:2px solid #f0f0f0">全站活跃度排名（Top 20）</h2>
      <table class="comp-table">
        <thead><tr><th>排名</th><th>姓名</th><th>部门</th><th>日报数</th><th>占比</th></tr></thead>
        <tbody>
        <?php $i=1; foreach($act as $a): ?>
          <tr>
            <td><?php echo $i; ?></td>
            <td><?php echo htmlspecialchars($a['creator_name']); ?></td>
            <td><?php echo htmlspecialchars($a['department']); ?></td>
            <td><?php echo $a['cnt']; ?></td>
            <td><?php echo round($a['cnt']/$tr*100,1); ?>%</td>
          </tr>
        <?php $i++; endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<div class="footer">企业微信日报系统 &copy; 2026 · 全部数据实时读取自数据库</div>
</body>
</html>
    <?php
}

function render_dept_list($pdo, $dept) {
    $s = $pdo->prepare("SELECT creator_name, COUNT(*) cnt, MIN(report_date) fd, MAX(report_date) ld FROM reports WHERE department=? GROUP BY creator_name ORDER BY cnt DESC");
    $s->execute([$dept]); $people = $s->fetchAll(PDO::FETCH_ASSOC);
    if (empty($people)) { http_response_code(404); echo '<meta charset="UTF-8"><h1>404</h1>'; exit; }
    $tp = count($people); $tr = array_sum(array_column($people,'cnt'));
    $am = ['北方事业部'=>'north','快餐事业部'=>'fastfood','南方事业部'=>'south'];
    $ak = $am[$dept] ?? '';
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
.header-dept{background:linear-gradient(135deg,#1677ff,#0958d9);color:#fff;padding:32px;text-align:center}
.header-dept h1{font-size:24px;margin-bottom:4px}
.container{max-width:1200px;margin:24px auto;padding:0 24px}
.stats{display:flex;gap:16px;margin-bottom:24px;flex-wrap:wrap}
.sb{background:#fff;border-radius:8px;padding:20px;text-align:center;min-width:120px;box-shadow:0 2px 8px rgba(0,0,0,0.06);flex:1}
.sb .num{font-size:28px;font-weight:700;color:#1677ff}
.sb .lbl{font-size:13px;color:#999;margin-top:4px}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px}
.card{background:#fff;border-radius:8px;padding:20px;box-shadow:0 2px 6px rgba(0,0,0,0.04);transition:all .2s}
.card:hover{box-shadow:0 4px 12px rgba(0,0,0,0.1);transform:translateY(-2px)}
.card a{color:#1677ff;text-decoration:none;font-size:15px;font-weight:500}
.card .meta{font-size:12px;color:#999;margin-top:6px}
.card .dr{font-size:11px;color:#bbb;margin-top:4px}
.footer{text-align:center;padding:32px;color:#bbb;font-size:13px}
</style>
</head>
<body>
<div class="top-bar"><div class="logo">企业微信日报系统</div></div>
<div class="breadcrumb"><a href="/">首页</a> &gt; <span><?php echo htmlspecialchars($dept); ?></span></div>
<div class="header-dept"><h1><?php echo htmlspecialchars($dept); ?></h1><p>企业微信汇报数据</p></div>
<div class="container">
  <div class="stats">
    <div class="sb"><div class="num"><?php echo $tp; ?></div><div class="lbl">总人数</div></div>
    <div class="sb"><div class="num"><?php echo $tr; ?></div><div class="lbl">日报总数</div></div>
    <div class="sb"><div class="num"><?php echo round($tr/max($tp,1),1); ?></div><div class="lbl">人均日报</div></div>
    <?php if($ak): ?><div class="sb"><div class="num"><a href="/audit/<?php echo urlencode($dept); ?>">查看</a></div><div class="lbl">审计报告</div></div><?php endif; ?>
  </div>
  <div class="grid">
  <?php foreach($people as $p): $en=urlencode($p['creator_name']); $ed=urlencode($dept); ?>
    <div class="card">
      <a href="/<?php echo $ed; ?>/<?php echo $en; ?>_日报详情.html"><?php echo htmlspecialchars($p['creator_name']); ?></a>
      <div class="meta"><?php echo $p['cnt']; ?> 篇日报</div>
      <div class="dr"><?php echo $p['fd']; ?> ~ <?php echo $p['ld']; ?></div>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<div class="footer">企业微信日报系统 &copy; 2026 · 数据实时读取</div>
</body>
</html>
    <?php
}

function render_person_detail($pdo, $dept, $person_name) {
    $s = $pdo->prepare("SELECT * FROM reports WHERE department=? AND creator_name=? ORDER BY report_date DESC");
    $s->execute([$dept,$person_name]); $reps = $s->fetchAll(PDO::FETCH_ASSOC);
    if (empty($reps)) { http_response_code(404); echo '<meta charset="UTF-8"><h1>404</h1><p>未找到 '.htmlspecialchars($person_name).' 的日报</p>'; exit; }
    $total = count($reps); $fd = $reps[$total-1]['report_date']; $ld = $reps[0]['report_date']; $ed = urlencode($dept);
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
.person-header{background:linear-gradient(135deg,#1677ff,#0958d9);color:#fff;padding:32px;text-align:center}
.person-header h1{font-size:24px;margin-bottom:4px}
.person-header p{opacity:0.85}
.container{max-width:900px;margin:24px auto;padding:0 24px}
.stats{display:flex;gap:16px;margin-bottom:24px;flex-wrap:wrap}
.sb{background:#fff;border-radius:8px;padding:20px;text-align:center;min-width:100px;box-shadow:0 2px 8px rgba(0,0,0,0.06);flex:1}
.sb .num{font-size:26px;font-weight:700;color:#1677ff}
.sb .lbl{font-size:12px;color:#999;margin-top:4px}
.rc{background:#fff;border-radius:10px;padding:24px;margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,0.06)}
.rc-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid #f0f0f0}
.rc-date{font-size:16px;font-weight:600;color:#1677ff}
.rc-time{font-size:13px;color:#999}
.sec{margin-bottom:16px}
.sec-title{font-size:14px;font-weight:600;color:#666;margin-bottom:8px;padding-left:8px;border-left:3px solid #1677ff}
.sec-content{font-size:14px;line-height:1.8;white-space:pre-wrap;background:#fafafa;padding:14px 16px;border-radius:8px}
.footer{text-align:center;padding:32px;color:#bbb;font-size:13px}
</style>
</head>
<body>
<div class="top-bar"><div class="logo">企业微信日报系统</div></div>
<div class="breadcrumb"><a href="/">首页</a> &gt; <a href="/<?php echo $ed; ?>/"><?php echo htmlspecialchars($dept); ?></a> &gt; <span><?php echo htmlspecialchars($person_name); ?></span></div>
<div class="person-header"><h1><?php echo htmlspecialchars($person_name); ?></h1><p><?php echo htmlspecialchars($dept); ?> · 共 <?php echo $total; ?> 条日报</p></div>
<div class="container">
  <div class="stats">
    <div class="sb"><div class="num"><?php echo $total; ?></div><div class="lbl">日报总数</div></div>
    <div class="sb"><div class="num"><?php echo $fd; ?></div><div class="lbl">最早日期</div></div>
    <div class="sb"><div class="num"><?php echo $ld; ?></div><div class="lbl">最近日期</div></div>
  </div>
  <?php foreach ($reps as $rep):
    $content_json = json_decode($rep['content_json'] ?? '[]', true);
    if (!is_array($content_json)) $content_json = [];

    $plan = ''; $result = ''; $pain = ''; $support = '';

    foreach ($content_json as $item) {
        $title = $item['title'][0]['text'] ?? '';
        $text = $item['value']['text'] ?? '';
        if ($text === '' || $text === null) continue;
        // 先把块级标签转为换行，再 strip_tags
        $text = str_replace(['<br>', '<br />', '<br/>', '</div>', '</p>', '<br  />'], "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim($text);
        if ($text === '') continue;

        if (strpos($title, '结果') !== false) {
            $result = $text;
        } elseif (strpos($title, '痛点') !== false) {
            $pain = $text;
        } elseif (strpos($title, '支持') !== false) {
            $support = $text;
        } elseif (strpos($title, '计划') !== false) {
            $plan = $text;
        } elseif (strpos($title, '需求') !== false) {
            $support = $text;
        } elseif (strpos($title, '问题') !== false) {
            $pain = $text;
        } elseif (strpos($title, '执行') !== false || strpos($title, '明日') !== false || strpos($title, '事项') !== false) {
            $plan = $text;
        }
    }
    $rd = $rep['report_date'] ?? ''; $ct = $rep['create_time'] ?? '';
  ?>
  <div class="rc">
    <div class="rc-header"><div class="rc-date"><?php echo $rd; ?></div><div class="rc-time"><?php echo $ct; ?></div></div>
    <?php if ($plan):    ?><div class="sec"><div class="sec-title">计划</div><div class="sec-content"><?php echo nl2br(htmlspecialchars($plan)); ?></div></div><?php endif; ?>
    <?php if ($result):  ?><div class="sec"><div class="sec-title">结果</div><div class="sec-content"><?php echo nl2br(htmlspecialchars($result)); ?></div></div><?php endif; ?>
    <?php if ($pain):    ?><div class="sec"><div class="sec-title">痛点</div><div class="sec-content"><?php echo nl2br(htmlspecialchars($pain)); ?></div></div><?php endif; ?>
    <?php if ($support): ?><div class="sec"><div class="sec-title">支持</div><div class="sec-content"><?php echo nl2br(htmlspecialchars($support)); ?></div></div><?php endif; ?>
    <?php if ($other):   ?><div class="sec"><div class="sec-title">其他</div><div class="sec-content"><?php echo nl2br(htmlspecialchars($other)); ?></div></div><?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>
<div class="footer">企业微信日报系统 &copy; 2026 · 数据实时读取</div>
</body>
</html>
    <?php
}

function render_audit($pdo, $dept) {
    $stmt = $pdo->prepare("SELECT * FROM daily_audits WHERE department = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$dept]);
    $audit = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$audit) {
        http_response_code(404);
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><title>审计生成中</title><style>body{font-family:sans-serif;text-align:center;padding:50px;}</style></head><body><h1>报告正在生成</h1><p>尚未生成 ' . htmlspecialchars($dept) . ' 的 AI 审计报告，请等待每日定时任务执行完毕。</p><br><a href="/">返回首页</a></body></html>';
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
        <div class="section">
            <h2>高频预警关键词（Top 8）</h2>
            <table>
                <thead><tr><th>类别</th><th>关键词</th><th>提及次数</th><th>占比</th></tr></thead>
                <tbody>
<?php foreach ($topWords as $word => $cnt): 
    $pct = $total > 0 ? round($cnt / $total * 100, 1) : 0;
    $cls = $pct > 25 ? 'tag-red' : ($pct > 10 ? 'tag-orange' : 'tag-blue');
?>
                    <tr><td>文本分析</td><td><span class="tag <?php echo $cls; ?>"><?php echo htmlspecialchars($word); ?></span></td><td><?php echo $cnt; ?>次</td><td><?php echo $pct; ?>%</td></tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="section">
            <h2>活跃度排行（Top 15）</h2>
            <table>
                <thead><tr><th>排名</th><th>姓名</th><th>日报数</th><th>活跃度</th></tr></thead>
                <tbody>
<?php $rank = 1; foreach ($topUsers as $u): 
    $rate = $total > 0 ? round($u['count'] / $total * 100, 1) : 0;
?>
                    <tr><td><?php echo $rank++; ?></td><td><?php echo htmlspecialchars($u['name']); ?></td><td><?php echo $u['count']; ?></td><td><?php echo $rate; ?>%</td></tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="footer">审计报告 &copy; 2026 · 基于企业微信日报及 DeepSeek AI 自动生成</div>
</body>
</html>
    <?php
}
?>