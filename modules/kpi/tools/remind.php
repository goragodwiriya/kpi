<?php
/**
 * modules/kpi/tools/remind.php — เตือนงาน KPI ที่ค้าง (คนละไม่เกินวันละครั้ง)
 *
 * ตั้ง cron วันละครั้งตอนเช้า เช่น   0 8 * * 1-5  php /path/to/site/modules/kpi/tools/remind.php https://example.com/
 *
 * อาร์กิวเมนต์ = ที่อยู่เว็บ ใช้ทำลิงก์ในข้อความ (ไม่ใส่ = ค่า web_url ในหน้าตั้งค่าทั่วไป)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__, 3).'/';
$settings = is_file($root.'settings/config.php') ? include $root.'settings/config.php' : [];
$url = isset($argv[1]) ? $argv[1] : (string) ($settings['web_url'] ?? '');
$parts = parse_url($url);
if (empty($parts['host'])) {
    fwrite(STDERR, "ใช้: php modules/kpi/tools/remind.php https://example.com/\n");
    exit(1);
}
$_SERVER['HTTP_HOST'] = $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
$_SERVER['HTTPS'] = ($parts['scheme'] ?? '') === 'https' ? 'on' : 'off';
$_SERVER['SCRIPT_NAME'] = rtrim($parts['path'] ?? '', '/').'/api.php';
$_SERVER['REQUEST_URI'] = $_SERVER['SCRIPT_NAME'];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
chdir($root);
include $root.'load.php';
Kotchasan::createWebApplication('Gcms\Config');
echo date('Y-m-d H:i:s').' เตือนแล้ว '.\Kpi\Reminder\Model::run()." คน\n";
