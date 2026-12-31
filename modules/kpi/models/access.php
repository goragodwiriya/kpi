<?php
/**
 * @filesource modules/kpi/models/access.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Access;

use Gcms\Api as ApiController;
use Kpi\Org\Model as Org;

/**
 * ใครเห็นอะไร ทำอะไรได้ — หน้าจอ รายงาน ไฟล์ส่งออก และหลักฐานใช้กฎชุดนี้ชุดเดียว
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model
{
    /** ผู้ดูแล KPI: ตั้งรอบ เกณฑ์ หน่วยงาน ปิดรอบ เห็นทั้งองค์กร */
    const MANAGE = 'can_manage_kpi';
    /** ผู้บริหาร: ดูและส่งออกรายงานทั้งองค์กร รวมคะแนนรายคน */
    const VIEW = 'can_view_kpi';

    /**
     * บัญชียังใช้งานได้ (token ที่ออกก่อนถูกระงับยังไม่หมดอายุ จึงตรวจทุกคำขอ)
     *
     * @param object|null $login
     *
     * @return bool
     */
    public static function isActive($login)
    {
        return $login && ((int) $login->id === 1 || !isset($login->active) || (int) $login->active === 1);
    }

    /**
     * @param object|null $login
     *
     * @return bool
     */
    public static function canManage($login)
    {
        return self::isActive($login) && (ApiController::isAdmin($login) || ApiController::hasPermission($login, self::MANAGE));
    }

    /**
     * @param object|null $login
     *
     * @return bool
     */
    public static function canViewAll($login)
    {
        return self::canManage($login) || (self::isActive($login) && ApiController::hasPermission($login, self::VIEW));
    }

    /**
     * บันทึกข้อมูลได้ (ไม่ใช่บัญชีตัวอย่างของ demo mode)
     *
     * @param object|null $login
     *
     * @return bool
     */
    public static function canWrite($login)
    {
        return self::isActive($login) && (ApiController::isSuperAdmin($login) || ApiController::isNotDemoMode($login));
    }

    /**
     * หน่วยงานที่ผู้ใช้เห็นข้อมูลข้างใน (หัวหน้าและคนแทน: หน่วยงานตัวเองลงไป)
     *
     * @param object $login
     *
     * @return int[]
     */
    public static function units($login)
    {
        if (self::canViewAll($login)) {
            return array_keys(Org::units());
        }
        $result = [];
        foreach (Org::actingFor($login->id) as $id) {
            foreach (Org::headOf($id) as $unit) {
                $result = array_merge($result, Org::under($unit));
            }
        }
        return array_values(array_unique($result));
    }

    /**
     * เห็นคะแนนและ KPI ของคนนี้
     *
     * @param object $login
     * @param int    $memberId
     *
     * @return bool
     */
    public static function canSeeMember($login, $memberId)
    {
        $memberId = (int) $memberId;
        if ($memberId === (int) $login->id || self::canViewAll($login)) {
            return true;
        }
        $member = Org::member($memberId);
        return $member && (in_array(Org::supervisor($memberId), Org::actingFor($login->id), true) || in_array((int) $member->unit_id, self::units($login), true));
    }

    /**
     * เห็น KPI ของหน่วยงานนี้ (ทุกคนเห็นของหน่วยงานตัวเองและชั้นบนขึ้นไป)
     *
     * @param object $login
     * @param int    $unitId
     *
     * @return bool
     */
    public static function canSeeUnit($login, $unitId)
    {
        if (self::canViewAll($login) || in_array((int) $unitId, self::units($login), true)) {
            return true;
        }
        $member = Org::member($login->id);
        return $member && in_array((int) $unitId, Org::above($member->unit_id), true);
    }

    /**
     * @param object $login
     * @param object $item
     *
     * @return bool
     */
    public static function canSeeItem($login, $item)
    {
        $id = (int) $login->id;
        if ((int) $item->resp_id === $id || (int) $item->recorder_id === $id) {
            return true;
        }
        return (int) $item->member_id > 0 ? self::canSeeMember($login, $item->member_id) : self::canSeeUnit($login, $item->unit_id);
    }

    /**
     * แก้ใบ KPI ของคน/หน่วยงานนี้ได้ (เจ้าของ ผู้เห็นชอบ ผู้ดูแล)
     *
     * @param object $login
     * @param int    $unitId
     * @param int    $memberId
     *
     * @return bool
     */
    public static function canEditCard($login, $unitId, $memberId)
    {
        if (self::canManage($login)) {
            return true;
        }
        $id = (int) $login->id;
        if ((int) $memberId > 0) {
            return (int) $memberId === $id || self::isReviewer($login, Org::cardReviewer($unitId, $memberId), $memberId);
        }
        return Org::head($unitId) === $id || self::isReviewer($login, Org::cardReviewer($unitId, 0), Org::head($unitId));
    }

    /**
     * ผู้ใช้นี้ทำหน้าที่ของผู้ตรวจได้ไหม (ตัวจริง คนแทน หรือผู้ดูแลเมื่อไม่มีผู้ตรวจ) — ตรวจของตัวเองไม่ได้
     *
     * @param object $login
     * @param int    $reviewer 0 = ไม่มีผู้ตรวจในผัง
     * @param int    $owner    คนที่เรื่องนี้เป็นของเขา
     *
     * @return bool
     */
    public static function isReviewer($login, $reviewer, $owner)
    {
        if ((int) $login->id === (int) $owner) {
            return false;
        }
        if ((int) $reviewer > 0 && in_array((int) $reviewer, Org::actingFor($login->id), true)) {
            return true;
        }
        return (int) $reviewer === 0 && self::canManage($login);
    }

    /**
     * ส่งผลของ KPI นี้ได้
     *
     * @param object $login
     * @param object $item
     *
     * @return bool
     */
    public static function canRecord($login, $item)
    {
        $id = (int) $login->id;
        return (int) $item->resp_id === $id || (int) $item->recorder_id === $id || (int) $item->member_id === $id;
    }

    /**
     * ตรวจผลของ KPI นี้ได้ — คนที่ส่งผลหรือรับผิดชอบตรวจเองไม่ได้
     *
     * @param object $login
     * @param object $item
     * @param int    $submittedBy
     *
     * @return bool
     */
    public static function canReview($login, $item, $submittedBy = 0)
    {
        $owner = (int) $item->member_id > 0 ? (int) $item->member_id : (int) $item->resp_id;
        return (int) $submittedBy !== (int) $login->id && (int) $item->recorder_id !== (int) $login->id
            && self::isReviewer($login, Org::resultReviewer($item), $owner);
    }
}
