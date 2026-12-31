-- modules/kpi/install/database.sqlite.sql — ไฟล์คู่ของ database.sql (ตาราง คอลัมน์ ค่าปริยาย และ index ต้องตรงกันทุกตัว)

-- รอบ + กติกาของรอบ (น้ำหนักส่วน เพดาน เกรด การประเมิน 360 องศา)
CREATE TABLE "{prefix}_kpi_cycle" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "name" varchar(100) NOT NULL,
  "date_from" date NOT NULL,
  "date_to" date NOT NULL,
  "freq" smallint(3) NOT NULL DEFAULT 1,
  "due_days" smallint(3) NOT NULL DEFAULT 5,
  "status" tinyint(1) NOT NULL DEFAULT 0,
  "kpi_weight" smallint(3) NOT NULL DEFAULT 100,
  "cap" smallint(3) NOT NULL DEFAULT 100,
  "missing" varchar(10) NOT NULL DEFAULT 'zero',
  "grades" text DEFAULT NULL,
  "survey" tinyint(1) NOT NULL DEFAULT 0,
  "survey_to" date DEFAULT NULL,
  "comp_method" varchar(10) NOT NULL DEFAULT 'max',
  "rater_weights" text DEFAULT NULL,
  "peer_mode" varchar(10) NOT NULL DEFAULT 'auto',
  "peer_max" smallint(3) NOT NULL DEFAULT 5,
  "anon_min" smallint(3) NOT NULL DEFAULT 3,
  "appeal_days" smallint(3) NOT NULL DEFAULT 7,
  "closed_at" datetime DEFAULT NULL,
  "announced_at" datetime DEFAULT NULL,
  "created_by" int(11) NOT NULL DEFAULT 0,
  "created_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_kpi_cycle_status" ON "{prefix}_kpi_cycle" ("status", "date_from");

-- หน่วยงานหลายชั้น
CREATE TABLE "{prefix}_kpi_unit" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "parent_id" int(11) NOT NULL DEFAULT 0,
  "name" varchar(150) NOT NULL,
  "head_id" int(11) NOT NULL DEFAULT 0,
  "sort_order" int(11) NOT NULL DEFAULT 0
);
CREATE INDEX "{prefix}_kpi_unit_parent_id" ON "{prefix}_kpi_unit" ("parent_id");

-- กลุ่มตำแหน่ง (ระดับสมรรถนะที่คาดหวังต่างกันตามกลุ่ม)
CREATE TABLE "{prefix}_kpi_group" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "name" varchar(100) NOT NULL
);

-- คนที่อยู่ในระบบ KPI
CREATE TABLE "{prefix}_kpi_member" (
  "member_id" int(11) NOT NULL,
  "unit_id" int(11) NOT NULL DEFAULT 0,
  "supervisor_id" int(11) NOT NULL DEFAULT 0,
  "group_id" int(11) NOT NULL DEFAULT 0,
  "position" varchar(100) NOT NULL DEFAULT '',
  "updated_at" datetime NOT NULL,
  PRIMARY KEY ("member_id")
);
CREATE INDEX "{prefix}_kpi_member_unit_id" ON "{prefix}_kpi_member" ("unit_id");

-- คลัง KPI
CREATE TABLE "{prefix}_kpi_measure" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "name" varchar(200) NOT NULL,
  "definition" text DEFAULT NULL,
  "field" varchar(50) NOT NULL DEFAULT '',
  "category" varchar(20) NOT NULL DEFAULT '',
  "unit_name" varchar(30) NOT NULL DEFAULT '',
  "mode" varchar(10) NOT NULL DEFAULT 'up',
  "params" text DEFAULT NULL,
  "agg" varchar(10) NOT NULL DEFAULT 'sum',
  "ratio" tinyint(1) NOT NULL DEFAULT 0,
  "source" varchar(150) NOT NULL DEFAULT ''
);

