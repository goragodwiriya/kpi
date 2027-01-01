<?php
/**
 * modules/kpi/install/sample.php — ข้อมูลตัวอย่างของโมดูล KPI สำหรับติดตั้งใหม่
 *
 * ตัวติดตั้ง (install/step4.php) และ install/cli-fresh.php เรียก kpiInstallSample()
 * เมื่อผู้ติดตั้งเลือก "ติดตั้งข้อมูลตัวอย่าง" — สร้างบริษัทตัวอย่าง 6 หน่วยงาน
 * พนักงาน 24 คน 2 รอบประเมิน (รอบปี 2569 ปิดและประกาศผลแล้ว / รอบปี 2570 เปิดอยู่)
 * เป้าหมาย KPI หน่วยงานและรายบุคคล ผลรายงวด 360 องศา และคะแนนที่ล็อกไว้ของรอบปี 2569
 *
 * บัญชีทดลองทุกคนใช้รหัสผ่านเดียวกัน KpiDemo2026 — ใช้สำหรับทดลองเท่านั้น
 * ควรลบข้อมูลตัวอย่างออกก่อนใช้งานจริง
 *
 * ข้อมูลที่คำนวณจากโมเดลของแอป (คะแนนที่ล็อก และผล 360) เก็บเป็นสำเนาไว้ใน
 * sample-score.json / sample-360.json เพื่อให้ติดตั้งได้โดยไม่ต้องบูตแอปทั้งชุด
 */
if (!defined('ROOT_PATH')) {
    exit;
}

/**
 * ใส่ข้อมูลหนึ่งแถว รองรับตารางที่มี id เป็น identity ของ SQL Server
 *
 * @param Db     $db
 * @param string $table
 * @param array  $row
 * @param bool   $identity ใส่ id เองหรือไม่ (SQL Server ต้องเปิด IDENTITY_INSERT)
 *
 * @return int|bool
 */
function kpiSampleInsert($db, $table, array $row, $identity = false)
{
    $identity = $identity && $db->driver() === 'sqlsrv';
    if ($identity) {
        $db->query('SET IDENTITY_INSERT '.$db->quote($table).' ON');
    }
    $result = $db->insert($table, $row);
    if ($identity) {
        $db->query('SET IDENTITY_INSERT '.$db->quote($table).' OFF');
    }

    return $result;
}

/**
 * ค่าที่แปรตามคีย์แบบกำหนดผลได้ (ใช้สร้างผลรายงวดให้ต่างกันเล็กน้อยแต่ซ้ำได้ทุกครั้ง)
 *
 * @param float  $base
 * @param int    $cycleId
 * @param string $key
 * @param int    $n
 *
 * @return float
 */
function kpiSampleFactor($base, $cycleId, $key, $n)
{
    $seed = crc32($key.'-'.$cycleId.'-'.$n);
    $delta = (($seed % 1000) / 1000 - 0.5) * 0.08;

    return max(0.3, $base + $delta);
}

/**
 * ติดตั้งข้อมูลตัวอย่างของโมดูล KPI
 *
 * @param Db     $db
 * @param string $prefix      คำนำหน้าตาราง (ไม่มี _ ต่อท้าย)
 * @param string $password_key คีย์ผสมรหัสผ่านของไซต์ (จาก settings/config.php)
 *
 * @return array|false จำนวนแถวที่สร้างแยกตามตาราง หรือ false ถ้าติดตั้งไม่ได้
 */
