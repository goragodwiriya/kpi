<?php
/**
 * @filesource modules/kpi/models/cycle.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Cycle;

use Kotchasan\Language;
use Kpi\Input\Model as Input;

/**
 * รอบ KPI กติกาของรอบ และงวดส่งผล
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    const SETUP = 0;
    const OPEN = 1;
    const CLOSED = 2;
    const ANNOUNCED = 3;

    /** ความถี่ส่งผล (เดือน) */
    const FREQS = [1, 3, 6, 12];

    /** ความสัมพันธ์ของผู้ประเมิน 360 องศา */
    const RELATIONS = ['self', 'supervisor', 'peer', 'subordinate'];

    /**
     * ชุดตั้งต้นตามประเภทองค์กร — ทุกค่าแก้ได้ในหน้ารอบ
     *
     * @return array
     */
    public static function presets()
    {
        $levels = [['ดีเด่น', 90], ['ดีมาก', 80], ['ดี', 70], ['พอใช้', 60], ['ต้องปรับปรุง', 0]];
        return [
            'business' => ['text' => Language::get('Private company'), 'cap' => 120, 'grades' => [['A', 90], ['B', 80], ['C', 70], ['D', 60], ['E', 0]],
                'comp_method' => 'max', 'weights' => [10, 50, 20, 20], 'fiscal' => false, 'mode' => 'up'],
            'government' => ['text' => Language::get('Government agency'), 'cap' => 100, 'grades' => $levels,
                'comp_method' => 'expected', 'weights' => [0, 60, 20, 20], 'fiscal' => true, 'mode' => 'levels'],
            'local' => ['text' => Language::get('Local government'), 'cap' => 100, 'grades' => $levels,
                'comp_method' => 'expected', 'weights' => [0, 60, 20, 20], 'fiscal' => true, 'mode' => 'levels']
        ];
    }

    /**
     * ค่าตั้งต้นของรอบใหม่จากชุดตั้งต้น — ครึ่งปีที่มีวันนี้อยู่
     *
     * @param string $key
     *
     * @return array คอลัมน์ของ kpi_cycle
     */
    public static function fromPreset($key)
    {
        $preset = self::presets()[$key] ?? self::presets()['business'];
        $y = (int) date('Y');
        $m = (int) date('n');
        if ($preset['fiscal']) {
            list($from, $to) = $m >= 10 ? ["$y-10-01", ($y + 1).'-03-31'] : ($m <= 3 ? [($y - 1).'-10-01', "$y-03-31"] : ["$y-04-01", "$y-09-30"]);
        } else {
            list($from, $to) = $m <= 6 ? ["$y-01-01", "$y-06-30"] : ["$y-07-01", "$y-12-31"];
        }
        return [
            'name' => self::rangeText($from, $to),
            'date_from' => $from,
            'date_to' => $to,
            'freq' => 1,
            'due_days' => 5,
            'kpi_weight' => 70,
            'cap' => $preset['cap'],
            'missing' => 'zero',
            'grades' => json_encode(array_map(function ($grade) {
                return ['name' => $grade[0], 'min' => $grade[1], 'quota' => 0];
            }, $preset['grades']), JSON_UNESCAPED_UNICODE),
            'comp_method' => $preset['comp_method'],
            'rater_weights' => json_encode(array_combine(self::RELATIONS, $preset['weights'])),
            'peer_mode' => 'auto',
            'peer_max' => 5,
            'anon_min' => 3,
            'appeal_days' => 7
        ];
    }

    /**
     * @param int $id
     *
     * @return object|null
     */
    public static function get($id)
    {
        $row = (int) $id > 0 ? \Kotchasan\DB::create()->first('kpi_cycle', [['id', (int) $id]]) : null;
        return $row ? self::prepare($row) : null;
    }

    /**
     * รอบทั้งหมด ใหม่สุดก่อน
     *
     * @return array
     */
    public static function all()
    {
        return array_map([self::class, 'prepare'], \Kotchasan\DB::create()->select('kpi_cycle', [], ['orderBy' => ['date_from' => 'DESC', 'id' => 'DESC']]));
    }

    /**
     * รอบที่กำลังดู: ที่ระบุมา → รอบที่เปิดอยู่และมีวันนี้ → รอบที่เปิดล่าสุด → รอบล่าสุด
     *
     * @param int $id
     *
     * @return object|null
     */
    public static function current($id = 0)
    {
        if ((int) $id > 0) {
            return self::get($id);
        }
        $today = date('Y-m-d');
        $best = null;
        foreach (self::all() as $cycle) {
            $rank = $cycle->status === self::OPEN ? ($cycle->date_from <= $today && $cycle->date_to >= $today ? 3 : 2) : 1;
            if (!$best || $rank > $best[0]) {
                $best = [$rank, $cycle];
            }
        }
        return $best ? $best[1] : null;
    }

    /**
     * @param object $row
     *
     * @return object
     */
    protected static function prepare($row)
    {
        foreach (['id', 'freq', 'due_days', 'status', 'kpi_weight', 'cap', 'survey', 'peer_max', 'anon_min', 'appeal_days'] as $name) {
            $row->$name = (int) $row->$name;
        }
        $row->grades = array_map(function ($grade) {
            return ['name' => (string) ($grade['name'] ?? ''), 'min' => (float) ($grade['min'] ?? 0), 'quota' => (float) ($grade['quota'] ?? 0)];
        }, Input::json($row->grades));
        $weights = Input::json($row->rater_weights);
        $row->rater_weights = [];
        foreach (self::RELATIONS as $relation) {
            $row->rater_weights[$relation] = (float) ($weights[$relation] ?? 0);
        }
        return $row;
    }

    /**
     * ตัวเลือกรอบ
     *
     * @return array
     */
    public static function options()
    {
        return array_map(function ($cycle) {
            return ['value' => (string) $cycle->id, 'text' => $cycle->name];
        }, self::all());
    }

    /**
     * @return array
     */
    public static function statuses()
    {
        return [
            self::SETUP => Language::get('Being set up'),
            self::OPEN => Language::get('Open'),
            self::CLOSED => Language::get('Closed, not announced'),
            self::ANNOUNCED => Language::get('Announced')
        ];
    }

    /**
     * จำนวนเดือนของรอบ
     *
     * @param object $cycle
     *
     * @return int
     */
    public static function months($cycle)
    {
        list($y1, $m1) = array_map('intval', explode('-', $cycle->date_from));
        list($y2, $m2) = array_map('intval', explode('-', $cycle->date_to));
        return ($y2 - $y1) * 12 + $m2 - $m1 + 1;
    }

    /**
     * งวดส่งผลของความถี่นี้
     *
     * @param object $cycle
     * @param int    $freq  เดือนต่องวด
     *
     * @return array งวด => ['n', 'from', 'to', 'due', 'label']
     */
    public static function periods($cycle, $freq)
    {
        static $cache = [];
        $key = $cycle->date_from.$cycle->date_to.$cycle->due_days.'/'.$freq.Language::name();
        if (!isset($cache[$key])) {
            $months = self::months($cycle);
            list($y, $m) = array_map('intval', explode('-', $cycle->date_from));
            $result = [];
            for ($n = 1; ($n - 1) * $freq < $months; $n++) {
                $from = mktime(0, 0, 0, $m + ($n - 1) * $freq, 1, $y);
                $to = mktime(0, 0, 0, $m + min($n * $freq, $months), 0, $y);
                $result[$n] = [
                    'n' => $n,
                    'from' => date('Y-m-d', $from),
                    'to' => date('Y-m-d', $to),
                    'due' => date('Y-m-d', mktime(0, 0, 0, (int) date('n', $to), (int) date('j', $to) + $cycle->due_days, (int) date('Y', $to))),
                    'label' => self::rangeText(date('Y-m-d', $from), date('Y-m-d', $to))
                ];
            }
            $cache[$key] = $result;
        }
        return $cache[$key];
    }

    /**
     * ช่วงเดือนเป็นข้อความ เช่น ม.ค. - มี.ค. 2570
     *
     * @param string $from
     * @param string $to
     *
     * @return string
     */
    public static function rangeText($from, $to)
    {
        list($y1, $m1) = array_map('intval', explode('-', $from));
        list($y2, $m2) = array_map('intval', explode('-', $to));
        $offset = (int) Language::get('YEAR_OFFSET');
        $end = Language::get('MONTH_SHORT', null, $m2).' '.($y2 + $offset);
        if ($y1 === $y2 && $m1 === $m2) {
            return $end;
        }
        return Language::get('MONTH_SHORT', null, $m1).($y1 === $y2 ? '' : ' '.($y1 + $offset)).' - '.$end;
    }

    /**
     * @param int   $id
     * @param array $data
     *
     * @return int
     */
    public static function save($id, array $data)
    {
        $db = \Kotchasan\DB::create();
        if ((int) $id > 0) {
            $db->update('kpi_cycle', [['id', (int) $id]], $data);
            return (int) $id;
        }
        return (int) $db->insert('kpi_cycle', $data + ['created_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * ลบรอบที่ยังไม่มี KPI
     *
     * @param int $id
     *
     * @return bool
     */
    public static function remove($id)
    {
        $db = \Kotchasan\DB::create();
        if ($db->exists('kpi_item', [['cycle_id', (int) $id]]) || $db->exists('kpi_rater', [['cycle_id', (int) $id]])) {
            return false;
        }
        return $db->delete('kpi_cycle', [['id', (int) $id]], 0) > 0;
    }

    /**
     * คัดลอก KPI ที่ใช้อยู่ของอีกรอบมาเป็นร่างของรอบนี้ (ไม่เอาผล)
     *
     * @param object $from
     * @param object $to
     * @param int    $by
     *
     * @return int จำนวน KPI
     */
    public static function copyItems($from, $to, $by)
    {
        return \Kpi\Item\Model::atomic(function () use ($from, $to, $by) {
            $db = \Kotchasan\DB::create();
            $now = date('Y-m-d H:i:s');
            $map = [];
            $rows = $db->select('kpi_item', [['cycle_id', $from->id], ['status', \Kpi\Item\Model::ACTIVE]], ['orderBy' => ['id' => 'ASC']]);
            foreach ($rows as $row) {
                $owner = (int) $row->member_id > 0 ? \Kpi\Org\Model::member($row->member_id) : \Kpi\Org\Model::unit($row->unit_id);
                if (!$owner) {
                    continue;
                }
                $data = (array) $row;
                unset($data['id']);
                $map[(int) $row->id] = (int) $db->insert('kpi_item', [
                    'cycle_id' => $to->id, 'status' => \Kpi\Item\Model::DRAFT, 'skip' => 0, 'proposal' => null, 'proposed' => 0, 'note' => '', 'targets' => null,
                    'submitted_by' => 0, 'created_by' => (int) $by, 'created_at' => $now, 'updated_at' => $now
                ] + $data);
            }
            foreach ($rows as $row) {
                if (isset($map[(int) $row->id])) {
                    $db->update('kpi_item', [['id', $map[(int) $row->id]]], ['parent_id' => $map[(int) $row->parent_id] ?? 0]);
                }
            }
            return count($map);
        });
    }
}