-- KPI ที่มอบให้หน่วยงาน (member_id = 0) หรือคน
CREATE TABLE "{prefix}_kpi_item" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "cycle_id" int(11) NOT NULL,
  "unit_id" int(11) NOT NULL DEFAULT 0,
  "member_id" int(11) NOT NULL DEFAULT 0,
  "resp_id" int(11) NOT NULL DEFAULT 0,
  "recorder_id" int(11) NOT NULL DEFAULT 0,
  "parent_id" int(11) NOT NULL DEFAULT 0,
  "name" varchar(200) NOT NULL,
  "definition" text DEFAULT NULL,
  "category" varchar(20) NOT NULL DEFAULT '',
  "unit_name" varchar(30) NOT NULL DEFAULT '',
  "mode" varchar(10) NOT NULL DEFAULT 'up',
  "params" text DEFAULT NULL,
  "agg" varchar(10) NOT NULL DEFAULT 'sum',
  "ratio" tinyint(1) NOT NULL DEFAULT 0,
  "freq" smallint(3) NOT NULL DEFAULT 1,
  "target" decimal(18,4) DEFAULT NULL,
  "targets" text DEFAULT NULL,
  "weight" decimal(5,2) NOT NULL DEFAULT 0.00,
  "source" varchar(150) NOT NULL DEFAULT '',
  "status" tinyint(1) NOT NULL DEFAULT 0,
  "skip" tinyint(1) NOT NULL DEFAULT 0,
  "proposal" text DEFAULT NULL,
  "proposed" tinyint(1) NOT NULL DEFAULT 0,
  "note" varchar(500) NOT NULL DEFAULT '',
  "submitted_by" int(11) NOT NULL DEFAULT 0,
  "created_by" int(11) NOT NULL DEFAULT 0,
  "created_at" datetime NOT NULL,
  "updated_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_kpi_item_owner" ON "{prefix}_kpi_item" ("cycle_id", "member_id", "unit_id");
CREATE INDEX "{prefix}_kpi_item_parent_id" ON "{prefix}_kpi_item" ("parent_id");

-- ผลของแต่ละงวด
CREATE TABLE "{prefix}_kpi_period" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "item_id" int(11) NOT NULL,
  "period" smallint(3) NOT NULL,
  "value" decimal(20,4) DEFAULT NULL,
  "num" decimal(20,4) DEFAULT NULL,
  "den" decimal(20,4) DEFAULT NULL,
  "note" text DEFAULT NULL,
  "status" tinyint(1) NOT NULL DEFAULT 1,
  "reason" varchar(500) NOT NULL DEFAULT '',
  "submitted_by" int(11) NOT NULL DEFAULT 0,
  "submitted_at" datetime DEFAULT NULL,
  "reviewed_by" int(11) NOT NULL DEFAULT 0,
  "reviewed_at" datetime DEFAULT NULL
);
CREATE UNIQUE INDEX "{prefix}_kpi_period_item_period" ON "{prefix}_kpi_period" ("item_id", "period");
CREATE INDEX "{prefix}_kpi_period_status" ON "{prefix}_kpi_period" ("status");

-- หลักฐานของผล
CREATE TABLE "{prefix}_kpi_file" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "period_id" int(11) NOT NULL,
  "file" varchar(64) NOT NULL,
  "file_name" varchar(255) NOT NULL,
  "file_size" int(11) NOT NULL DEFAULT 0,
  "created_by" int(11) NOT NULL DEFAULT 0,
  "created_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_kpi_file_period_id" ON "{prefix}_kpi_file" ("period_id");

-- แผนแก้ไขของ KPI (item_id) และแผนพัฒนารายบุคคล (member_id)
CREATE TABLE "{prefix}_kpi_action" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "cycle_id" int(11) NOT NULL,
  "item_id" int(11) NOT NULL DEFAULT 0,
  "member_id" int(11) NOT NULL DEFAULT 0,
  "topic" varchar(255) NOT NULL,
  "owner_id" int(11) NOT NULL DEFAULT 0,
  "due" date DEFAULT NULL,
  "done_at" datetime DEFAULT NULL,
  "created_by" int(11) NOT NULL DEFAULT 0,
  "created_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_kpi_action_item_id" ON "{prefix}_kpi_action" ("item_id");
