<?php
/**
 * @filesource modules/kpi/models/competency.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Competency;

use Kotchasan\Language;
use Kpi\Input\Model as Input;

/**
 * สมรรถนะและระดับที่คาดหวังของแต่ละกลุ่มตำแหน่ง
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    const LEVELS = 5;

    /**
     * @param bool $activeOnly
     *
     * @return array id => แถว
     */
    public static function all($activeOnly = true)
    {
        $result = [];
        foreach (\Kotchasan\DB::create()->select('kpi_competency', $activeOnly ? [['active', 1]] : [], ['orderBy' => ['sort_order' => 'ASC', 'id' => 'ASC']]) as $row) {
            $row->id = (int) $row->id;
            $row->weight = (int) $row->weight;
            $row->levels = Input::json($row->levels);
            $row->expected = Input::json($row->expected);
            $result[$row->id] = $row;
        }
        return $result;
    }

    /**
     * คำอธิบายของแต่ละระดับ 1-5 (ไม่ได้เขียนไว้ = คำกลาง)
     *
     * @param object $row
     *
     * @return array ระดับ => ข้อความ
     */
    public static function levels($row)
    {
        $default = [
            1 => 'Rarely shown, needs close guidance',
            2 => 'Shown at times',
            3 => 'Shown regularly, meets expectations',
            4 => 'Shown clearly, helps others do it',
            5 => 'A role model for the organization'
        ];
        $result = [];
        foreach ($default as $level => $text) {
            $own = trim((string) ($row->levels[$level] ?? ''));
            $result[$level] = $own === '' ? Language::get($text) : $own;
        }
        return $result;
    }

    /**
     * ลบสมรรถนะที่ยังไม่เคยใช้ประเมิน
     *
     * @param int $id
     *
     * @return bool
     */
    public static function remove($id)
    {
        $db = \Kotchasan\DB::create();
        return !$db->exists('kpi_rating', [['competency_id', (int) $id]]) && $db->delete('kpi_competency', [['id', (int) $id]], 0) > 0;
    }
}
