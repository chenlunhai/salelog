<?php
define("WECOM_CORPID",     "ww01047b5cc0138bb7");
define("WECOM_CORPSECRET", "QjARQ3roOlDJEkzQARPiLHnGIVTujKbmWBhD2FIQWU4");
define("WECOM_API_BASE",   "https://qyapi.weixin.qq.com/cgi-bin");

define("DB_HOST", "47.110.161.249");
define("DB_USER", "car");
define("DB_PASS", "bd5AwkHKzLSKZBwe");
define("DB_NAME", "car");
define("DB_PORT", 3306);

define("TEMPLATE_NORTH",    "3WN6rSMTEmsSaGMst4fdamXFJjUR7nwCE6GaExKi");
define("TEMPLATE_FASTFOOD", "3WMWPcyG36AgQMMJPBSuv7NMGjV9J3GwHVjJ1gsJ");
define("TEMPLATE_SOUTH",    "3WMWPXdqaikHUU692tRGwd3CBh7RKKWPNKpkurU5");

define("HTML_ROOT", dirname(__DIR__));
define("HTML_NORTH_DIR",    HTML_ROOT . "/北方事业部");
define("HTML_FASTFOOD_DIR", HTML_ROOT . "/快餐事业部");
define("HTML_SOUTH_DIR",    HTML_ROOT . "/南方事业部");
define("HTML_AUDIT_DIR",    HTML_ROOT . "/audit_reports");

$DEPT_MAP = array(
    TEMPLATE_NORTH    => array("name" => "北方事业部", "dir" => "北方事业部"),
    TEMPLATE_FASTFOOD => array("name" => "快餐事业部", "dir" => "快餐事业部"),
    TEMPLATE_SOUTH    => array("name" => "南方事业部", "dir" => "南方事业部"),
);
