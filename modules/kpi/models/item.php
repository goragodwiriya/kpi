<?php
/**
 * @filesource modules/kpi/models/item.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Item;

use Kotchasan\Language;
use Kpi\Input\Model as Input;
use Kpi\Org\Model as Org;
use Kpi\Score\Model as Score;

/**
 * KPI ที่มอบให้หน่วยงานหรือคน — จัดเป็น "ใบ" ต่อเจ้าของ เพราะน้ำหนักทั้งใบต้องรวม 100
 *
 * ใบใหม่: ร่าง → รอเห็นชอบ → ใช้อยู่ (ตีกลับแล้วแก้ส่งใหม่ได้)
 * KPI ที่ใช้อยู่แล้ว: การแก้ไปอยู่ใน proposal จนกว่าผู้เห็นชอบจะรับ ระหว่างนั้นคะแนนยังคิดจากค่าเดิม
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    const DRAFT = 0;
    const PENDING = 1;
    const RETURNED = 2;
    const ACTIVE = 3;
    const CANCELLED = 4;

    const CATEGORIES = ['finance', 'customer', 'process', 'people', 'other'];

    /** ช่องที่มีผลต่อคะแนน แก้แล้วต้องเห็นชอบใหม่ */
    const GUARDED = ['name', 'mode', 'params', 'agg', 'ratio', 'freq', 'target', 'targets', 'weight', 'unit_name', 'skip'];

    /** จำนวน KPI ต่อใบที่เริ่มเตือน */
    const MANY = 8;

    /**
     * @return array
     */
    public static function categories()
    {
        return [
            'finance' => Language::get('Finance'),
            'customer' => Language::get('Customers'),
            'process' => Language::get('Work process'),
            'people' => Language::get('People and learning'),
            'other' => Language::get('Other')
        ];
    }

    /**
     * @return array
     */
    public static function statuses()
    {
        return [
            self::DRAFT => Language::get('Draft'),
            self::PENDING => Language::get('Waiting for Approval'),
            self::RETURNED => Language::get('Returned'),
            self::ACTIVE => Language::get('In use'),
            self::CANCELLED => Language::get('Cancelled')
        ];
    }

    /**
     * @return array
     */
    public static function modes()
    {
        return [
            'up' => Language::get('More is better'),
            'down' => Language::get('Less is better'),
            'range' => Language::get('Stay within a range'),
            'levels' => Language::get('By levels'),
            'step' => Language::get('Steps completed')
        ];
    }

    /**
     * @return array
     */
    public static function aggs()
    {
        return [
            'sum' => Language::get('Add up'),
            'avg' => Language::get('Average'),
            'last' => Language::get('Latest value'),
            'max' => Language::get('Highest value')
        ];
    }

    /**
     * ทำงานในธุรกรรมเดียว (ซ้อนกันได้ — commit/rollback ที่ชั้นนอกสุด)
     *
     * @param callable $callback
     *
     * @return mixed
     */
    public static function atomic(callable $callback)
    {
        static $depth = 0;
        $db = \Kotchasan\DB::create();
        if ($depth === 0) {
            $db->beginTransaction();
        }
        $depth++;
        try {
            $result = $callback();
            $depth--;
            if ($depth === 0) {
                $db->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            $depth--;
            if ($depth === 0) {
                $db->rollback();
            }
            throw $e;
        }
    }

    /**
     * @param int $id
     *
     * @return object|null
     */
    public static function get($id)
    {
        $row = (int) $id > 0 ? \Kotchasan\DB::create()->first('kpi_item', [['id', (int) $id]]) : null;
        return $row ? self::prepare($row) : null;
    }

    /**
     * @param array $where เงื่อนไขของ kpi_item
     *
     * @return array id => แถว เรียงตามที่สร้าง (ไม่รวมที่ยกเลิก)
     */
    public static function find(array $where)
    {
        $result = [];
        $where[] = ['status', '!=', self::CANCELLED];
        foreach (\Kotchasan\DB::create()->select('kpi_item', $where, ['orderBy' => ['id' => 'ASC']]) as $row) {
            $result[(int) $row->id] = self::prepare($row);
        }
        return $result;
    }

    /**
     * KPI ทั้งใบของหน่วยงานหรือคน
     *
     * @param int $cycleId
     * @param int $unitId
     * @param int $memberId
     *
     * @return array
     */
    public static function card($cycleId, $unitId, $memberId)
    {
        return self::find((int) $memberId > 0
            ? [['cycle_id', (int) $cycleId], ['member_id', (int) $memberId]]
            : [['cycle_id', (int) $cycleId], ['member_id', 0], ['unit_id', (int) $unitId]]);
    }

    /**
     * @param object $row
     *
     * @return object
     */
    protected static function prepare($row)
    {
        foreach (['id', 'cycle_id', 'unit_id', 'member_id', 'resp_id', 'recorder_id', 'parent_id', 'ratio', 'freq', 'status', 'skip', 'proposed'] as $name) {
            $row->$name = (int) $row->$name;
        }
        $row->target = $row->target === null ? null : (float) $row->target;
        $row->weight = (float) $row->weight;
        $row->params = Input::json($row->params);
        $row->targets = Input::json($row->targets);
        $row->proposal = Input::json($row->proposal);
        $row->owner = self::ownerKey($row->unit_id, $row->member_id);
        return $row;
    }

    /**
     * @param int $unitId
     * @param int $memberId
     *
     * @return string m<คน> หรือ u<หน่วยงาน>
     */
    public static function ownerKey($unitId, $memberId)
    {
        return (int) $memberId > 0 ? 'm'.(int) $memberId : 'u'.(int) $unitId;
    }

    /**
     * @param string $key
     *
     * @return array [unit_id, member_id] · รูปแบบผิด = [0, 0]
     */
    public static function parseOwner($key)
    {
        if (!preg_match('/^([mu])(\d{1,9})$/', (string) $key, $m)) {
            return [0, 0];
        }
        if ($m[1] === 'u') {
            return [(int) $m[2], 0];
        }
        $member = Org::member($m[2]);
        return [$member ? (int) $member->unit_id : 0, (int) $m[2]];
    }

    /**
     * @param int $unitId
     * @param int $memberId
     *
     * @return string
     */
    public static function ownerName($unitId, $memberId)
    {
        return (int) $memberId > 0 ? Org::name($memberId) : Org::unitName($unitId);
    }

    /**
     * กติกาคะแนนของ KPI
     *
     * @param object $item
     *
     * @return array
     */
    public static function rule($item)
    {
        return ['mode' => $item->mode, 'target' => $item->target, 'params' => $item->params, 'agg' => $item->agg, 'ratio' => $item->ratio, 'targets' => $item->targets];
    }

    /**
     * KPI ตามที่จะเป็นเมื่อข้อเสนอผ่าน
     *
     * @param object $item
     *
     * @return object
     */
    public static function after($item)
    {
        $after = clone $item;
        if ($item->proposed > 0) {
            foreach ($item->proposal as $name => $value) {
                $after->$name = $value;
            }
        }
        return $after;
    }

    /**
     * รายการของใบที่จะใช้จริงเมื่อข้อเสนอผ่าน
     *
     * @param array $card
     *
     * @return array
     */
    public static function planned(array $card)
    {
        return array_filter(array_map([self::class, 'after'], $card), function ($item) {
            return empty($item->cancel);
        });
    }

    /**
     * น้ำหนักรวมของใบ (ตามข้อเสนอล่าสุด)
     *
     * @param array $card
     *
     * @return float
     */
    public static function weightSum(array $card)
    {
        return round(array_sum(array_map(function ($item) {
            return $item->weight;
        }, self::planned($card))), 2);
    }

    /**
     * ข้อความเป้าหมาย
     *
     * @param object $item
     *
     * @return string
     */
    public static function targetText($item)
    {
        $unit = $item->unit_name === '' ? '' : ' '.$item->unit_name;
        $params = $item->params;
        switch ($item->mode) {
            case 'range':
                return self::num($params['low'] ?? null).' - '.self::num($params['high'] ?? null).$unit;
            case 'levels':
                return implode(' / ', array_map([self::class, 'num'], $params['values'] ?? [])).$unit;
            case 'down':
                return Language::get('Not over').' '.self::num($item->target).$unit;
        }
        return self::num($item->target).$unit;
    }

    /**
     * @param mixed $value
     *
     * @return string
     */
    public static function num($value)
    {
        if ($value === null || $value === '') {
            return '-';
        }
        $text = number_format((float) $value, 2);
        return strpos($text, '.') === false ? $text : rtrim(rtrim($text, '0'), '.');
    }

    /**
     * ตรวจกติกาคะแนน
     *
     * @param array $data
     *
     * @return array ช่อง => ข้อความผิดพลาด
     */
    public static function check(array $data)
    {
        $errors = [];
        $params = $data['params'];
        switch ($data['mode']) {
            case 'up':
            case 'step':
                if ($data['target'] === null || $data['target'] <= 0) {
                    $errors['target'] = Language::get('Enter a number above 0');
                }
                break;
            case 'down':
                if ($data['target'] === null) {
                    $errors['target'] = Language::get('Please fill in');
                } elseif (!isset($params['worst']) || $params['worst'] <= $data['target']) {
                    $errors['worst'] = Language::get('Must be above the target');
                }
                break;
            case 'range':
                if (!isset($params['low'], $params['high']) || $params['high'] < $params['low']) {
                    $errors['high'] = Language::get('Enter the lowest and highest value');
                }
                break;
            case 'levels':
                $values = $params['values'] ?? [];
                $scores = $params['scores'] ?? [];
                $n = count($values);
                $sorted = $values;
                $down = $n > 1 && $values[$n - 1] < $values[0];
                $down ? rsort($sorted) : sort($sorted);
                if ($n < 2 || $n !== count($scores)) {
                    $errors['levels'] = Language::get('Enter at least 2 levels');
                } elseif ($sorted !== $values || count(array_unique($values)) !== $n) {
                    $errors['levels'] = Language::get('The levels must run in one direction');
                } else {
                    $ordered = $scores;
                    sort($ordered);
                    if ($ordered !== $scores) {
                        $errors['levels'] = Language::get('The score of a higher level must not be lower');
                    }
                }
                break;
            default:
                $errors['mode'] = Language::get('Please select from the list');
        }
        return $errors;
    }

    /**
     * ข้อควรทบทวนของใบ — เตือนโดยไม่ห้าม
     *
     * @param array $card
     *
     * @return string[]
     */
    public static function advice(array $card)
    {
        $items = self::planned($card);
        $result = [];
        if (count($items) > self::MANY) {
            $result[] = Language::get('More than 8 KPIs. Fewer KPIs are easier to focus on.');
        }
        $loose = array_filter($items, function ($item) {
            return $item->parent_id === 0 && Org::unit($item->unit_id) && ($item->member_id > 0 || Org::unit($item->unit_id)->parent_id > 0);
        });
        if ($loose) {
            $result[] = Language::get('Not linked to a KPI above').': '.implode(', ', array_map(function ($item) {
                return $item->name;
            }, $loose));
        }
        return $result;
    }

    /**
     * บันทึก KPI (ร่าง หรือข้อเสนอแก้ของ KPI ที่ใช้อยู่)
     *
     * @param object|null $item
     * @param array       $data คอลัมน์ (params/targets เป็น array)
     * @param int         $by
     *
     * @return int
     */
    public static function save($item, array $data, $by)
    {
        $db = \Kotchasan\DB::create();
        $now = date('Y-m-d H:i:s');
        if (!$item) {
            $id = (int) $db->insert('kpi_item', self::pack($data) + ['status' => self::DRAFT, 'created_by' => (int) $by, 'created_at' => $now, 'updated_at' => $now]);
            self::log($id, $by, 'create', $data['name']);
            return $id;
        }
        if ($item->status !== self::ACTIVE) {
            // แก้ตอนรอเห็นชอบ = ดึงกลับมาเป็นร่าง
            $db->update('kpi_item', [['id', $item->id]], self::pack($data) + ['status' => $item->status === self::PENDING ? self::DRAFT : $item->status, 'updated_at' => $now]);
            return $item->id;
        }
        $proposal = $item->proposed > 0 ? $item->proposal : [];
        $direct = [];
        foreach ($data as $name => $value) {
            if (!in_array($name, self::GUARDED, true)) {
                $direct[$name] = $value;
            } elseif ($item->$name == $value) {
                unset($proposal[$name]);
            } else {
                $proposal[$name] = $value;
            }
        }
        $db->update('kpi_item', [['id', $item->id]], self::pack($direct) + [
            'proposal' => $proposal ? json_encode($proposal, JSON_UNESCAPED_UNICODE) : null,
            'proposed' => $proposal ? 1 : 0,
            'updated_at' => $now
        ]);
        return $item->id;
    }

    /**
     * @param array $data
     *
     * @return array
     */
    protected static function pack(array $data)
    {
        foreach (['params', 'targets'] as $name) {
            if (array_key_exists($name, $data) && is_array($data[$name])) {
                $data[$name] = $data[$name] ? json_encode($data[$name], JSON_UNESCAPED_UNICODE) : null;
            }
        }
        return $data;
    }

    /**
     * ตั้งน้ำหนักทั้งใบให้รวม 100 ตามสัดส่วนเดิม
     *
     * @param array $card
     * @param int   $by
     * @param int   $newId KPI ที่เพิ่งเพิ่ม: ได้น้ำหนักส่วนที่ยังเหลือ ถ้าไม่เหลือจึงแบ่งใหม่ทั้งใบ
     */
    public static function spread(array $card, $by, $newId = 0)
    {
        $items = self::planned($card);
        $weights = [];
        foreach ($items as $id => $item) {
            $weights[$id] = $item->weight;
        }
        if (isset($weights[$newId])) {
            unset($weights[$newId]);
            $sum = array_sum($weights);
            if ($weights && $sum < 100) {
                self::save($card[$newId], ['weight' => round(100 - $sum, 2)], $by);
                return;
            }
            $weights[$newId] = $weights ? ($sum > 0 ? $sum : 1) / count($weights) : 100;
            ksort($weights);
        }
        foreach (Score::spread($weights) as $id => $weight) {
            if ($items[$id]->weight != $weight) {
                self::save($card[$id], ['weight' => (float) $weight], $by);
            }
        }
    }

    /**
     * ลบร่าง หรือเสนอเลิกใช้ KPI ที่ใช้อยู่
     *
     * @param object $item
     * @param int    $by
     */
    public static function remove($item, $by)
    {
        $db = \Kotchasan\DB::create();
        if ($item->status !== self::ACTIVE) {
            $db->delete('kpi_item', [['id', $item->id]], 0);
            $db->delete('kpi_history', [['item_id', $item->id]], 0);
            $db->update('kpi_item', [['parent_id', $item->id]], ['parent_id' => 0]);
            return;
        }
        $db->update('kpi_item', [['id', $item->id]], [
            'proposal' => json_encode(['cancel' => 1] + $item->proposal, JSON_UNESCAPED_UNICODE),
            'proposed' => 1,
            'updated_at' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * ยกเลิกข้อเสนอแก้ที่ยังไม่ผ่าน
     *
     * @param object $item
     */
    public static function discard($item)
    {
        \Kotchasan\DB::create()->update('kpi_item', [['id', $item->id]], ['proposal' => null, 'proposed' => 0, 'note' => '', 'updated_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * สถานะของทั้งใบ: มีอะไรรอเห็นชอบ หรือมีร่างที่ยังไม่ส่ง
     *
     * @param array $card
     *
     * @return string pending | returned | draft | active | empty
     */
    public static function cardState(array $card)
    {
        $state = $card ? 'active' : 'empty';
        foreach ($card as $item) {
            if ($item->status === self::PENDING || $item->proposed === 2) {
                return 'pending';
            }
            if ($item->status === self::RETURNED || $item->proposed === 3) {
                $state = 'returned';
            } elseif ($state !== 'returned' && ($item->status === self::DRAFT || $item->proposed === 1)) {
                $state = 'draft';
            }
        }
        return $state;
    }

    /**
     * เหตุที่ยังส่งใบนี้ไม่ได้
     *
     * @param array $card
     *
     * @return string '' = ส่งได้
     */
    public static function blocker(array $card)
    {
        $items = self::planned($card);
        if (!$items) {
            return Language::get('Add at least one KPI first');
        }
        foreach ($items as $item) {
            $errors = self::check(['mode' => $item->mode, 'target' => $item->target, 'params' => $item->params]);
            if ($errors) {
                return $item->name.': '.reset($errors);
            }
            if ($item->weight <= 0) {
                return $item->name.': '.Language::get('Weight').' '.Language::get('Enter a number above 0');
            }
        }
        $sum = self::weightSum($card);
        return $sum === 100.0 ? '' : Language::get('The weights must add up to 100. Now').' '.self::num($sum);
    }

    /**
     * ส่งทั้งใบให้ผู้เห็นชอบ
     *
     * @param array $card
     * @param int   $by
     */
    public static function submit(array $card, $by)
    {
        self::atomic(function () use ($card, $by) {
            $db = \Kotchasan\DB::create();
            $now = date('Y-m-d H:i:s');
            foreach ($card as $item) {
                $data = [];
                if (in_array($item->status, [self::DRAFT, self::RETURNED], true)) {
                    $data = ['status' => self::PENDING];
                } elseif (in_array($item->proposed, [1, 3], true)) {
                    $data = ['proposed' => 2];
                }
                if ($data) {
                    $db->update('kpi_item', [['id', $item->id]], $data + ['note' => '', 'submitted_by' => (int) $by, 'updated_at' => $now]);
                    self::log($item->id, $by, 'submit', '');
                }
            }
        });
    }

    /**
     * เห็นชอบทั้งใบ
     *
     * @param array $card
     * @param int   $by
     */
    public static function approve(array $card, $by)
    {
        self::atomic(function () use ($card, $by) {
            $db = \Kotchasan\DB::create();
            $now = date('Y-m-d H:i:s');
            foreach ($card as $item) {
                if ($item->status !== self::ACTIVE) {
                    $db->update('kpi_item', [['id', $item->id]], ['status' => self::ACTIVE, 'note' => '', 'updated_at' => $now]);
                    self::log($item->id, $by, 'approve', Language::get('Target').' '.self::targetText($item).' · '.Language::get('Weight').' '.self::num($item->weight));
                } elseif ($item->proposed > 0) {
                    $changes = self::changes($item);
                    $data = $item->proposal;
                    if (!empty($data['cancel'])) {
                        $data = ['status' => self::CANCELLED];
                    }
                    $db->update('kpi_item', [['id', $item->id]], self::pack($data) + ['proposal' => null, 'proposed' => 0, 'note' => '', 'updated_at' => $now]);
                    self::log($item->id, $by, 'approve', implode("\n", $changes));
                }
            }
        });
    }

    /**
     * ตีกลับทั้งใบ
     *
     * @param array  $card
     * @param int    $by
     * @param string $reason
     */
    public static function giveBack(array $card, $by, $reason)
    {
        self::atomic(function () use ($card, $by, $reason) {
            $db = \Kotchasan\DB::create();
            $now = date('Y-m-d H:i:s');
            foreach ($card as $item) {
                if ($item->status === self::PENDING || $item->proposed === 2) {
                    $db->update('kpi_item', [['id', $item->id]], ($item->status === self::PENDING ? ['status' => self::RETURNED] : ['proposed' => 3]) + ['note' => $reason, 'updated_at' => $now]);
                    self::log($item->id, $by, 'return', $reason);
                }
            }
        });
    }

    /**
     * สิ่งที่เปลี่ยนในข้อเสนอ เป็นข้อความเดิม → ใหม่
     *
     * @param object $item
     *
     * @return string[]
     */
    public static function changes($item)
    {
        if ($item->proposed === 0) {
            return [];
        }
        if (!empty($item->proposal['cancel'])) {
            return [Language::get('Stop using this KPI')];
        }
        $after = self::after($item);
        $result = [];
        $pairs = [
            'Name' => [$item->name, $after->name],
            'Target' => [self::targetText($item), self::targetText($after)],
            'Weight' => [self::num($item->weight), self::num($after->weight)],
            'Scoring' => [self::modes()[$item->mode] ?? '', self::modes()[$after->mode] ?? ''],
            'Several periods' => [self::aggs()[$item->agg] ?? '', self::aggs()[$after->agg] ?? ''],
            'How often' => [self::freqText($item->freq), self::freqText($after->freq)]
        ];
        foreach ($pairs as $label => $pair) {
            if ($pair[0] !== $pair[1]) {
                $result[] = Language::get($label).': '.$pair[0].' → '.$pair[1];
            }
        }
        if ($item->skip !== (int) $after->skip) {
            $result[] = Language::get((int) $after->skip === 1 ? 'Not measured in this cycle. Its weight is shared by the others' : 'Measure again');
        }
        if (!$result) {
            $result[] = Language::get('Scoring details changed');
        }
        return $result;
    }

    /**
     * @param int $freq
     *
     * @return string
     */
    public static function freqText($freq)
    {
        $texts = [1 => 'Every month', 3 => 'Every 3 months', 6 => 'Every 6 months', 12 => 'Once a year'];
        return isset($texts[$freq]) ? Language::get($texts[$freq]) : (string) $freq;
    }

    /**
     * @param int    $itemId
     * @param int    $by
     * @param string $action create submit approve return result pass undo note plan
     * @param string $detail
     */
    public static function log($itemId, $by, $action, $detail)
    {
        \Kotchasan\DB::create()->insert('kpi_history', [
            'item_id' => (int) $itemId, 'member_id' => (int) $by, 'action' => $action, 'detail' => $detail, 'created_at' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * @param int $itemId
     *
     * @return array
     */
    public static function history($itemId)
    {
        $actions = [
            'create' => 'Created the KPI', 'submit' => 'Sent for approval', 'approve' => 'Approved', 'return' => 'Returned',
            'result' => 'Sent a result', 'pass' => 'Result passed', 'undo' => 'Result returned', 'plan' => 'Improvement plan'
        ];
        return array_map(function ($row) use ($actions) {
            return [
                'action' => $row->action,
                'text' => Language::get($actions[$row->action] ?? $row->action),
                'detail' => (string) $row->detail,
                'name' => Org::name($row->member_id),
                'created_at' => $row->created_at
            ];
        }, \Kotchasan\DB::create()->select('kpi_history', [['item_id', (int) $itemId]], ['orderBy' => ['id' => 'DESC'], 'limit' => 200]));
    }
}
