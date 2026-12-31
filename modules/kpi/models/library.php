<?php
/**
 * @filesource modules/kpi/models/library.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Library;

use Kpi\Input\Model as Input;

/**
 * คลัง KPI — แม่แบบสำหรับตั้ง KPI ใหม่ แก้แล้วไม่กระทบ KPI ที่ตั้งไปแล้ว
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    /**
     * @return array
     */
    public static function all()
    {
        return array_map([self::class, 'prepare'], \Kotchasan\DB::create()->select('kpi_measure', [], ['orderBy' => ['field' => 'ASC', 'name' => 'ASC']]));
    }

    /**
     * @param int $id
     *
     * @return object|null
     */
    public static function get($id)
    {
        $row = (int) $id > 0 ? \Kotchasan\DB::create()->first('kpi_measure', [['id', (int) $id]]) : null;
        return $row ? self::prepare($row) : null;
    }

    /**
     * @param object $row
     *
     * @return object
     */
    protected static function prepare($row)
    {
        $row->id = (int) $row->id;
        $row->ratio = (int) $row->ratio;
        $row->params = Input::json($row->params);
        return $row;
    }
}
