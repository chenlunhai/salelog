<?php
/**
 * 日报系统管理面板（已集成 fa_admin 昵称映射）
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

DB::initTables();
$pdo = DB::getPDO();

// 构建 userid -> nickname 映射
$stmt = $pdo->query("SELECT wechat_work_userid, nickname FROM fa_admin WHERE wechat_work_userid IS NOT NULL AND wechat_work_userid != ''");
$nameMap = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $nameMap[$row['wechat_work_userid']] = $row['nickname'];
}

// 获取最近日报
$stmt = $pdo->query("
    SELECT r.creator_uid, r.creator_name, r.department, r.report_date, 
           LEFT(r.content_text, 100) as content_preview
    FROM reports r
    ORDER BY r.report_date DESC, r.create_time DESC
    LIMIT 50
");
$reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 统计数据
$totalStmt = $pdo->query("SELECT COUNT(*) as cnt FROM reports");
$total = $totalStmt->fetchColumn();

$memberStmt = $pdo->query("SELECT COUNT(DISTINCT creator_uid) as cnt FROM reports");
$members = $memberStmt->fetchColumn();

$todayStmt = $pdo->query("SELECT COUNT(*) as cnt FROM reports WHERE report_date = CURDATE()");
$today = $todayStmt->fetchColumn();

$deptStmt = $pdo->query("SELECT COUNT(DISTINCT department) as cnt FROM reports");
$depts = $deptStmt->fetchColumn();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>日报系统管理面板</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: "Microsoft YaHei", "PingFang SC", sans-serif; background: #f5f7fa; color: #333; line-height: 1.6; }
        .header { background: linear-gradient(135deg, #1677ff, #0958d9); color: #fff; padding: 24px 32px; text-align: center; }
        .header h1 { font-size: 24px; margin-bottom: 4px; }
        .header p { font-size: 14px; opacity: 0.9; }
        .stats { display: flex; gap: 16px; padding: 24px 32px; flex-wrap: wrap; }
        .stat-box { background: #fff; border-radius: 8px; padding: 20px; text-align: center; min-width: 160px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); flex: 1; }
        .stat-box .num { font-size: 28px; font-weight: 700; color: #1677ff; }
        .stat-box .label { font-size: 13px; color: #999; margin-top: 4px; }
        .container { max-width: 1200px; margin: 0 auto 32px; padding: 0 32px; }
        .recent-title { font-size: 18px; margin: 24px 0 12px; color: #1677ff; }
        table { width: 100%; background: #fff; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.06); border-collapse: collapse; }
        th { background: #fafafa; padding: 16px; text-align: left; font-weight: 600; color: #666; border-bottom: 1px solid #e8e8e8; }
        td { padding: 16px; border-bottom: 1px solid #f0f0f0; }
        tr:hover { background: #fafafa; }
        .name-cell { font-weight: 500; color: #1677ff; }
        .dept-cell { color: #666; font-size: 13px; }
        .date-cell { color: #999; font-size: 13px; white-space: nowrap; }
        .preview-cell { color: #666; font-size: 14px; max-width: 400px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .actions { margin-top: 24px; display: flex; gap: 12px; }
        .btn { background: #1677ff; color: #fff; border: none; border-radius: 6px; padding: 10px 20px; text-decoration: none; font-size: 14px; cursor: pointer; transition: background .2s; }
        .btn:hover { background: #0958d9; }
        .btn-secondary { background: #f0f0f0; color: #666; }
        .btn-secondary:hover { background: #e0e0e0; }
        .footer { text-align: center; padding: 24px; color: #999; font-size: 13px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>日报系统管理面板</h1>
        <p>数据来源: 企业微信汇报API · 网站: salelog.congchu.com</p>
    </div>
    
    <div class="stats">
        <div class="stat-box">
            <div class="num"><?php echo $total; ?></div>
            <div class="label">日报总数</div>
        </div>
        <div class="stat-box">
            <div class="num"><?php echo $members; ?></div>
            <div class="label">成员数</div>
        </div>
        <div class="stat-box">
            <div class="num"><?php echo $today; ?></div>
            <div class="label">今日新增</div>
        </div>
        <div class="stat-box">
            <div class="num"><?php echo $depts; ?></div>
            <div class="label">事业部</div>
        </div>
    </div>
    
    <div class="container">
        <div class="actions">
            <a href="/index.html" class="btn">查看网站</a>
            <a href="/api/generate_html.php" class="btn">重新生成报告</a>
            <a href="/api/batch_all.php?start=<?php echo date('Y-m-d', strtotime('-7 days')); ?>&end=<?php echo date('Y-m-d', strtotime('-1 day')); ?>" class="btn btn-secondary">拉取最近7天</a>
        </div>
        
        <h2 class="recent-title">最近日报</h2>
        <table>
            <thead>
                <tr>
                    <th>姓名</th>
                    <th>部门</th>
                    <th>日期</th>
                    <th>内容摘要</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reports as $r): ?>
                <?php 
                    $uid = $r['creator_uid'];
                    $displayName = isset($nameMap[$uid]) ? $nameMap[$uid] : $r['creator_name'];
                ?>
                <tr>
                    <td class="name-cell"><?php echo htmlspecialchars($displayName); ?></td>
                    <td class="dept-cell"><?php echo htmlspecialchars($r['department']); ?></td>
                    <td class="date-cell"><?php echo htmlspecialchars($r['report_date']); ?></td>
                    <td class="preview-cell"><?php echo htmlspecialchars($r['content_preview']); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
    </div>
    
    <div class="footer">
        日报系统 &copy; 2026 · 自动同步企业微信汇报数据
    </div>
</body>
</html>