CREATE INDEX "{prefix}_kpi_action_member_id" ON "{prefix}_kpi_action" ("cycle_id", "member_id");

-- คนแทนตามช่วงวันที่
CREATE TABLE "{prefix}_kpi_delegate" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "member_id" int(11) NOT NULL,
  "delegate_id" int(11) NOT NULL,
  "date_from" date NOT NULL,
  "date_to" date NOT NULL,
  "created_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_kpi_delegate_member_id" ON "{prefix}_kpi_delegate" ("member_id", "date_to");
CREATE INDEX "{prefix}_kpi_delegate_delegate_id" ON "{prefix}_kpi_delegate" ("delegate_id", "date_to");

-- ประวัติของ KPI (ค่าเดิม ค่าใหม่ ใคร เมื่อไร เพราะอะไร)
CREATE TABLE "{prefix}_kpi_history" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "item_id" int(11) NOT NULL,
  "member_id" int(11) NOT NULL DEFAULT 0,
  "action" varchar(20) NOT NULL,
  "detail" text DEFAULT NULL,
  "created_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_kpi_history_item_id" ON "{prefix}_kpi_history" ("item_id");

-- สมรรถนะ
CREATE TABLE "{prefix}_kpi_competency" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "name" varchar(200) NOT NULL,
  "definition" text DEFAULT NULL,
  "levels" text DEFAULT NULL,
  "expected" text DEFAULT NULL,
  "weight" smallint(3) NOT NULL DEFAULT 1,
  "sort_order" int(11) NOT NULL DEFAULT 0,
  "active" tinyint(1) NOT NULL DEFAULT 1
);

-- ใครประเมินใคร (360 องศา)
CREATE TABLE "{prefix}_kpi_rater" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "cycle_id" int(11) NOT NULL,
  "subject_id" int(11) NOT NULL,
  "rater_id" int(11) NOT NULL,
  "relation" varchar(11) NOT NULL,
  "status" tinyint(1) NOT NULL DEFAULT 1,
  "strength" text DEFAULT NULL,
  "improve" text DEFAULT NULL,
  "submitted_at" datetime DEFAULT NULL
);
CREATE UNIQUE INDEX "{prefix}_kpi_rater_rater" ON "{prefix}_kpi_rater" ("cycle_id", "subject_id", "rater_id");
CREATE INDEX "{prefix}_kpi_rater_rater_id" ON "{prefix}_kpi_rater" ("rater_id", "status");

-- คะแนนรายสมรรถนะของผู้ประเมินแต่ละคน (score ว่าง = ประเมินไม่ได้)
CREATE TABLE "{prefix}_kpi_rating" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "rater_row" int(11) NOT NULL,
  "competency_id" int(11) NOT NULL,
  "score" smallint(3) DEFAULT NULL
);
CREATE UNIQUE INDEX "{prefix}_kpi_rating_rating" ON "{prefix}_kpi_rating" ("rater_row", "competency_id");

-- ผลสรุปของคน/หน่วยงาน — ล็อกเมื่อปิดรอบ พร้อมสำเนารายการที่ใช้คิด
CREATE TABLE "{prefix}_kpi_score" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "cycle_id" int(11) NOT NULL,
  "unit_id" int(11) NOT NULL DEFAULT 0,
  "member_id" int(11) NOT NULL DEFAULT 0,
  "owner" varchar(20) NOT NULL,
  "kpi_score" decimal(6,2) DEFAULT NULL,
  "comp_score" decimal(6,2) DEFAULT NULL,
  "adjust" decimal(6,2) NOT NULL DEFAULT 0.00,
  "adjust_reason" varchar(500) NOT NULL DEFAULT '',
  "final" decimal(6,2) DEFAULT NULL,
  "grade" varchar(50) NOT NULL DEFAULT '',
  "coverage" smallint(3) NOT NULL DEFAULT 0,
  "detail" mediumtext DEFAULT NULL,
  "comment" text DEFAULT NULL,
  "comment_by" int(11) NOT NULL DEFAULT 0,
  "comment_at" datetime DEFAULT NULL,
  "ack_at" datetime DEFAULT NULL,
  "ack_note" varchar(500) NOT NULL DEFAULT ''
);
CREATE UNIQUE INDEX "{prefix}_kpi_score_cycle_owner" ON "{prefix}_kpi_score" ("cycle_id", "owner");

