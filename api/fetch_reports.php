<?php
/**
 * 从企业微信拉取日报数据并存入数据库
 * 用法: php fetch_reports.php [--date=YYYY-MM-DD] [--template=all|north|fastfood|south]
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/wechat_api.php';

// 解析参数
$opts = getopt('', ['date::', 'template::']);
$fetchDate = $opts['date'] ?? date('Y-m-d', strtotime('-1 day'));
$template = $opts['template'] ?? 'all';

$tsStart = strtotime($fetchDate . ' 00:00:00');
$tsEnd   = strtotime($fetchDate . ' 23:59:59');

$templates = [
    'north'    => TEMPLATE_NORTH,
    'fastfood' => TEMPLATE_FASTFOOD,
    'south'    => TEMPLATE_SOUTH,
];
if ($template !== 'all') {
    if (!isset($templates[$template])) {
        die("无效模板: $template，可选: north/fastfood/south/all\n");
    }
    $templates = [$template => $templates[$template]];
}

DB::initTables();
$api = new WeChatAPI();

echo "===== 日报拉取: {$fetchDate} =====\n";

foreach ($templates as $key => $tid) {
    echo "\n--- 拉取: {$key} (template_id: {$tid}) ---\n";

    if (strpos($tid, 'PLACEHOLDER') === 0) {
        echo "  [跳过] 模板ID未配置，请在企业微信管理后台获取\n";
        continue;
    }

    try {
        // 1. 获取所有 journaluuid
        $uuids = $api->getAllRecords($tid, $tsStart, $tsEnd);
        echo "  获取到 " . count($uuids) . " 条汇报记录UUID\n";

        global $DEPT_MAP;
        $deptMap = $DEPT_MAP;
        $deptName = $deptMap[$tid]['name'] ?? $key;
        $newCount = 0;

        // 2. 逐条拉取详情并入库
        foreach ($uuids as $uuid) {
            // 跳过已存在的记录
            $pdo = DB::getPDO();
            $stmt = $pdo->prepare('SELECT id FROM reports WHERE journal_uuid = ?');
            $stmt->execute([$uuid]);
            if ($stmt->fetch()) {
                continue;
            }

            try {
                $detail = $api->getRecordDetail($uuid);

                if ($detail['errcode'] !== 0) {
                    echo "  [警告] 获取详情失败({$uuid}): {$detail['errmsg']}\n";
                    continue;
                }

                $info = $detail['info'] ?? [];
                $creatorName = $info['submitter_info']['name'] ?? '';
                $creatorUid  = $info['submitter_info']['userid'] ?? '';
                $creatorDept = $info['submitter_info']['department'] ?? '';
                $createTime  = date('Y-m-d H:i:s', $info['create_time'] ?? time());
                $reportDate  = date('Y-m-d', $info['create_time'] ?? time());

                // 提取文本内容
                $textParts = [];
                $items = $info['item_list'] ?? [];
                foreach ($items as $item) {
                    if (isset($item['content'])) {
                        $content = is_array($item['content'])
                            ? json_encode($item['content'], JSON_UNESCAPED_UNICODE)
                            : (string)$item['content'];
                    } elseif (isset($item['value'])) {
                        $content = is_array($item['value'])
                            ? json_encode($item['value'], JSON_UNESCAPED_UNICODE)
                            : (string)$item['value'];
                    } else {
                        $content = json_encode($item, JSON_UNESCAPED_UNICODE);
                    }
                    $title = $item['title'] ?? '';
                    $textParts[] = $title ? "{$title}: {$content}" : $content;
                }
                $contentText = implode("\n", $textParts);

                $stmt = $pdo->prepare("INSERT INTO reports
                    (journal_uuid, template_id, department, creator_name, creator_uid,
                     dept_name, create_time, report_date, content_text, content_json, raw_json)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([
                    $uuid,
                    $tid,
                    $deptName,
                    $creatorName,
                    $creatorUid,
                    $creatorDept,
                    $createTime,
                    $reportDate,
                    $contentText,
                    json_encode($items, JSON_UNESCAPED_UNICODE),
                    json_encode($detail, JSON_UNESCAPED_UNICODE),
                ]);
                $newCount++;

            } catch (\Exception $e) {
                echo "  [错误] {$uuid}: {$e->getMessage()}\n";
            }

            // API 限速：每秒不超过5次
            usleep(200000);
        }

        // 记录拉取日志
        $stmt = $pdo->prepare("INSERT INTO fetch_log (template_id, fetch_date, records_new, records_total, status, message)
            VALUES (?, ?, ?, ?, 'ok', '')");
        $stmt->execute([$tid, $fetchDate, $newCount, count($uuids)]);

        echo "  新增入库: {$newCount} 条\n";

    } catch (\Exception $e) {
        echo "  [失败] {$e->getMessage()}\n";

        try {
            $pdo = DB::getPDO();
            $stmt = $pdo->prepare("INSERT INTO fetch_log (template_id, fetch_date, records_new, records_total, status, message)
                VALUES (?, ?, 0, 0, 'error', ?)");
            $stmt->execute([$tid, $fetchDate, $e->getMessage()]);
        } catch (\Exception $ignored) {}
    }
}

echo "\n===== 拉取完成 =====";