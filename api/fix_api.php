<?php
// Fix wechat_api.php: make httpGet public for external use
$file = __DIR__ . '/wechat_api.php';
$code = file_get_contents($file);
$code = str_replace('private function httpGet', 'public function httpGet', $code);
file_put_contents($file, $code);
echo "wechat_api.php updated";
