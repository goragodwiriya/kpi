<?php
/**
 * @filesource modules/kpi/models/notify.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Notify;

use Kotchasan\Language;

/**
 * แจ้งเรื่อง KPI ทางอีเมล LINE หรือ Telegram ที่สมาชิกผูกไว้
 * ส่งไม่สำเร็จไม่กระทบงานที่ทำอยู่ (เขียนลง error log)
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    /**
     * @param int[]|int $ids
     * @param string    $subject
     * @param string    $message
     * @param string    $path    เส้นทางในเว็บ เช่น /kpi-review
     * @param int       $except  ไม่แจ้งคนที่เป็นคนทำเอง
     */
    public static function send($ids, $subject, $message, $path, $except = 0)
    {
        if (isset(self::$cfg->kpi_notify) && !self::$cfg->kpi_notify) {
            return;
        }
        $url = rtrim(\Gcms\Api::siteUrl(), '/').'/'.ltrim($path, '/');
        foreach (array_unique(array_map('intval', (array) $ids)) as $id) {
            if ($id === 0 || $id === (int) $except) {
                continue;
            }
            try {
                $user = \Kotchasan\DB::create()->first('user', [['id', $id], ['active', 1]], ['username', 'line_uid', 'telegram_id']);
                if (!$user) {
                    continue;
                }
                $text = $subject.($message === '' ? '' : "\n".$message)."\n".$url;
                if (!empty($user->line_uid) && !empty(self::$cfg->line_channel_access_token)) {
                    \Gcms\Line::sendTo($user->line_uid, $text);
                }
                if (!empty($user->telegram_id) && !empty(self::$cfg->telegram_bot_token)) {
                    \Gcms\Telegram::sendTo($user->telegram_id, $text);
                }
                if (!empty($user->username) && filter_var($user->username, FILTER_VALIDATE_EMAIL) && !empty(self::$cfg->noreply_email)) {
                    \Index\Email\Model::sendTemplate([
                        'to' => $user->username,
                        'subject' => $subject,
                        'body' => nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')),
                        'headerTitle' => $subject,
                        'buttonUrl' => $url,
                        'buttonLabel' => Language::get('Open')
                    ]);
                }
            } catch (\Throwable $e) {
                error_log('kpi notify: '.$e->getMessage());
            }
        }
    }
}