-- อุทธรณ์ผลประเมิน
CREATE TABLE "{prefix}_kpi_appeal" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "score_id" int(11) NOT NULL,
  "reason" text NOT NULL,
  "status" tinyint(1) NOT NULL DEFAULT 0,
  "answer" text DEFAULT NULL,
  "answered_by" int(11) NOT NULL DEFAULT 0,
  "answered_at" datetime DEFAULT NULL,
  "created_at" datetime NOT NULL
);
CREATE INDEX "{prefix}_kpi_appeal_score_id" ON "{prefix}_kpi_appeal" ("score_id");

-- กันเตือนเรื่องเดิมซ้ำในวันเดียวกัน
CREATE TABLE "{prefix}_kpi_notice" (
  "id" INTEGER PRIMARY KEY AUTOINCREMENT,
  "member_id" int(11) NOT NULL,
  "ref" varchar(60) NOT NULL,
  "sent_on" date NOT NULL
);
CREATE UNIQUE INDEX "{prefix}_kpi_notice_member_ref" ON "{prefix}_kpi_notice" ("member_id", "ref");

INSERT INTO "{prefix}_kpi_group" ("name") VALUES
('ผู้ปฏิบัติงาน'),
('หัวหน้างาน'),
('ผู้บริหาร');

INSERT INTO "{prefix}_kpi_competency" ("name", "definition", "expected", "weight", "sort_order", "active") VALUES
('การมุ่งผลสัมฤทธิ์', 'ตั้งใจทำงานให้ได้ตามเป้าหมายหรือเกินมาตรฐาน และหาวิธีทำให้ดีขึ้น', '{"1":3,"2":4,"3":5}', 1, 1, 1),
('การบริการที่ดี', 'ช่วยเหลือผู้รับบริการและเพื่อนร่วมงานด้วยความเต็มใจ และติดตามจนเรื่องเสร็จ', '{"1":3,"2":4,"3":4}', 1, 2, 1),
('ความเชี่ยวชาญในงาน', 'มีความรู้ที่ใช้กับงานได้จริง และเรียนรู้เพิ่มอยู่เสมอ', '{"1":3,"2":4,"3":4}', 1, 3, 1),
('ความซื่อตรงและรับผิดชอบ', 'รักษาคำพูด ทำตามกติกา และรับผิดชอบผลของงาน', '{"1":4,"2":4,"3":5}', 1, 4, 1),
('การทำงานเป็นทีม', 'รับฟัง แบ่งปันข้อมูล และช่วยให้ทีมถึงเป้าหมายร่วมกัน', '{"1":3,"2":4,"3":5}', 1, 5, 1);