function kpiInstallSample($db, $prefix, $password_key)
{
    $tables = ['kpi_cycle', 'kpi_unit', 'kpi_member', 'kpi_item', 'kpi_period', 'kpi_rater', 'kpi_rating', 'kpi_score'];
    foreach ($tables as $name) {
        if (!$db->tableExists($prefix.'_'.$name)) {
            return false;
        }
    }
    // ต้องเป็นฐานที่ยังไม่มีข้อมูล KPI — ไม่เขียนทับข้อมูลจริง
    if (!empty($db->search($prefix.'_kpi_unit', [], 1))) {
        return false;
    }
    $scoreFile = __DIR__.'/sample-score.json';
    $surveyFile = __DIR__.'/sample-360.json';
    if (!is_file($scoreFile) || !is_file($surveyFile)) {
        return false;
    }
    $scores = json_decode((string) file_get_contents($scoreFile), true);
    $survey = json_decode((string) file_get_contents($surveyFile), true);
    if (!is_array($scores) || !is_array($survey)) {
        return false;
    }
    include_once ROOT_PATH.'Kotchasan/Password.php';
    $now = date('Y-m-d H:i:s');
    $counts = [];

    // ---------- ผู้ใช้ตัวอย่าง (id 2-25) ----------
    $users = [
        2 => ['ceo', 'สมชาย วงศ์วัฒนา'],
        3 => ['sales', 'ปิยะพร สุขเจริญ'],
        4 => ['service', 'ธนกร รักบริการ'],
        5 => ['production', 'อรุณี แสงทอง'],
        6 => ['hr', 'กมลชนก ใจดี'],
        7 => ['it', 'ณัฐพล โค้ดดี'],
        8 => ['sales1', 'วราภรณ์ ขยันขาย'],
        9 => ['sales2', 'กิตติพงษ์ ตามเป้า'],
        10 => ['service1', 'สุดารัตน์ ยิ้มแย้ม'],
        11 => ['service2', 'ปรีชา แก้ปัญหา'],
        12 => ['prod1', 'มานะ ตั้งใจผลิต'],
        13 => ['prod2', 'สมหญิง ตรวจคุณภาพ'],
        14 => ['hr1', 'ชลิตา ดูแลคน'],
        15 => ['it1', 'ภูริพัฒน์ ระบบดี'],
        16 => ['sales3', 'อนุชา ปิดการขาย'],
        17 => ['sales4', 'ศิริพร ลูกค้าสัมพันธ์'],
        18 => ['service3', 'มณีรัตน์ ใส่ใจลูกค้า'],
        19 => ['service4', 'ทวีศักดิ์ ตอบเร็ว'],
        20 => ['prod3', 'วิชัย ผลิตดี'],
        21 => ['prod4', 'นภาพร คุมกะ'],
        22 => ['hr2', 'พิมพ์ใจ เรียนรู้'],
        23 => ['hr3', 'สุรชัย ดูแลสวัสดิการ'],
        24 => ['it2', 'ธิติ ดูแลระบบ'],
        25 => ['it3', 'นลินี พัฒนาเว็บ']
    ];
    $table = $prefix.'_user';
    $hash = \Kotchasan\Password::hash('KpiDemo2026', $password_key);
    foreach ($users as $id => $user) {
        kpiSampleInsert($db, $table, [
            'id' => $id,
            'username' => $user[0],
            'salt' => uniqid(),
            'password' => $hash,
            'status' => 0,
            'permission' => '',
            'name' => $user[1],
            'country' => 'TH',
            'created_at' => $now,
            'active' => 1,
            'social' => 'user',
            'visited' => 0
        ], true);
    }
    $counts['user'] = count($users);

    // ---------- หน่วยงาน ----------
    $units = [
        1 => ['parent' => 0, 'name' => 'บริษัท สยามนวัตกรรม จำกัด', 'head' => 2, 'sort' => 1],
        2 => ['parent' => 1, 'name' => 'ฝ่ายขาย', 'head' => 3, 'sort' => 2],
        3 => ['parent' => 1, 'name' => 'ฝ่ายบริการลูกค้า', 'head' => 4, 'sort' => 3],
        4 => ['parent' => 1, 'name' => 'ฝ่ายผลิต', 'head' => 5, 'sort' => 4],
        5 => ['parent' => 1, 'name' => 'ฝ่ายบุคคล', 'head' => 6, 'sort' => 5],
        6 => ['parent' => 1, 'name' => 'ฝ่ายเทคโนโลยีสารสนเทศ', 'head' => 7, 'sort' => 6]
    ];
    $table = $prefix.'_kpi_unit';
    foreach ($units as $id => $u) {
        kpiSampleInsert($db, $table, ['id' => $id, 'parent_id' => $u['parent'], 'name' => $u['name'], 'head_id' => $u['head'], 'sort_order' => $u['sort']], true);
    }
    $counts['unit'] = count($units);

    // ---------- สมาชิก KPI ----------
    $members = [
        2 => [1, 0, 3, 'ประธานเจ้าหน้าที่บริหาร'],
        3 => [2, 2, 2, 'ผู้จัดการฝ่ายขาย'],
        4 => [3, 2, 2, 'ผู้จัดการฝ่ายบริการลูกค้า'],
        5 => [4, 2, 2, 'ผู้จัดการฝ่ายผลิต'],
        6 => [5, 2, 2, 'ผู้จัดการฝ่ายบุคคล'],
        7 => [6, 2, 2, 'ผู้จัดการฝ่ายเทคโนโลยีสารสนเทศ']
    ];
    foreach ([8, 9, 16, 17] as $id) {
        $members[$id] = [2, 3, 1, 'เจ้าหน้าที่ขาย'];
    }
    foreach ([10, 11, 18, 19] as $id) {
        $members[$id] = [3, 4, 1, 'เจ้าหน้าที่บริการลูกค้า'];
    }
    $members[12] = [4, 5, 1, 'หัวหน้ากะผลิต'];
    $members[13] = [4, 5, 1, 'เจ้าหน้าที่ตรวจคุณภาพ'];
    $members[20] = [4, 5, 1, 'พนักงานผลิต'];
    $members[21] = [4, 5, 1, 'พนักงานผลิต'];
    foreach ([14, 22, 23] as $id) {
        $members[$id] = [5, 6, 1, 'เจ้าหน้าที่บุคคล'];
    }
    foreach ([15, 24, 25] as $id) {
        $members[$id] = [6, 7, 1, 'นักพัฒนาระบบ'];
    }
    ksort($members);
    $table = $prefix.'_kpi_member';
    foreach ($members as $id => $m) {
        kpiSampleInsert($db, $table, ['member_id' => $id, 'unit_id' => $m[0], 'supervisor_id' => $m[1], 'group_id' => $m[2], 'position' => $m[3], 'updated_at' => $now]);
    }
    $counts['member'] = count($members);

    // ---------- รอบประเมิน ----------
    $grades = json_encode([['name' => 'A', 'min' => 90, 'quota' => 0], ['name' => 'B', 'min' => 80, 'quota' => 0], ['name' => 'C', 'min' => 70, 'quota' => 0], ['name' => 'D', 'min' => 60, 'quota' => 0], ['name' => 'E', 'min' => 0, 'quota' => 0]], JSON_UNESCAPED_UNICODE);
    $weights = json_encode(['self' => 10, 'supervisor' => 50, 'peer' => 20, 'subordinate' => 20]);
    $table = $prefix.'_kpi_cycle';
    $cycles = [
        1 => ['รอบประเมิน ปี 2569', '2026-01-01', '2026-12-31', 3, 2, '2027-01-15', '2027-01-01 09:56:21', '2027-01-01 09:56:21', '2026-01-05 09:00:00'],
        2 => ['รอบประเมิน ปี 2570', '2027-01-01', '2027-12-31', 1, 1, '2027-02-28', null, null, '2027-01-01 08:00:00']
    ];
    foreach ($cycles as $id => $c) {
        kpiSampleInsert($db, $table, [
            'id' => $id, 'name' => $c[0], 'date_from' => $c[1], 'date_to' => $c[2], 'freq' => 3, 'due_days' => 5,
            'status' => $c[3], 'kpi_weight' => 70, 'cap' => 120, 'missing' => 'zero', 'grades' => $grades,
            'survey' => $c[4], 'survey_to' => $c[5], 'comp_method' => 'max', 'rater_weights' => $weights,
            'peer_mode' => 'auto', 'peer_max' => 5, 'anon_min' => 3, 'appeal_days' => 7,
            'closed_at' => $c[6], 'announced_at' => $c[7], 'created_by' => 1, 'created_at' => $c[8]
        ], true);
    }
    $counts['cycle'] = count($cycles);

    // ---------- นิยาม KPI (ใช้สร้างทั้งสองรอบ) ----------
    // key => [unit, member, name, cat, mode, target, unit_name, weight, agg, ratio, params, parent, definition, source, factor]
    $defs = [];
    $add = function ($key, $unit, $member, $name, $cat, $mode, $target, $unitName, $weight, $agg, $ratio, $params, $parent, $definition, $source, $factor) use (&$defs) {
        $defs[$key] = compact('unit', 'member', 'name', 'cat', 'mode', 'target', 'unitName', 'weight', 'agg', 'ratio', 'params', 'parent', 'definition', 'source', 'factor');
    };

    // KPI ของหน่วยงาน
    $add('u1_profit', 1, 0, 'กำไรสุทธิ', 'finance', 'up', 25000000, 'บาท', 40, 'sum', 0, null, '', 'กำไรสุทธิหลังหักค่าใช้จ่ายทั้งหมดของรอบปี', 'งบการเงิน', 1.08);
    $add('u1_csat', 1, 0, 'ความพึงพอใจของลูกค้าโดยรวม', 'customer', 'up', 4.5, 'คะแนน', 30, 'avg', 0, null, '', 'คะแนนเฉลี่ยจากแบบสำรวจลูกค้าทุกช่องทาง เต็ม 5', 'แบบสำรวจลูกค้า', 0.96);
    $add('u1_turnover', 1, 0, 'อัตราการลาออกของพนักงาน', 'people', 'down', 5, '%', 30, 'avg', 0, ['worst' => 15], '', 'พนักงานที่ลาออกระหว่างปีเทียบกับจำนวนคนต้นปี', 'ทะเบียนพนักงาน', 0.9);

    $add('u2_sales', 2, 0, 'ยอดขายรวม', 'finance', 'up', 12000000, 'บาท', 40, 'sum', 0, null, 'u1_profit', 'ยอดขายก่อนภาษีที่ออกใบแจ้งหนี้แล้วทั้งปี', 'ระบบบัญชี', 1.05);
    $add('u2_newcust', 2, 0, 'ลูกค้าใหม่', 'customer', 'up', 120, 'ราย', 25, 'sum', 0, null, 'u1_profit', 'ลูกค้าที่ซื้อครั้งแรกในปี', 'ทะเบียนลูกค้า', 0.88);
    $add('u2_close', 2, 0, 'อัตราปิดการขาย', 'process', 'up', 35, '%', 20, 'avg', 1, null, 'u2_sales', 'จำนวนที่ปิดการขายได้ หารด้วยจำนวนที่เสนอราคา', 'ใบเสนอราคา', 0.92);
    $add('u2_csat', 2, 0, 'ความพึงพอใจของลูกค้าฝ่ายขาย', 'customer', 'up', 4.5, 'คะแนน', 15, 'avg', 0, null, 'u1_csat', 'คะแนนเฉลี่ยจากแบบสอบถามหลังการขาย เต็ม 5', 'แบบสอบถาม', 0.95);

    $add('u3_close', 3, 0, 'ปิดเรื่องร้องเรียนทันกำหนด', 'process', 'up', 95, '%', 35, 'avg', 1, null, 'u1_csat', 'เรื่องที่ปิดทันกำหนด หารด้วยเรื่องทั้งหมด', 'ทะเบียนเรื่องร้องเรียน', 0.97);
    $add('u3_resp', 3, 0, 'เวลาตอบลูกค้าครั้งแรก', 'customer', 'down', 2, 'ชั่วโมง', 30, 'avg', 0, ['worst' => 8], 'u1_csat', 'เวลาเฉลี่ยตั้งแต่รับเรื่องจนตอบครั้งแรก', 'ระบบแจ้งเรื่อง', 0.82);
    $add('u3_csat', 3, 0, 'ความพึงพอใจของลูกค้าฝ่ายบริการ', 'customer', 'up', 4.6, 'คะแนน', 35, 'avg', 0, null, 'u1_csat', 'คะแนนเฉลี่ยจากแบบสอบถามหลังปิดเรื่อง เต็ม 5', 'แบบสอบถาม', 0.93);

    $add('u4_defect', 4, 0, 'ของเสียจากการผลิต', 'process', 'down', 2, '%', 35, 'avg', 0, ['worst' => 8], 'u1_profit', 'ชิ้นที่ไม่ผ่านการตรวจ หารด้วยชิ้นที่ผลิต', 'รายงานตรวจคุณภาพ', 0.78);
    $add('u4_ontime', 4, 0, 'ส่งของตรงเวลา', 'process', 'up', 98, '%', 35, 'avg', 1, null, 'u1_csat', 'รายการที่ส่งถึงภายในวันที่นัด หารด้วยรายการทั้งหมด', 'ระบบจัดส่ง', 0.99);
    $add('u4_stock', 4, 0, 'ความแม่นของสต็อก', 'process', 'up', 99, '%', 30, 'avg', 1, null, 'u1_profit', 'รายการที่จำนวนตรงกับระบบ หารด้วยรายการที่นับ', 'ใบตรวจนับ', 0.96);

    $add('u5_train', 5, 0, 'ชั่วโมงอบรมต่อคน', 'people', 'up', 24, 'ชั่วโมง', 40, 'sum', 0, null, 'u1_turnover', 'ชั่วโมงอบรมทั้งหมด หารด้วยจำนวนคน', 'ทะเบียนอบรม', 0.85);
    $add('u5_turnover', 5, 0, 'อัตราการลาออก', 'people', 'down', 5, '%', 30, 'avg', 0, ['worst' => 15], 'u1_turnover', 'คนที่ลาออกในปี หารด้วยจำนวนคนต้นปี', 'ทะเบียนพนักงาน', 0.95);
    $add('u5_engage', 5, 0, 'ความพึงพอใจของพนักงาน', 'people', 'up', 4.2, 'คะแนน', 30, 'avg', 0, null, 'u1_turnover', 'คะแนนเฉลี่ยจากแบบสำรวจความผูกพัน เต็ม 5', 'แบบสำรวจพนักงาน', 0.9);

    $add('u6_uptime', 6, 0, 'ระบบใช้งานได้ต่อเนื่อง', 'process', 'up', 99.5, '%', 40, 'avg', 0, null, 'u1_profit', 'เวลาที่ระบบใช้ได้ หารด้วยเวลาทั้งหมด', 'ระบบเฝ้าดูเซิร์ฟเวอร์', 0.995);
    $add('u6_deliver', 6, 0, 'ปิดงานพัฒนาตามกำหนด', 'process', 'up', 90, '%', 35, 'avg', 1, null, 'u1_profit', 'งานที่ส่งมอบทันกำหนด หารด้วยงานทั้งหมด', 'ระบบติดตามโครงการ', 0.72);
    $add('u6_csat', 6, 0, 'ความพึงพอใจของผู้ใช้งาน', 'customer', 'up', 4.3, 'คะแนน', 25, 'avg', 0, null, 'u1_csat', 'คะแนนเฉลี่ยจากผู้ใช้งานระบบ เต็ม 5', 'แบบสำรวจผู้ใช้งาน', 0.88);

    // KPI ส่วนตัวของผู้จัดการ
    $add('m3_team', 2, 3, 'ยอดขายของทีม', 'finance', 'up', 12000000, 'บาท', 50, 'sum', 0, null, 'u2_sales', 'ยอดขายรวมของทีมขายทั้งปี', 'ระบบบัญชี', 1.05);
    $add('m3_train', 2, 3, 'พัฒนาทีมขาย', 'people', 'up', 4, 'หลักสูตร', 25, 'sum', 0, null, 'u5_train', 'จำนวนหลักสูตรที่ทีมขายผ่านการอบรม', 'ทะเบียนอบรม', 0.75);
    $add('m3_retain', 2, 3, 'อัตราการรักษาลูกค้า', 'customer', 'up', 90, '%', 25, 'avg', 1, null, 'u2_csat', 'ลูกค้าที่ซื้อซ้ำ หารด้วยลูกค้าทั้งหมด', 'ระบบ CRM', 0.94);

    $add('m4_csat', 3, 4, 'คะแนนความพึงพอใจของทีม', 'customer', 'up', 4.6, 'คะแนน', 50, 'avg', 0, null, 'u3_csat', 'คะแนนเฉลี่ยของทีมบริการลูกค้า เต็ม 5', 'แบบสอบถาม', 0.93);
    $add('m4_resp', 3, 4, 'ลดเวลาตอบครั้งแรก', 'process', 'down', 2, 'ชั่วโมง', 30, 'avg', 0, ['worst' => 8], 'u3_resp', 'เวลาเฉลี่ยตั้งแต่รับเรื่องจนตอบครั้งแรก', 'ระบบแจ้งเรื่อง', 0.82);
    $add('m4_train', 3, 4, 'พัฒนาทักษะทีมบริการ', 'people', 'up', 3, 'หลักสูตร', 20, 'sum', 0, null, 'u5_train', 'จำนวนหลักสูตรที่ทีมบริการผ่านการอบรม', 'ทะเบียนอบรม', 0.67);

    $add('m5_defect', 4, 5, 'ของเสียรวมของโรงงาน', 'process', 'down', 2, '%', 50, 'avg', 0, ['worst' => 8], 'u4_defect', 'ของเสียรวมทุกสายการผลิตในปี', 'รายงานตรวจคุณภาพ', 0.78);
    $add('m5_ontime', 4, 5, 'อัตราการส่งมอบตรงเวลา', 'process', 'up', 98, '%', 30, 'avg', 1, null, 'u4_ontime', 'รายการที่ส่งถึงภายในวันที่นัด หารด้วยรายการทั้งหมด', 'ระบบจัดส่ง', 0.99);
    $add('m5_safety', 4, 5, 'ความปลอดภัยในการทำงาน', 'people', 'up', 12, 'เดือน', 20, 'sum', 0, null, 'u1_turnover', 'จำนวนเดือนที่ไม่มีอุบัติเหตุถึงขั้นหยุดงาน', 'รายงานความปลอดภัย', 1.0);

    $add('m6_turnover', 5, 6, 'อัตราการลาออกขององค์กร', 'people', 'down', 5, '%', 50, 'avg', 0, ['worst' => 15], 'u1_turnover', 'คนที่ลาออกในปี หารด้วยจำนวนคนต้นปี', 'ทะเบียนพนักงาน', 0.95);
    $add('m6_train', 5, 6, 'ชั่วโมงอบรมเฉลี่ยต่อคน', 'people', 'up', 24, 'ชั่วโมง', 30, 'sum', 0, null, 'u5_train', 'ชั่วโมงอบรมทั้งหมด หารด้วยจำนวนคน', 'ทะเบียนอบรม', 0.85);
    $add('m6_engage', 5, 6, 'ความพึงพอใจของพนักงาน', 'people', 'up', 4.2, 'คะแนน', 20, 'avg', 0, null, 'u5_engage', 'คะแนนเฉลี่ยจากแบบสำรวจความผูกพัน เต็ม 5', 'แบบสำรวจพนักงาน', 0.9);

    $add('m7_uptime', 6, 7, 'ระบบพร้อมใช้งาน', 'process', 'up', 99.5, '%', 50, 'avg', 0, null, 'u6_uptime', 'เวลาที่ระบบใช้ได้ หารด้วยเวลาทั้งหมด', 'ระบบเฝ้าดูเซิร์ฟเวอร์', 0.995);
    $add('m7_deliver', 6, 7, 'โครงการพัฒนาระบบสำเร็จตามแผน', 'process', 'up', 90, '%', 30, 'avg', 1, null, 'u6_deliver', 'โครงการที่ส่งมอบทันกำหนด หารด้วยโครงการทั้งหมด', 'ระบบติดตามโครงการ', 0.72);
    $add('m7_csat', 6, 7, 'ความพึงพอใจของผู้ใช้งาน', 'customer', 'up', 4.3, 'คะแนน', 20, 'avg', 0, null, 'u6_csat', 'คะแนนเฉลี่ยจากผู้ใช้งานระบบ เต็ม 5', 'แบบสำรวจผู้ใช้งาน', 0.88);

    $add('m2_profit', 1, 2, 'กำไรสุทธิ', 'finance', 'up', 25000000, 'บาท', 40, 'sum', 0, null, 'u1_profit', 'กำไรสุทธิหลังหักค่าใช้จ่ายทั้งหมดของรอบปี', 'งบการเงิน', 1.08);
    $add('m2_csat', 1, 2, 'ความพึงพอใจของลูกค้าโดยรวม', 'customer', 'up', 4.5, 'คะแนน', 30, 'avg', 0, null, 'u1_csat', 'คะแนนเฉลี่ยจากแบบสำรวจลูกค้าทุกช่องทาง เต็ม 5', 'แบบสำรวจลูกค้า', 0.96);
    $add('m2_turnover', 1, 2, 'อัตราการลาออกของพนักงาน', 'people', 'down', 5, '%', 30, 'avg', 0, ['worst' => 15], 'u1_turnover', 'พนักงานที่ลาออกระหว่างปีเทียบกับจำนวนคนต้นปี', 'ทะเบียนพนักงาน', 0.9);

    // KPI ส่วนตัวของพนักงาน
    $salesStaff = [8 => 1.02, 9 => 0.86, 16 => 1.1, 17 => 0.68];
    foreach ($salesStaff as $id => $f) {
        $add("m{$id}_sales", 2, $id, 'ยอดขายส่วนตัว', 'finance', 'up', 2500000, 'บาท', 50, 'sum', 0, null, 'u2_sales', 'ยอดขายที่ปิดได้ในปี', 'ระบบบัญชี', $f);
        $add("m{$id}_new", 2, $id, 'จำนวนลูกค้าใหม่', 'customer', 'up', 25, 'ราย', 30, 'sum', 0, null, 'u2_newcust', 'ลูกค้าใหม่ที่หามาได้ในปี', 'ทะเบียนลูกค้า', min(1.15, $f + 0.04));
        $add("m{$id}_csat", 2, $id, 'ความพึงพอใจของลูกค้าที่ดูแล', 'customer', 'up', 4.5, 'คะแนน', 20, 'avg', 0, null, 'u2_csat', 'คะแนนเฉลี่ยจากลูกค้าในความดูแล เต็ม 5', 'แบบสอบถาม', 0.94);
    }
    $serviceStaff = [10 => 1.04, 11 => 0.92, 18 => 0.64, 19 => 0.98];
    foreach ($serviceStaff as $id => $f) {
        $add("m{$id}_closed", 3, $id, 'จำนวนเรื่องที่ปิดได้', 'process', 'up', 480, 'เรื่อง', 40, 'sum', 0, null, 'u3_close', 'เรื่องร้องเรียนที่ปิดจบในปี', 'ระบบแจ้งเรื่อง', $f);
        $add("m{$id}_resp", 3, $id, 'เวลาตอบลูกค้าครั้งแรก', 'customer', 'down', 2, 'ชั่วโมง', 35, 'avg', 0, ['worst' => 8], 'u3_resp', 'เวลาเฉลี่ยตั้งแต่รับเรื่องจนตอบครั้งแรก', 'ระบบแจ้งเรื่อง', $f);
        $add("m{$id}_csat", 3, $id, 'คะแนนความพึงพอใจจากแบบสอบถาม', 'customer', 'up', 4.6, 'คะแนน', 25, 'avg', 0, null, 'u3_csat', 'คะแนนเฉลี่ยจากแบบสอบถามหลังปิดเรื่อง เต็ม 5', 'แบบสอบถาม', 0.93);
    }
    $prodStaff = [12 => 1.06, 13 => 0.95, 20 => 0.74, 21 => 0.88];
    foreach ($prodStaff as $id => $f) {
        $add("m{$id}_made", 4, $id, 'จำนวนชิ้นที่ผลิตได้', 'process', 'up', 12000, 'ชิ้น', 45, 'sum', 0, null, 'u4_ontime', 'ชิ้นงานที่ผลิตเสร็จตามแผนในปี', 'ระบบผลิต', $f);
        $add("m{$id}_defect", 4, $id, 'ของเสียในกะที่ดูแล', 'process', 'down', 2, '%', 35, 'avg', 0, ['worst' => 8], 'u4_defect', 'ชิ้นที่ไม่ผ่านการตรวจ หารด้วยชิ้นที่ผลิต', 'รายงานตรวจคุณภาพ', $f);
        $add("m{$id}_stop", 4, $id, 'จำนวนครั้งที่เครื่องหยุดโดยไม่ได้วางแผน', 'process', 'down', 3, 'ครั้ง', 20, 'avg', 0, ['worst' => 10], 'u4_ontime', 'ครั้งที่เครื่องจักรหยุดโดยไม่ได้วางแผนในปี', 'บันทึกซ่อมบำรุง', min(1.1, $f + 0.05));
    }
    $hrStaff = [14 => 1.0, 22 => 0.82, 23 => 0.7];
    foreach ($hrStaff as $id => $f) {
        $add("m{$id}_course", 5, $id, 'จำนวนหลักสูตรที่จัด', 'people', 'up', 12, 'หลักสูตร', 40, 'sum', 0, null, 'u5_train', 'หลักสูตรอบรมที่จัดเสร็จในปี', 'ทะเบียนอบรม', $f);
        $add("m{$id}_attend", 5, $id, 'ผู้เข้าอบรมเฉลี่ยต่อหลักสูตร', 'people', 'up', 25, 'คน', 30, 'avg', 0, null, 'u5_train', 'จำนวนผู้เข้าอบรมเฉลี่ยต่อหลักสูตร', 'ทะเบียนอบรม', min(1.1, $f + 0.05));
        $add("m{$id}_csat", 5, $id, 'ความพึงพอใจของผู้เข้าอบรม', 'people', 'up', 4.3, 'คะแนน', 30, 'avg', 0, null, 'u5_engage', 'คะแนนเฉลี่ยจากแบบประเมินหลังอบรม เต็ม 5', 'แบบประเมินอบรม', 0.91);
    }
    $itStaff = [15 => 1.02, 24 => 0.9, 25 => 0.66];
    foreach ($itStaff as $id => $f) {
        $add("m{$id}_ship", 6, $id, 'งานพัฒนาที่ส่งมอบ', 'process', 'up', 24, 'งาน', 45, 'sum', 0, null, 'u6_deliver', 'งานพัฒนาระบบที่ส่งมอบแล้วในปี', 'ระบบติดตามโครงการ', $f);
        $add("m{$id}_resp", 6, $id, 'เวลาตอบปัญหาเฉลี่ย', 'customer', 'down', 4, 'ชั่วโมง', 30, 'avg', 0, ['worst' => 24], 'u6_csat', 'เวลาเฉลี่ยตั้งแต่รับแจ้งปัญหาจนตอบครั้งแรก', 'ระบบแจ้งปัญหา', $f);
        $add("m{$id}_csat", 6, $id, 'ความพึงพอใจของผู้ใช้งาน', 'customer', 'up', 4.3, 'คะแนน', 25, 'avg', 0, null, 'u6_csat', 'คะแนนเฉลี่ยจากผู้ใช้งานระบบ เต็ม 5', 'แบบสำรวจผู้ใช้งาน', 0.88);
    }

    // ---------- KPI ของทั้งสองรอบ (id เรียงตามลำดับเดียวกับสำเนาคะแนน) ----------
    $itemIds = [1 => [], 2 => []];
    $itemId = 0;
    $table = $prefix.'_kpi_item';
    foreach ([1, 2] as $cycleId) {
        $created = $cycleId === 1 ? '2026-01-10 09:00:00' : '2027-01-01 09:00:00';
        foreach ($defs as $key => $d) {
            $parentId = 0;
            if ($d['parent'] !== '') {
                $parentId = $itemIds[$cycleId][$d['parent']] ?? 0;
            }
            $params = $d['params'] ? json_encode($d['params'], JSON_UNESCAPED_UNICODE) : null;
            $resp = $d['member'] > 0 ? $d['member'] : $units[$d['unit']]['head'];
            $itemId++;
            kpiSampleInsert($db, $table, [
                'id' => $itemId, 'cycle_id' => $cycleId, 'unit_id' => $d['unit'], 'member_id' => $d['member'],
                'resp_id' => $resp, 'recorder_id' => 0, 'parent_id' => $parentId, 'name' => $d['name'],
                'definition' => $d['definition'], 'category' => $d['cat'], 'unit_name' => $d['unitName'],
                'mode' => $d['mode'], 'params' => $params, 'agg' => $d['agg'], 'ratio' => $d['ratio'],
                'freq' => 3, 'target' => $d['target'], 'targets' => null, 'weight' => $d['weight'],
                'source' => $d['source'], 'status' => 3, 'skip' => 0, 'proposal' => null, 'proposed' => 0,
                'note' => '', 'submitted_by' => $cycleId === 1 ? $resp : 0, 'created_by' => 1,
                'created_at' => $created, 'updated_at' => $created
            ], true);
            $itemIds[$cycleId][$key] = $itemId;
        }
    }
    $counts['item'] = $itemId;

    // ---------- ผลรายงวด ----------
    $table = $prefix.'_kpi_period';
    $periods = 0;
    foreach ([1, 2] as $cycleId) {
        foreach ($defs as $key => $d) {
            $id = $itemIds[$cycleId][$key];
            $list = $cycleId === 1 ? [1, 2, 3, 4] : [1];
            foreach ($list as $n) {
                $f = kpiSampleFactor($d['factor'], $cycleId, $key, $n);
                $value = $num = $den = null;
                $note = '';
                $status = 2;
                $submittedAt = $cycleId === 1 ? sprintf('2026-%02d-28 16:30:00', $n * 3) : '2026-12-28 16:30:00';
                $reviewedAt = $cycleId === 1 ? sprintf('2026-%02d-30 10:00:00', min(12, $n * 3 + 1)) : '2026-12-30 10:00:00';
                $by = $d['member'] > 0 ? $d['member'] : ($units[$d['unit']]['head'] ?: 2);
                $reviewer = $d['member'] > 0 ? ($members[$d['member']][1] ?: 2) : 2;
                switch ($d['mode']) {
                    case 'up':
                        if ($d['ratio'] === 1) {
                            $pct = min(100, $d['target'] * $f);
                            $den = 100;
                            $num = round($pct, 1);
                            $note = 'ตัวเลขจากรายงานประจำงวด';
                        } elseif ($d['agg'] === 'sum') {
                            $value = round($d['target'] / 4 * $f, 2);
                            $note = 'ผลรวมของงวด';
                        } else {
                            $value = round($d['target'] * $f, 2);
                            $note = 'ค่าเฉลี่ยของงวด';
                        }
                        break;
                    case 'down':
                        $worst = $d['params']['worst'];
                        $value = round($worst - $f * ($worst - $d['target']), 2);
                        $note = 'ผลจากระบบติดตาม';
                        break;
                }
                if ($cycleId === 2) {
                    // รอบที่เปิดอยู่: มีทั้งที่ผ่านแล้ว รอตรวจ และถูกส่งกลับ
                    $h = crc32($key) % 100;
                    if ($h < 12) {
                        $status = 1;
                        $reviewedAt = null;
                        $reviewer = 0;
                    } elseif ($h < 18) {
                        $status = 3;
                        $reviewedAt = '2026-12-31 11:00:00';
                    }
                }
                kpiSampleInsert($db, $table, [
                    'item_id' => $id, 'period' => $n, 'value' => $value, 'num' => $num, 'den' => $den, 'note' => $note,
                    'status' => $status, 'reason' => $status === 3 ? 'ขอหลักฐานประกอบเพิ่มเติม' : '', 'submitted_by' => $by,
                    'submitted_at' => $submittedAt, 'reviewed_by' => $status === 1 ? 0 : $reviewer, 'reviewed_at' => $status === 1 ? null : $reviewedAt
                ]);
                $periods++;
            }
        }
    }
    $counts['period'] = $periods;

    // ---------- 360 องศา (ผู้ประเมินและคะแนนรายสมรรถนะ) ----------
    $table = $prefix.'_kpi_rater';
    foreach ($survey['rater'] as $row) {
        kpiSampleInsert($db, $table, [
            'id' => (int) $row['id'], 'cycle_id' => (int) $row['cycle_id'], 'subject_id' => (int) $row['subject_id'],
            'rater_id' => (int) $row['rater_id'], 'relation' => $row['relation'], 'status' => (int) $row['status'],
            'strength' => $row['strength'], 'improve' => $row['improve'], 'submitted_at' => $row['submitted_at']
        ], true);
    }
    $counts['rater'] = count($survey['rater']);
    $table = $prefix.'_kpi_rating';
    foreach ($survey['rating'] as $row) {
        kpiSampleInsert($db, $table, [
            'id' => (int) $row['id'], 'rater_row' => (int) $row['rater_row'], 'competency_id' => (int) $row['competency_id'], 'score' => $row['score'] === null ? null : (int) $row['score']
        ], true);
    }
    $counts['rating'] = count($survey['rating']);

    // ---------- คะแนนที่ล็อกไว้ของรอบปี 2569 ----------
    $table = $prefix.'_kpi_score';
    foreach ($scores as $row) {
        kpiSampleInsert($db, $table, [
            'id' => (int) $row['id'], 'cycle_id' => (int) $row['cycle_id'], 'unit_id' => (int) $row['unit_id'],
            'member_id' => (int) $row['member_id'], 'owner' => $row['owner'], 'kpi_score' => $row['kpi_score'],
            'comp_score' => $row['comp_score'], 'adjust' => $row['adjust'], 'adjust_reason' => $row['adjust_reason'],
            'final' => $row['final'], 'grade' => $row['grade'], 'coverage' => (int) $row['coverage'], 'detail' => $row['detail'],
            'comment' => $row['comment'], 'comment_by' => (int) $row['comment_by'], 'comment_at' => $row['comment_at'],
            'ack_at' => $row['ack_at'], 'ack_note' => $row['ack_note']
        ], true);
    }
    $counts['score'] = count($scores);

    // PostgreSQL: ใส่ id เองแล้ว identity ต้องขยับตาม
    if ($db->driver() === 'pgsql') {
        foreach (['_user', '_kpi_unit', '_kpi_cycle', '_kpi_item', '_kpi_period', '_kpi_rater', '_kpi_rating', '_kpi_score'] as $name) {
            $full = $prefix.$name;
            $db->customQuery('SELECT setval(pg_get_serial_sequence(?, \'id\'), COALESCE((SELECT MAX(id) FROM '.$db->quote($full).'), 1))', false, [$full]);
        }
    }

    return $counts;
}
