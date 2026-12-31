<?php
/**
 * modules/kpi/install/upgrade.php — พาฐานเดิมมาถึงสคีมาของโมดูล kpi
 *
 * install/upgrade_core.php เรียกไฟล์นี้ให้เอง ตัวแปรที่ใช้ได้ : $db, $db_config,
 * $prefix, $content, $config
 *
 * นิยามตารางอยู่ที่ modules/kpi/install/database.sql ที่เดียว —
 * ensureTable() อ่านจากไฟล์นั้น จึงไม่มี CREATE TABLE ซ้ำในไฟล์นี้
 * ทุกเงื่อนไขถามว่า "ต้องแก้ไหม" (idempotent รันซ้ำได้)
 */
if (!defined('ROOT_PATH')) {
    exit;
}

foreach (['kpi_cycle', 'kpi_unit', 'kpi_group', 'kpi_member', 'kpi_measure', 'kpi_item', 'kpi_period', 'kpi_file', 'kpi_action', 'kpi_delegate', 'kpi_history', 'kpi_competency', 'kpi_rater', 'kpi_rating', 'kpi_score', 'kpi_appeal', 'kpi_notice'] as $_name) {
    $_table = $prefix.'_'.$_name;
    if (ensureTable($db, $prefix, $_table)) {
        $content[] = '<li class="correct">kpi: สร้างตาราง '.$_name.'</li>';
    }
    if (convertToInnoDB($db, $_table)) {
        $content[] = '<li class="correct">'.$_name.': แปลงเป็น InnoDB</li>';
    }
    if (convertToUtf8mb4($db, $_table)) {
        $content[] = '<li class="correct">'.$_name.': แปลงเป็น utf8mb4</li>';
    }
}
