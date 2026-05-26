<?php
/**
 * Deepseek API 审计工具
 * 用于调用 deepseek 审计日报内容
 */
class DeepseekAuditor {
    private $apiKey;
    private $apiUrl;

    public function __construct($apiKey, $apiUrl) {
        $this->apiKey = $apiKey;
        $this->apiUrl = $apiUrl;
    }

    /**
     * 调用 deepseek API 审计文本内容
     * @param string $content 需要审计的文本
     * @param string $prompt  审计指令（如：请分析日报内容是否存在异常）
     * @return string deepseek 返回的审计结果
     */
    public function audit($content, $prompt = '请分析以下日报内容是否存在异常，并给出简要说明：') {
        $data = [
            'model' => 'deepseek-chat',
            'messages' => [
                ['role' => 'system', 'content' => $prompt],
                ['role' => 'user', 'content' => $content]
            ]
        ];
        $ch = curl_init($this->apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data, JSON_UNESCAPED_UNICODE));
        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            curl_close($ch);
            return '请求失败: ' . curl_error($ch);
        }
        curl_close($ch);
        $result = json_decode($response, true);
        if (isset($result['choices'][0]['message']['content'])) {
            return $result['choices'][0]['message']['content'];
        }
        return 'API返回异常: ' . $response;
    }
}
