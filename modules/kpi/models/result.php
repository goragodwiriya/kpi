<?php
/**
 * @filesource modules/kpi/models/result.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Result;

use Kotchasan\Language;
use Kpi\Item\Model as Item;

/**
 * ผลของแต่ละงวด: ส่ง → ตรวจผ่าน / ตีกลับ — นับเป็นคะแนนเมื่อตรวจผ่านเท่านั้น
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    const WAITING = 1;
    const PASSED = 2;
    const RETURNED = 3;

    /**
     * ผลของ KPI หลายตัว
     *
     * @param int[] $itemIds
     *
     * @return array item_id => [งวด => แถว]
     */
    public static function rows(array $itemIds)
    {
        $result = [];
        foreach (array_chunk(array_values($itemIds), 500) as $ids) {
            foreach (\Kotchasan\DB::create()->select('kpi_period', [['item_id', 'IN', $ids]], ['orderBy' => ['item_id' => 'ASC', 'period' => 'ASC']]) as $row) {
                $row->id = (int) $row->id;
                $row->item_id = (int) $row->item_id;
                $row->period = (int) $row->period;
                $row->status = (int) $row->status;
                $result[$row->item_id][$row->period] = $row;
            }
        }
        return $result;
    }

    /**
     * @param int $id
     *
     * @return object|null
     */
    public static function get($id)
    {
        $row = (int) $id > 0 ? \Kotchasan\DB::create()->first('kpi_period', [['id', (int) $id]]) : null;
        if ($row) {
            foreach (['id', 'item_id', 'period', 'status', 'submitted_by'] as $name) {
                $row->$name = (int) $row->$name;
            }
        }
        return $row;
    }

    /**
     * @return array
     */
    public static function statuses()
    {
        return [
            self::WAITING => Language::get('Waiting for review'),
            self::PASSED => Language::get('Passed'),
            self::RETURNED => Language::get('Returned')
        ];
    }

    /**
     * บันทึกผลหนึ่งงวด (ส่งใหม่หลังตีกลับได้ · ที่ตรวจผ่านแล้วล็อก)
     *
     * @param object $item
     * @param int    $period
     * @param array  $data   value num den note
     * @param int    $by
     *
     * @return int id ของแถว
     *
     * @throws \InvalidArgumentException
     */
    public static function submit($item, $period, array $data, $by)
    {
        return Item::atomic(function () use ($item, $period, $data, $by) {
            $db = \Kotchasan\DB::create();
            $where = [['item_id', $item->id], ['period', (int) $period]];
            $save = $data + ['status' => self::WAITING, 'reason' => '', 'submitted_by' => (int) $by, 'submitted_at' => date('Y-m-d H:i:s'), 'reviewed_by' => 0, 'reviewed_at' => null];
            $row = $db->first('kpi_period', $where);
            if ($row) {
                if (self::change((int) $row->id, [self::WAITING, self::RETURNED], $save) === 0) {
                    throw new \InvalidArgumentException(Language::get('This result has already passed and is locked'));
                }
                $id = (int) $row->id;
            } else {
                $id = (int) $db->insert('kpi_period', $save + ['item_id' => $item->id, 'period' => (int) $period]);
            }
            Item::log($item->id, $by, 'result', self::label($item, $period).': '.self::text($item, (object) ($save + ['value' => null, 'num' => null, 'den' => null])));
            return $id;
        });
    }

    /**
     * ตรวจผ่าน
     *
     * @param object $item
     * @param object $row
     * @param int    $by
     *
     * @return bool false = มีคนตรวจไปก่อนแล้ว
     */
    public static function pass($item, $row, $by)
    {
        return Item::atomic(function () use ($item, $row, $by) {
            // submitted_at กันกรณีเจ้าของส่งตัวเลขใหม่ทับระหว่างที่ผู้ตรวจเปิดหน้าค้างไว้
            if (self::change($row->id, [self::WAITING], ['status' => self::PASSED, 'reason' => '', 'reviewed_by' => (int) $by, 'reviewed_at' => date('Y-m-d H:i:s')], [['submitted_at', $row->submitted_at]]) === 0) {
                return false;
            }
            Item::log($item->id, $by, 'pass', self::label($item, $row->period).': '.self::text($item, $row));
            return true;
        });
    }

    /**
     * ตีกลับ (รวมผลที่เคยตรวจผ่าน — ปลดล็อกให้แก้ เก็บค่าเดิมไว้ในประวัติ)
     *
     * @param object $item
     * @param object $row
     * @param int    $by
     * @param string $reason
     *
     * @return bool
     */
    public static function giveBack($item, $row, $by, $reason)
    {
        return Item::atomic(function () use ($item, $row, $by, $reason) {
            if (self::change($row->id, [self::WAITING, self::PASSED], ['status' => self::RETURNED, 'reason' => $reason, 'reviewed_by' => (int) $by, 'reviewed_at' => date('Y-m-d H:i:s')]) === 0) {
                return false;
            }
            Item::log($item->id, $by, 'undo', self::label($item, $row->period).': '.self::text($item, $row)."\n".$reason);
            return true;
        });
    }

    /**
     * เปลี่ยนแถวแบบมีเงื่อนไขสถานะเดิม
     *
     * @param int   $id
     * @param int[] $from
     * @param array $data
     * @param array $where
     *
     * @return int
     */
    protected static function change($id, array $from, array $data, array $where = [])
    {
        return \Kotchasan\DB::create()->update('kpi_period', array_merge([['id', (int) $id], ['status', 'IN', $from]], $where), $data);
    }

    /**
     * @param object $item
     * @param int    $period
     *
     * @return string
     */
    public static function label($item, $period)
    {
        $cycle = \Kpi\Cycle\Model::get($item->cycle_id);
        $periods = $cycle ? \Kpi\Cycle\Model::periods($cycle, $item->freq) : [];
        return $periods[$period]['label'] ?? (string) $period;
    }

    /**
     * ผลเป็นข้อความ
     *
     * @param object $item
     * @param object $row
     *
     * @return string
     */
    public static function text($item, $row)
    {
        $value = \Kpi\Score\Model::value($row);
        $text = Item::num($value).($item->unit_name === '' ? '' : ' '.$item->unit_name);
        return $row->den !== null ? $text.' ('.Item::num($row->num).' / '.Item::num($row->den).')' : $text;
    }
}