INSERT INTO "{prefix}_kpi_measure" ("name", "definition", "field", "category", "unit_name", "mode", "params", "agg", "ratio", "source") VALUES
('ยอดขาย', 'ยอดขายก่อนภาษีที่ออกใบแจ้งหนี้แล้ว', 'ขาย', 'finance', 'บาท', 'up', NULL, 'sum', 0, 'ระบบบัญชี'),
('ลูกค้าใหม่', 'ลูกค้าที่ซื้อครั้งแรกในงวด', 'ขาย', 'customer', 'ราย', 'up', NULL, 'sum', 0, 'ทะเบียนลูกค้า'),
('อัตราปิดการขาย', 'จำนวนที่ปิดการขายได้ หารด้วยจำนวนที่เสนอราคา', 'ขาย', 'process', '%', 'up', NULL, 'avg', 1, 'ใบเสนอราคา'),
('ความพึงพอใจของลูกค้า', 'คะแนนเฉลี่ยจากแบบสอบถาม เต็ม 5', 'บริการ', 'customer', 'คะแนน', 'up', NULL, 'avg', 0, 'แบบสอบถาม'),
('เวลาตอบลูกค้าครั้งแรก', 'เวลาเฉลี่ยตั้งแต่รับเรื่องจนตอบครั้งแรก', 'บริการ', 'customer', 'ชั่วโมง', 'down', NULL, 'avg', 0, 'ระบบแจ้งเรื่อง'),
('ปิดเรื่องร้องเรียนทันกำหนด', 'เรื่องที่ปิดทันกำหนด หารด้วยเรื่องทั้งหมด', 'บริการ', 'process', '%', 'up', NULL, 'avg', 1, 'ทะเบียนเรื่องร้องเรียน'),
('ส่งของตรงเวลา', 'รายการที่ส่งถึงภายในวันที่นัด หารด้วยรายการทั้งหมด', 'คลังและขนส่ง', 'process', '%', 'up', NULL, 'avg', 1, 'ระบบจัดส่ง'),
('ความแม่นของสต็อก', 'รายการที่จำนวนตรงกับระบบ หารด้วยรายการที่นับ', 'คลังและขนส่ง', 'process', '%', 'up', NULL, 'avg', 1, 'ใบตรวจนับ'),
('ของเสียจากการผลิต', 'ชิ้นที่ไม่ผ่านการตรวจ หารด้วยชิ้นที่ผลิต', 'ผลิต', 'process', '%', 'down', NULL, 'avg', 1, 'รายงานตรวจคุณภาพ'),
('อุณหภูมิห้องเก็บ', 'ค่าเฉลี่ยของงวดต้องอยู่ในช่วงที่กำหนด', 'ผลิต', 'process', 'องศา', 'range', NULL, 'avg', 0, 'เครื่องบันทึกอุณหภูมิ'),
('ค่าใช้จ่ายของหน่วยงาน', 'ค่าใช้จ่ายจริงเทียบกับงบ', 'บัญชีและการเงิน', 'finance', 'บาท', 'down', NULL, 'sum', 0, 'ระบบบัญชี'),
('ปิดบัญชีทันกำหนด', 'จำนวนวันหลังสิ้นเดือนที่ปิดบัญชีเสร็จ', 'บัญชีและการเงิน', 'process', 'วัน', 'down', NULL, 'avg', 0, 'ฝ่ายบัญชี'),
('อัตราการลาออก', 'คนที่ลาออกในงวด หารด้วยจำนวนคนต้นงวด', 'บุคคล', 'people', '%', 'down', NULL, 'avg', 1, 'ทะเบียนพนักงาน'),
('ชั่วโมงอบรมต่อคน', 'ชั่วโมงอบรมทั้งหมด หารด้วยจำนวนคน', 'บุคคล', 'people', 'ชั่วโมง', 'up', NULL, 'sum', 0, 'ทะเบียนอบรม'),
('ระบบใช้งานได้ต่อเนื่อง', 'เวลาที่ระบบใช้ได้ หารด้วยเวลาทั้งหมด', 'ไอที', 'process', '%', 'up', NULL, 'avg', 1, 'ระบบเฝ้าดูเซิร์ฟเวอร์'),
('การเบิกจ่ายงบประมาณ', 'งบที่เบิกจ่ายสะสม หารด้วยงบที่ได้รับ', 'ราชการ', 'finance', '%', 'levels', '{"values":[60,80,100],"scores":[50,75,100],"smooth":1}', 'last', 1, 'ระบบ GFMIS หรือบัญชีหน่วยงาน'),
('ความสำเร็จของโครงการ', 'จำนวนขั้นที่ทำเสร็จตามแผน', 'ทั่วไป', 'process', 'ขั้น', 'step', NULL, 'last', 0, 'แผนโครงการ');
