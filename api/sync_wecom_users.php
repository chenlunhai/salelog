<?php
// Fix private httpGet
$f = __DIR__ . '/wechat_api.php';
$c = file_get_contents($f);
$c = str_replace('private function httpGet', 'public function httpGet', $c);
file_put_contents($f, $c);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

// Get token
$url = 'https://qyapi.weixin.qq.com/cgi-bin/gettoken?corpid=' . WECOM_CORPID . '&corpsecret=' . WECOM_CORPSECRET;
$ch = curl_init();
curl_setopt_array($ch, [CURLOPT_URL=>$url, CURLOPT_RETURNTRANSFER=>true, CURLOPT_SSL_VERIFYPEER=>false, CURLOPT_TIMEOUT=>15]);
$r = json_decode(curl_exec($ch), true); curl_close($ch);
if ($r['errcode'] !== 0) die("token: {$r['errmsg']}\n");
$t = $r['access_token'];

// Get departments
$ch = curl_init();
curl_setopt_array($ch, [CURLOPT_URL=>"https://qyapi.weixin.qq.com/cgi-bin/department/list?access_token={$t}", CURLOPT_RETURNTRANSFER=>true, CURLOPT_SSL_VERIFYPEER=>false, CURLOPT_TIMEOUT=>15]);
$r = json_decode(curl_exec($ch), true); curl_close($ch);
if ($r['errcode'] !== 0) die("dept: {$r['errmsg']}\n");

$depts = $r['department'] ?? [];
echo "部门数: " . count($depts) . "\n";

// Pull users from every department
$all = [];
foreach ($depts as $dept) {
    $did = $dept['id'];
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => "https://qyapi.weixin.qq.com/cgi-bin/user/simplelist?access_token={$t}&department_id={$did}&fetch_child=0",
        CURLOPT_RETURNTRANSFER => true, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_TIMEOUT => 15,
    ]);
    $r = json_decode(curl_exec($ch), true);
    curl_close($ch);
    if ($r['errcode'] !== 0) continue;
    foreach ($r['userlist'] ?? [] as $u) {
        $uid = $u['userid'] ?? ''; if (!$uid || isset($all[$uid])) continue;
        $all[$uid] = ['userid' => $uid, 'name' => $u['name'] ?? ''];
    }
    usleep(150000);
}

echo "用户: " . count($all) . "\n";

// Save to wecom_users
$pdo = DB::getPDO();
$pdo->exec("CREATE TABLE IF NOT EXISTS wecom_users (
    userid VARCHAR(64) PRIMARY KEY, name VARCHAR(64) NOT NULL DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$ins = 0; $upd = 0;
foreach ($all as $uid => $d) {
    $st = $pdo->prepare("SELECT userid FROM wecom_users WHERE userid=?");
    $st->execute([$uid]);
    if ($st->fetch()) {
        $st = $pdo->prepare("UPDATE wecom_users SET name=? WHERE userid=?");
        $st->execute([$d['name'], $uid]);
        $upd++;
    } else {
        $st = $pdo->prepare("INSERT INTO wecom_users (userid,name) VALUES (?,?)");
        $st->execute([$uid, $d['name']]);
        $ins++;
    }
}
echo "新增:{$ins} 更新:{$upd}\n";

// Update reports.creator_name where it still shows userid
$st = $pdo->query("SELECT DISTINCT creator_uid, creator_name FROM reports");
$uids = $st->fetchAll(PDO::FETCH_ASSOC);
$cnt = 0;
foreach ($uids as $row) {
    $uid = $row['creator_uid'];
    $curName = $row['creator_name'];
    $st = $pdo->prepare("SELECT name FROM wecom_users WHERE userid=?");
    $st->execute([$uid]);
    $usr = $st->fetch(PDO::FETCH_ASSOC);
    if ($usr && !empty($usr['name'])) {
        $cnName = $usr['name'];
        // Only update if current name differs from cnName and is likely a userid
        if ($cnName !== $curName) {
            $st = $pdo->prepare("UPDATE reports SET creator_name=? WHERE creator_uid=?");
            $st->execute([$cnName, $uid]);
            $cnt += $st->rowCount();
        }
    }
}
echo "更新日报名称: {$cnt}条\n";

// Show final mapping
$st = $pdo->query("SELECT creator_uid, creator_name, COUNT(*) as cnt FROM reports GROUP BY creator_uid, creator_name ORDER BY cnt DESC");
echo "\n=== 最终用户映射 ===\n";
while ($row = $st->fetch()) {
    echo "  {$row['creator_uid']}  ->  {$row['creator_name']}  ({$row['cnt']}篇)\n";
}

// Mark all for regenerate
$pdo->exec("UPDATE reports SET is_new=1");
echo "\n=== 同步完成，数据已标记待重新生成 ===\n";
