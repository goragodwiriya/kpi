<?php
/**
 * @filesource modules/kpi/models/todo.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Todo;

use Kotchasan\Language;
use Kpi\Board\Model as Board;
use Kpi\Cycle\Model as Cycle;
use Kpi\Item\Model as Item;
use Kpi\Org\Model as Org;
use Kpi\Result\Model as Result;
use Kpi\Survey\Model as Survey;

/**
 * งานที่รอแต่ละคน — หน้าแรก ตัวเลขบนการ์ด และการเตือนประจำวันใช้รายการชุดเดียวกัน
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    /** เตือนล่วงหน้ากี่วันก่อนครบกำหนดส่งผล */
    const SOON = 3;

    /**
     * งานของทุกคนในรอบ
     *
     * @param object     $cycle
     * @param Board|null $board
     *
     * @return array member_id => [['kind', 'text', 'detail', 'url', 'late'], ...]
     */
    public static function all($cycle, $board = null)
    {
        $tasks = [];
        $add = function ($who, $kind, $text, $detail, $url, $late = false) use (&$tasks) {
            foreach ((array) $who as $id) {
                if ($id > 0) {
                    $tasks[$id][] = ['kind' => $kind, 'text' => Language::get($text), 'detail' => $detail, 'url' => $url, 'late' => $late];
                }
            }
        };
        if ($cycle->status === Cycle::OPEN) {
            self::kpi($cycle, $board ?: Board::load($cycle), $add);
            if (Survey::isOpen($cycle)) {
                self::survey($cycle, $add);
            }
        } elseif ($cycle->status === Cycle::ANNOUNCED) {
            foreach (\Kotchasan\DB::create()->select('kpi_score', [['cycle_id', $cycle->id], ['member_id', '>', 0], ['ack_at', null]], [], ['member_id']) as $row) {
                $add((int) $row->member_id, 'ack', 'See your result and confirm', $cycle->name, '/kpi-result?cycle='.$cycle->id);
            }
            $appeals = \Kpi\Evaluation\Model::waitingAppeals($cycle->id);
            foreach ($appeals as $row) {
                $add(Org::managers(), 'appeal', 'Answer an appeal', Org::name($row->member_id), '/kpi-result?cycle='.$cycle->id.'&member='.(int) $row->member_id);
            }
        }
        return $tasks;
    }

    /**
     * @param object   $cycle
     * @param Board    $board
     * @param callable $add
     */
    protected static function kpi($cycle, $board, callable $add)
    {
        $today = date('Y-m-d');
        $soon = date('Y-m-d', strtotime('+'.self::SOON.' days'));
        foreach ($board->owners as $owner) {
            $who = $owner->member_id > 0 ? $owner->member_id : Org::head($owner->unit_id);
            $url = '/kpi-card?cycle='.$cycle->id.'&owner='.$owner->key;
            if ($owner->state === 'pending') {
                $add(self::others(Org::notifyFor(Org::cardReviewer($owner->unit_id, $owner->member_id)), $who), 'approve', 'Approve targets', $owner->name, $url);
            } elseif ($owner->state === 'returned') {
                $add($who, 'fix', 'Targets were returned, fix and send again', $owner->name, $url);
            } elseif ($owner->state === 'draft') {
                $add($who, 'draft', 'Targets are not sent for approval yet', $owner->name, $url);
            }
            foreach ($owner->items as $item) {
                if ($item->status !== Item::ACTIVE || $item->skip === 1) {
                    continue;
                }
                $recorder = $item->recorder_id > 0 ? $item->recorder_id : ($item->member_id > 0 ? $item->member_id : $item->resp_id);
                $url = '/kpi-item?id='.$item->id;
                foreach (Cycle::periods($cycle, $item->freq) as $n => $period) {
                    $row = $item->rows[$n] ?? null;
                    if ($row && $row->status === Result::WAITING) {
                        $add(self::others(Org::notifyFor(Org::resultReviewer($item)), (int) $row->submitted_by), 'review', 'Review a result', $item->name.' · '.$period['label'].' · '.$owner->name, '/kpi-review?cycle='.$cycle->id);
                    } elseif ($row && $row->status === Result::RETURNED) {
                        $add($recorder, 'resend', 'A result was returned, fix and send again', $item->name.' · '.$period['label'], $url, true);
                    } elseif (!$row && $period['to'] < $today) {
                        $late = $period['due'] < $today;
                        $add($recorder, $late ? 'late' : ($period['due'] <= $soon ? 'due' : 'submit'), $late ? 'A result is overdue' : 'Send a result', $item->name.' · '.$period['label'], $url, $late);
                    }
                }
            }
        }
    }

    /**
     * @param object   $cycle
     * @param callable $add
     */
    protected static function survey($cycle, callable $add)
    {
        foreach (Survey::find([['cycle_id', $cycle->id], ['status', '!=', Survey::DONE]]) as $row) {
            if (!Org::member($row->rater_id) || !Org::member($row->subject_id)) {
                continue;
            }
            if ($row->status === Survey::INVITED) {
                $self = $row->relation === 'self';
                $add($row->rater_id, 'rate', $self ? 'Review yourself' : 'Give a 360 review', $self ? '' : Org::name($row->subject_id), '/kpi-rate?id='.$row->id, $cycle->survey_to !== null && $cycle->survey_to < date('Y-m-d'));
            } else {
                $add(self::others(Org::notifyFor(Org::supervisor($row->subject_id)), $row->subject_id), 'peers', 'Approve the reviewers chosen', Org::name($row->subject_id), '/kpi-raters?cycle='.$cycle->id.'&member='.$row->subject_id);
            }
        }
        if ($cycle->peer_mode === 'choose') {
            $chosen = [];
            foreach (Survey::find([['cycle_id', $cycle->id], ['relation', 'peer']]) as $row) {
                $chosen[$row->subject_id] = true;
            }
            foreach (array_keys(Org::members()) as $id) {
                if (!isset($chosen[$id]) && $cycle->rater_weights['peer'] > 0) {
                    $add($id, 'choose', 'Choose peers to review you', '', '/kpi-raters?cycle='.$cycle->id.'&member='.$id);
                }
            }
        }
    }

    /**
     * @param int[] $ids
     * @param int   $except
     *
     * @return int[]
     */
    protected static function others(array $ids, $except)
    {
        return array_values(array_diff(array_unique($ids), [(int) $except]));
    }

    /**
     * งานของคนหนึ่งคน เรื่องที่เลยกำหนดก่อน
     *
     * @param object|null $cycle
     * @param int         $memberId
     * @param Board|null  $board
     *
     * @return array
     */
    public static function of($cycle, $memberId, $board = null)
    {
        $tasks = $cycle ? (self::all($cycle, $board)[(int) $memberId] ?? []) : [];
        usort($tasks, function ($a, $b) {
            return $b['late'] <=> $a['late'];
        });
        return $tasks;
    }
}
