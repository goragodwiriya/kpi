<?php
/**
 * @filesource modules/kpi/models/plan.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Plan;

use Kpi\Org\Model as Org;

/**
 * แผนแก้ไขของ KPI และแผนพัฒนารายบุคคล (ตารางเดียวกัน kpi_action)
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    /**
     * @param array $where
     *
     * @return array
     */
    public static function find(array $where)
    {
        $today = date('Y-m-d');
        return array_map(function ($row) use ($today) {
            return [
                'id' => (int) $row->id,
                'item_id' => (int) $row->item_id,
                'member_id' => (int) $row->member_id,
                'topic' => $row->topic,
                'owner_id' => (int) $row->owner_id,
                'owner_name' => Org::name($row->owner_id),
                'due' => $row->due,
                'done' => !empty($row->done_at),
                'late' => empty($row->done_at) && $row->due !== null && $row->due < $today
            ];
        }, \Kotchasan\DB::create()->select('kpi_action', $where, ['orderBy' => ['id' => 'ASC']]));
    }

    /**
     * @param int $id
     *
     * @return object|null
     */
    public static function get($id)
    {
        return (int) $id > 0 ? \Kotchasan\DB::create()->first('kpi_action', [['id', (int) $id]]) : null;
    }
}
