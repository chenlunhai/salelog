<?php
/**
 * 强力静态 HTML 清理工具（递归清理项目中所有的 .html 文件）
 * 运行方式: php clean_html.php
 */

$root = __DIR__;
$deletedCount = 0;

echo "开始扫描并清理静态 HTML 文件...\n";

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
    RecursiveIteratorIterator::CHILD_FIRST
);

foreach ($iterator as $file) {
    if ($file->isFile() && strtolower($file->getExtension()) === 'html') {
        $path = $file->getRealPath();
        unlink($path);
        echo "已删除: " . str_replace($root, '', $path) . "\n";
        $deletedCount++;
    }
}

// 清理可能遗留的空目录
foreach ($iterator as $file) {
    if ($file->isDir()) {
        $path = $file->getRealPath();
        $files = array_diff(scandir($path), array('.', '..'));
        if (count($files) === 0) {
            rmdir($path);
            echo "已删除空目录: " . str_replace($root, '', $path) . "\n";
        }
    }
}

echo "\n清理完成！共删除了 {$deletedCount} 个静态 HTML 文件。\n";
echo "后续访问将由 index.php 和 dynamic_pages.php 动态接管。\n";