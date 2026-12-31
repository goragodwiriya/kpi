<?php
/**
 * install/testdb-module.php — ข้อมูลทดสอบของโมดูล kpi สำหรับ install/cli-testdb.php
 *
 * ชุดทั่วไป (F2/F4/F5/F6): ใส่รอบ หน่วยงาน คน KPI และผลตัวอย่าง เพื่อให้การนับแถว
 * ก่อน/หลังปรับรุ่นครอบตารางของโมดูลด้วย
 * ชุด F3: จำลองไซต์ adminframework ที่ยังไม่มีโมดูลนี้ ตัวปรับรุ่นต้องสร้างตารางให้ครบ
 */
if (!defined('ROOT_PATH')) {
    exit;
}

function testdbSeedModule($db, $prefix, array &$notes, $fixture = '')
{
    if ($fixture === 'f3') {
        testdbPreModuleState($db, $prefix);
        $notes[] = 'kpi: ยังไม่มีตารางของโมดูล';
        return;
    }
    $now = date('Y-m-d H:i:s');
    $db->insert($prefix.'_kpi_cycle', ['name' => 'รอบทดสอบ', 'date_from' => '2026-01-01', 'date_to' => '2026-06-30', 'status' => 1, 'grades' => '[{"name":"A","min":0,"quota":0}]', 'rater_weights' => '{"self":0,"supervisor":60,"peer":20,"subordinate":20}', 'created_at' => $now]);
    $db->insert($prefix.'_kpi_unit', ['name' => 'หน่วยงานทดสอบ', 'head_id' => 1]);
    $db->insert($prefix.'_kpi_member', ['member_id' => 1, 'unit_id' => 1, 'updated_at' => $now]);
    $db->insert($prefix.'_kpi_item', ['cycle_id' => 1, 'unit_id' => 1, 'member_id' => 1, 'name' => 'KPI ทดสอบ', 'mode' => 'up', 'target' => 100, 'weight' => 100, 'status' => 2, 'created_at' => $now, 'updated_at' => $now]);
    $db->insert($prefix.'_kpi_period', ['item_id' => 1, 'period' => 1, 'value' => 80, 'status' => 2, 'submitted_at' => $now]);
    $notes[] = 'kpi: รอบ หน่วยงาน คน KPI และผล อย่างละ 1';
}

function testdbPreModuleState($db, $prefix)
{
    $sql = file_get_contents(ROOT_PATH.'modules/kpi/install/database.sql');
    preg_match_all('/CREATE TABLE `\{prefix\}_(kpi_[a-z]+)`/', $sql, $match);
    foreach ($match[1] as $table) {
        $db->query('DROP TABLE IF EXISTS `'.$prefix.'_'.$table.'`');
    }
}
