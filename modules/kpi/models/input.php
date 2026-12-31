<?php
/**
 * @filesource modules/kpi/models/input.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Input;

use Kotchasan\Http\InputItem;

/**
 * บังคับอินพุตเป็นค่าเดี่ยว (scalar) และเตรียมข้อความผู้ใช้สำหรับแสดงผล
 *
 * InputItem คืนค่าเป็น array เมื่อผู้ใช้ส่ง `x[]=` มา ค่าเหล่านั้นหลุดไปถึงจุดที่คาดหวัง string
 * (TypeError → 500) ทุกอินพุตของโมดูลจึงผ่าน scalar() ก่อน: ค่าที่ไม่ใช่ scalar กลายเป็นสตริงว่าง
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Model
{
    /**
     * @param InputItem|mixed $item
     *
     * @return InputItem
     */
    public static function scalar($item)
    {
        $value = $item instanceof InputItem ? $item->getValue() : $item;
        return new InputItem(is_scalar($value) ? (string) $value : '');
    }

    /**
     * ข้อความจากผู้ใช้สำหรับส่งไปแสดงบนหน้าเว็บ — คืนค่าเดิมทุกตัวอักษร (รวม {LNG_...} ที่ผู้ใช้พิมพ์)
     *
     * เซิร์ฟเวอร์ไม่แปล JSON ที่ตอบกลับ ส่วน Now.js แปลเฉพาะที่แสดง ไม่ส่งกลับไปบันทึก — จุดที่ไม่ต้องการให้แปล
     * ใช้ translate="no" ที่เทมเพลต (ห้ามใช้ Language::trans ซึ่งแปลข้อมูลทิ้ง และไม่แทรกอักขระซ่อนในข้อมูล)
     *
     * @param string|null $text
     *
     * @return string
     */
    public static function display($text)
    {
        return (string) $text;
    }

    /**
     * ข้อความหนึ่งบรรทัด: ลบอักขระควบคุม/ความกว้างศูนย์ ยุบช่องว่าง ตัดความยาว
     *
     * @param string|null $text
     * @param int         $max
     *
     * @return string
     */
    public static function line($text, $max = 255)
    {
        $text = self::clean($text);
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        return mb_substr($text, 0, $max);
    }

    /**
     * ข้อความหลายบรรทัด (ความเห็น)
     *
     * @param string|null $text
     * @param int         $max
     *
     * @return string
     */
    public static function text($text, $max = 1000)
    {
        $text = str_replace(["\r\n", "\r"], "\n", self::clean($text, true));
        $text = preg_replace("/\n{3,}/", "\n\n", $text);
        return mb_substr(trim($text), 0, $max);
    }

    /**
     * @param string|null $text
     * @param bool        $multiline
     *
     * @return string
     */
    protected static function clean($text, $multiline = false)
    {
        $text = (string) $text;
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }
        $text = preg_replace('/[\x{200B}-\x{200F}\x{2028}\x{2029}\x{FEFF}]/u', '', $text);
        return preg_replace($multiline ? '/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', $multiline ? '' : ' ', $text);
    }

    /**
     * ตัวเลขที่ผู้ใช้พิมพ์ (มีจุลภาคคั่นหลักพันได้)
     *
     * @param mixed $item
     *
     * @return float|null null = ว่างหรือไม่ใช่ตัวเลข
     */
    public static function number($item)
    {
        $text = str_replace([',', ' '], '', trim((string) self::scalar($item)->getValue()));
        if ($text === '' || !preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $text) || abs((float) $text) >= 1e14) {
            return null;
        }
        return round((float) $text, 4);
    }

    /**
     * วันที่ Y-m-d ที่มีจริง
     *
     * @param mixed $item
     *
     * @return string|null
     */
    public static function date($item)
    {
        $text = (string) self::scalar($item)->getValue();
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $text : null;
    }

    /**
     * @param mixed $value JSON string หรือ array
     *
     * @return array
     */
    public static function json($value)
    {
        $value = is_string($value) ? json_decode($value, true) : $value;
        return is_array($value) ? $value : [];
    }
}
