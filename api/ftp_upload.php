<?php
/**
 * FTP 上传工具
 * 用于将本地文件上传到FTP服务器
 */
function uploadToFtp($localFile, $remoteFile) {
    $ftp_server = '47.110.161.249';
    $ftp_user = 'salelog';
    $ftp_pass = 'M4CzSGT4BByS';
    $conn_id = ftp_connect($ftp_server);
    if (!$conn_id) {
        echo "无法连接FTP服务器\n";
        return false;
    }
    $login_result = ftp_login($conn_id, $ftp_user, $ftp_pass);
    if (!$login_result) {
        echo "FTP登录失败\n";
        ftp_close($conn_id);
        return false;
    }
    ftp_pasv($conn_id, true);
    $upload = ftp_put($conn_id, $remoteFile, $localFile, FTP_BINARY);
    if ($upload) {
        echo "上传成功: $localFile -> $remoteFile\n";
    } else {
        echo "上传失败: $localFile\n";
    }
    ftp_close($conn_id);
    return $upload;
}
