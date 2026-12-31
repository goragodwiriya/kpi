<?php
/**
 * @filesource modules/kpi/models/reminder.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Reminder;

use Kotchasan\Language;
use Kpi\Cycle\Model as Cycle;
use Kpi\Todo\Model as Todo;

/**
 * เตือนงานค้าง — เรียกจาก cron วันละครั้ง (modules/kpi/tools/remind.php) หรือปุ่มเตือนในรายงาน
 * รวมทุกเรื่องของคนหนึ่งเป็นข้อความเดียว และไม่เกินวันละครั้งแม้ cron ทำงานถี่กว่านั้น
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    /** งานที่ยังไม่ถึงเวลาต้องเตือน */
    const QUIET = ['submit', 'draft'];

    /**
     * @param int[]|null $only เตือนเฉพาะคนเหล่านี้
     *
     * @return int จำนวนคนที่ถูกเตือน
     */
    public static function run($only = null)
    {
        $sent = 0;
        foreach (Cycle::all() as $cycle) {
            if ($cycle->status !== Cycle::OPEN && $cycle->status !== Cycle::ANNOUNCED) {
                continue;
            }
            foreach (Todo::all($cycle) as $memberId => $tasks) {
                $tasks = array_filter($tasks, function ($task) {
                    return !in_array($task['kind'], self::QUIET, true);
                });
                if (!$tasks || ($only !== null && !in_array($memberId, $only, true)) || !self::claim($memberId, 'cycle'.$cycle->id)) {
                    continue;
                }
                $lines = [];
                foreach (array_slice($tasks, 0, 10) as $task) {
                    $lines[] = '- '.$task['text'].($task['detail'] === '' ? '' : ': '.$task['detail']);
                }
                if (count($tasks) > 10) {
                    $lines[] = '- '.Language::get('and more').' '.(count($tasks) - 10);
                }
                \Kpi\Notify\Model::send($memberId, Language::get('KPI work waiting for you').' ('.count($tasks).')', implode("\n", $lines), '/kpi?cycle='.$cycle->id);
                $sent++;
            }
        }
        return $sent;
    }

    /**
     * จองสิทธิ์เตือนของวันนี้
     *
     * @param int    $memberId
     * @param string $ref
     *
     * @return bool
     */
    protected static function claim($memberId, $ref)
    {
        $db = \Kotchasan\DB::create();
        $today = date('Y-m-d');
        $where = [['member_id', (int) $memberId], ['ref', $ref]];
        if ($db->exists('kpi_notice', $where)) {
            return $db->update('kpi_notice', array_merge($where, [['sent_on', '<', $today]]), ['sent_on' => $today]) > 0;
        }
        try {
            $db->insert('kpi_notice', ['member_id' => (int) $memberId, 'ref' => $ref, 'sent_on' => $today]);
            return true;
        } catch (\Throwable $e) {
            // อีกโปรเซสหนึ่งจองไปก่อน (UNIQUE member_ref)
            return false;
        }
    }
}
