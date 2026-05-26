<?php
/**
 * 企业微信 API 封装
 */
class WeChatAPI {
    private $accessToken = null;
    private $tokenFile;

    public function __construct() {
        $this->tokenFile = sys_get_temp_dir() . '/wecom_token_' . md5(WECOM_CORPID);
    }

    /**
     * 获取 access_token（带文件缓存）
     */
    public function getToken() {
        if ($this->accessToken) return $this->accessToken;

        // 尝试从文件缓存读取
        if (file_exists($this->tokenFile)) {
            $data = json_decode(file_get_contents($this->tokenFile), true);
            if ($data && $data['expires_at'] > time() + 300) {
                return $this->accessToken = $data['token'];
            }
        }

        // 重新获取
        $url = WECOM_API_BASE . '/gettoken?corpid=' . WECOM_CORPID . '&corpsecret=' . WECOM_CORPSECRET;
        $res = $this->httpGet($url);
        if ($res['errcode'] !== 0) {
            throw new \RuntimeException("获取Token失败: {$res['errmsg']}");
        }

        $this->accessToken = $res['access_token'];
        file_put_contents($this->tokenFile, json_encode([
            'token'      => $res['access_token'],
            'expires_at' => time() + $res['expires_in'],
        ]));
        return $this->accessToken;
    }

    /**
     * 拉取汇报记录列表（游标分页）
     */
    public function getRecordList($templateId, $startTime, $endTime, $cursor = 0, $limit = 100) {
        $url = WECOM_API_BASE . '/oa/journal/get_record_list?access_token=' . $this->getToken();
        $body = [
            'starttime' => $startTime,
            'endtime'   => $endTime,
            'cursor'    => $cursor,
            'limit'     => min($limit, 100),
            'filters'   => [
                ['key' => 'template_id', 'value' => $templateId],
            ],
        ];
        return $this->httpPost($url, $body);
    }

    /**
     * 获取汇报详情
     */
    public function getRecordDetail($journalUuid) {
        $url = WECOM_API_BASE . '/oa/journal/get_record_detail?access_token=' . $this->getToken();
        $body = ['journaluuid' => $journalUuid];
        return $this->httpPost($url, $body);
    }

    /**
     * 拉取全部汇报记录（自动翻页）
     */
    public function getAllRecords($templateId, $startTime, $endTime) {
        $allUuids = [];
        $cursor = 0;
        $page = 0;

        do {
            $res = $this->getRecordList($templateId, $startTime, $endTime, $cursor, 100);
            if ($res['errcode'] !== 0) {
                throw new \RuntimeException("拉取汇报列表失败: {$res['errmsg']}");
            }

            $allUuids = array_merge($allUuids, $res['journaluuid_list'] ?? []);
            $cursor = $res['next_cursor'] ?? 0;
            $endFlag = ($res['endflag'] ?? 0) == 1;
            $page++;

            // 安全上限：最多100页
            if ($page > 100) break;
        } while (!$endFlag && $cursor > 0);

        return $allUuids;
    }

    public function httpGet($url) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => false,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
        return json_decode($body, true);
    }

    /**
     * 按日期范围拉取日报并入库
     * @return array ['status'=>'ok/error', 'new_records'=>int, 'total_records'=>int, 'message'=>string]
     */
    public function fetchReportsByDateRange($templateId, $startDate, $endDate, $department) {
        require_once __DIR__ . '/db.php';

        $startTime = strtotime($startDate . ' 00:00:00');
        $endTime   = strtotime($endDate . ' 23:59:59');
        $pdo = DB::getPDO();

        // 1. 获取所有 UUID
        $uuids = $this->getAllRecords($templateId, $startTime, $endTime);
        $total = count($uuids);

        if ($total === 0) {
            return ['status' => 'ok', 'new_records' => 0, 'total_records' => 0, 'message' => '无新日报'];
        }

        // 2. 逐条拉取详情并入库
        $newCount = 0;
        foreach ($uuids as $i => $uuid) {
            try {
                $detail = $this->getRecordDetail($uuid);
                if (!isset($detail['errcode']) || $detail['errcode'] !== 0) {
                    continue;
                }

                $info = $detail['info'] ?? [];
                $submitter = $info['submitter'] ?? [];
                $creatorUid  = $submitter['userid'] ?? '';
                $creatorName = $submitter['name'] ?? $creatorUid;
                $reportTime  = $info['report_time'] ?? 0;
                $reportDate  = $reportTime ? date('Y-m-d', $reportTime) : $startDate;
                $createTime  = $reportTime ? date('Y-m-d H:i:s', $reportTime) : '';

                // 提取内容
                $contents = $info['apply_data']['contents'] ?? [];
                $textParts = [];
                foreach ($contents as $item) {
                    $title = $item['title'][0]['text'] ?? '';
                    $value = $item['value']['text'] ?? '';
                    if ($value !== '') {
                        // 清理 HTML
                        $clean = strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $value));
                        $textParts[] = ($title !== '' ? $title . '：' : '') . $clean;
                    }
                }
                $contentText = implode("\n\n", $textParts);
                $contentJson = json_encode($contents, JSON_UNESCAPED_UNICODE);

                // 3. 入库（journal_uuid 去重）
                $stmt = $pdo->prepare("
                    INSERT INTO reports 
                        (journal_uuid, template_id, department, creator_name, creator_uid, 
                         create_time, report_date, content_text, content_json, raw_json)
                    VALUES 
                        (:uuid, :tid, :dept, :cname, :cuid, 
                         :ctime, :rdate, :ctext, :cjson, :raw)
                    ON DUPLICATE KEY UPDATE
                        content_text = VALUES(content_text),
                        content_json = VALUES(content_json),
                        raw_json     = VALUES(raw_json),
                        is_new       = 0
                ");
                $stmt->execute([
                    ':uuid'  => $uuid,
                    ':tid'   => $templateId,
                    ':dept'  => $department,
                    ':cname' => $creatorName,
                    ':cuid'  => $creatorUid,
                    ':ctime' => $createTime,
                    ':rdate' => $reportDate,
                    ':ctext' => $contentText,
                    ':cjson' => $contentJson,
                    ':raw'   => json_encode($detail, JSON_UNESCAPED_UNICODE)
                ]);

                if ($stmt->rowCount() === 1) {
                    $newCount++;
                }

                // 限流保护
                if ($i % 10 === 9) {
                    usleep(300000);
                }
            } catch (Exception $e) {
                // 单条失败不中断
                continue;
            }
        }

        return [
            'status'        => 'ok',
            'new_records'   => $newCount,
            'total_records' => $total,
            'message'       => "成功: 新增 {$newCount} / 总计 {$total}"
        ];
    }

    private function httpPost($url, $data) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($data, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
        return json_decode($body, true);
    }
}