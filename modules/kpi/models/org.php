<?php
/**
 * @filesource modules/kpi/models/org.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Org;

/**
 * ผังหน่วยงาน คน หัวหน้า และคนแทน (อ่านครั้งเดียวต่อคำขอ)
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    /** @var array|null */
    protected static $units;
    /** @var array|null */
    protected static $members;
    /** @var array */
    protected static $acting = [];

    /**
     * ล้างค่าที่อ่านไว้ (หลังบันทึกผัง)
     */
    public static function reset()
    {
        self::$units = self::$members = null;
        self::$acting = [];
    }

    /**
     * หน่วยงานทั้งหมด เรียงตามผัง id => แถว (depth, path เพิ่มให้)
     *
     * @return array
     */
    public static function units()
    {
        if (self::$units === null) {
            $children = [];
            $rows = [];
            foreach (\Kotchasan\DB::create()->select('kpi_unit', [], ['orderBy' => ['sort_order' => 'ASC', 'id' => 'ASC']]) as $row) {
                $rows[(int) $row->id] = $row;
            }
            foreach ($rows as $id => $row) {
                $parent = isset($rows[(int) $row->parent_id]) ? (int) $row->parent_id : 0;
                $row->parent_id = $parent;
                $children[$parent][] = $id;
            }
            self::$units = [];
            self::walk($rows, $children, 0, 0, '');
        }
        return self::$units;
    }

    /**
     * @param array  $rows
     * @param array  $children
     * @param int    $parent
     * @param int    $depth
     * @param string $path
     */
    protected static function walk(array $rows, array $children, $parent, $depth, $path)
    {
        foreach ($children[$parent] ?? [] as $id) {
            $row = $rows[$id];
            $row->depth = $depth;
            $row->path = ($path === '' ? '' : $path.' / ').$row->name;
            self::$units[$id] = $row;
            self::walk($rows, $children, $id, $depth + 1, $row->path);
        }
    }

    /**
     * @param int $id
     *
     * @return object|null
     */
    public static function unit($id)
    {
        return self::units()[(int) $id] ?? null;
    }

    /**
     * @param int $id
     *
     * @return string
     */
    public static function unitName($id)
    {
        $unit = self::unit($id);
        return $unit ? $unit->name : '';
    }

    /**
     * หน่วยงานนี้และทุกชั้นข้างล่าง
     *
     * @param int $id
     *
     * @return int[]
     */
    public static function under($id)
    {
        $result = [(int) $id];
        foreach (self::units() as $unit) {
            // units() เรียงแม่ก่อนลูกเสมอ
            if (in_array((int) $unit->parent_id, $result, true)) {
                $result[] = (int) $unit->id;
            }
        }
        return $result;
    }

    /**
     * หน่วยงานนี้และทุกชั้นข้างบน (ใกล้สุดก่อน)
     *
     * @param int $id
     *
     * @return int[]
     */
    public static function above($id)
    {
        $result = [];
        while (($unit = self::unit($id)) && !in_array((int) $unit->id, $result, true)) {
            $result[] = (int) $unit->id;
            $id = (int) $unit->parent_id;
        }
        return $result;
    }

    /**
     * คนในระบบ KPI ที่บัญชียังใช้งาน member_id => แถว (มี name username)
     *
     * @return array
     */
    public static function members()
    {
        if (self::$members === null) {
            self::$members = [];
            foreach (static::createQuery()
                ->select('U.id', 'U.name', 'U.username', 'M.unit_id', 'M.supervisor_id', 'M.group_id', 'M.position')
                ->from('kpi_member M')
                ->join('user U', [['U.id', 'M.member_id']], 'INNER')
                ->where([['U.active', 1]])
                ->orderBy('U.name', 'ASC')
                ->fetchAll() as $row) {
                $row->name = (string) $row->name !== '' ? $row->name : $row->username;
                self::$members[(int) $row->id] = $row;
            }
        }
        return self::$members;
    }

    /**
     * @param int $id
     *
     * @return object|null
     */
    public static function member($id)
    {
        return self::members()[(int) $id] ?? null;
    }

    /**
     * ชื่อของคนคนหนึ่ง (รวมคนที่ออกไปแล้ว)
     *
     * @param int $id
     *
     * @return string
     */
    public static function name($id)
    {
        static $others = [];
        $id = (int) $id;
        if ($id === 0) {
            return '';
        }
        if ($member = self::member($id)) {
            return $member->name;
        }
        if (!isset($others[$id])) {
            $row = \Kotchasan\DB::create()->first('user', [['id', $id]], ['name', 'username']);
            $others[$id] = $row ? (string) ($row->name !== '' ? $row->name : $row->username) : '#'.$id;
        }
        return $others[$id];
    }

    /**
     * หัวหน้าของหน่วยงาน (0 = ไม่มี หรือบัญชีเลิกใช้)
     *
     * @param int $unitId
     *
     * @return int
     */
    public static function head($unitId)
    {
        $unit = self::unit($unitId);
        return $unit && self::member($unit->head_id) ? (int) $unit->head_id : 0;
    }

    /**
     * หน่วยงานที่คนนี้เป็นหัวหน้า
     *
     * @param int $memberId
     *
     * @return int[]
     */
    public static function headOf($memberId)
    {
        $result = [];
        foreach (self::units() as $id => $unit) {
            if ((int) $unit->head_id === (int) $memberId && (int) $memberId > 0) {
                $result[] = $id;
            }
        }
        return $result;
    }

    /**
     * หัวหน้าคนแรกเมื่อไล่ขึ้นจากหน่วยงานนี้ ที่ไม่ใช่คนที่ยกเว้น
     *
     * @param int   $unitId
     * @param int[] $except
     *
     * @return int
     */
    public static function headAbove($unitId, array $except)
    {
        foreach (self::above($unitId) as $id) {
            $head = self::head($id);
            if ($head > 0 && !in_array($head, $except, true)) {
                return $head;
            }
        }
        return 0;
    }

    /**
     * หัวหน้าโดยตรง: ที่ระบุไว้ → หัวหน้าหน่วยงาน → หัวหน้าชั้นบน
     *
     * @param int $memberId
     *
     * @return int 0 = ไม่มี (ผู้ดูแล KPI ทำแทน)
     */
    public static function supervisor($memberId)
    {
        $member = self::member($memberId);
        if (!$member) {
            return 0;
        }
        if ((int) $member->supervisor_id > 0 && (int) $member->supervisor_id !== (int) $memberId && self::member($member->supervisor_id)) {
            return (int) $member->supervisor_id;
        }
        return self::headAbove($member->unit_id, [(int) $memberId]);
    }

    /**
     * ลูกน้องโดยตรง
     *
     * @param int $memberId
     *
     * @return int[]
     */
    public static function subordinates($memberId)
    {
        return array_values(array_filter(array_keys(self::members()), function ($id) use ($memberId) {
            return self::supervisor($id) === (int) $memberId;
        }));
    }

    /**
     * ใครเห็นชอบเป้าของใบ KPI นี้ — คน: หัวหน้าโดยตรง · หน่วยงาน: หัวหน้าของชั้นบน
     *
     * @param int $unitId
     * @param int $memberId 0 = ใบของหน่วยงาน
     *
     * @return int
     */
    public static function cardReviewer($unitId, $memberId)
    {
        return (int) $memberId > 0 ? self::supervisor($memberId) : self::headAbove($unitId, [self::head($unitId)]);
    }

    /**
     * ใครตรวจผลของ KPI นี้ — KPI หน่วยงานที่ลูกทีมส่ง หัวหน้าหน่วยงานตรวจ · ที่หัวหน้าส่งเอง ชั้นบนตรวจ
     *
     * @param object $item
     *
     * @return int
     */
    public static function resultReviewer($item)
    {
        if ((int) $item->member_id > 0) {
            return self::supervisor($item->member_id);
        }
        return self::headAbove($item->unit_id, [(int) $item->resp_id]);
    }

    /**
     * คนที่ผู้ใช้นี้ทำหน้าที่ได้วันนี้: ตัวเองและคนที่ตั้งให้ทำแทน
     *
     * @param int $userId
     *
     * @return int[]
     */
    public static function actingFor($userId)
    {
        $userId = (int) $userId;
        if (!isset(self::$acting[$userId])) {
            $today = date('Y-m-d');
            $result = [$userId];
            foreach (\Kotchasan\DB::create()->select('kpi_delegate', [['delegate_id', $userId], ['date_from', '<=', $today], ['date_to', '>=', $today]], [], ['member_id']) as $row) {
                $result[] = (int) $row->member_id;
            }
            self::$acting[$userId] = array_values(array_unique($result));
        }
        return self::$acting[$userId];
    }

    /**
     * คนที่ต้องได้รับแจ้งเรื่องของผู้ตรวจ: ตัวจริงกับคนแทนวันนี้ · ไม่มีผู้ตรวจ = ผู้ดูแล KPI
     *
     * @param int $reviewer
     *
     * @return int[]
     */
    public static function notifyFor($reviewer)
    {
        if ((int) $reviewer === 0) {
            return self::managers();
        }
        $today = date('Y-m-d');
        $result = [(int) $reviewer];
        foreach (\Kotchasan\DB::create()->select('kpi_delegate', [['member_id', (int) $reviewer], ['date_from', '<=', $today], ['date_to', '>=', $today]], [], ['delegate_id']) as $row) {
            $result[] = (int) $row->delegate_id;
        }
        return $result;
    }

    /**
     * ผู้ดูแล KPI ทุกคน
     *
     * @return int[]
     */
    public static function managers()
    {
        $result = [];
        foreach (\Kotchasan\DB::create()->select('user', [['active', 1], ['permission', 'LIKE', '%'.\Kpi\Access\Model::MANAGE.'%']], [], ['id']) as $row) {
            $result[] = (int) $row->id;
        }
        return $result ?: [1];
    }

    /**
     * กลุ่มตำแหน่ง id => ชื่อ
     *
     * @return array
     */
    public static function groups()
    {
        $result = [];
        foreach (\Kotchasan\DB::create()->select('kpi_group', [], ['orderBy' => ['id' => 'ASC']]) as $row) {
            $result[(int) $row->id] = $row->name;
        }
        return $result;
    }

    /**
     * ตัวเลือกหน่วยงาน (ย่อหน้าตามชั้น)
     *
     * @param int[]|null $only
     *
     * @return array [['value', 'text'], ...]
     */
    public static function unitOptions($only = null)
    {
        $result = [];
        foreach (self::units() as $id => $unit) {
            if ($only === null || in_array($id, $only, true)) {
                $result[] = ['value' => (string) $id, 'text' => str_repeat('— ', $unit->depth).$unit->name];
            }
        }
        return $result;
    }

    /**
     * ตัวเลือกคน
     *
     * @param int[]|null $only
     *
     * @return array [['value', 'text'], ...]
     */
    public static function memberOptions($only = null)
    {
        $result = [];
        foreach (self::members() as $id => $member) {
            if ($only === null || in_array($id, $only, true)) {
                $result[] = ['value' => (string) $id, 'text' => $member->name];
            }
        }
        return $result;
    }
}
