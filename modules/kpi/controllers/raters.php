<?php
/**
 * @filesource modules/kpi/controllers/raters.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Raters;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Cycle\Model as Cycle;
use Kpi\Notify\Model as Notify;
use Kpi\Org\Model as Org;
use Kpi\Survey\Model as Survey;

/**
 * ผู้ประเมินของคนหนึ่งคน: เจ้าตัวเสนอเพื่อนร่วมงาน หัวหน้าหรือผู้ดูแลเห็นชอบ เพิ่ม และเอาออก
 * สถานะ "ส่งแล้ว" เห็นได้ แต่คะแนนของผู้ประเมินแต่ละคนไม่มีใครเปิดดูได้
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/raters/get?cycle=&member=
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function get(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $cycle = $this->cycle($request);
            $id = self::int($request->get('member')) ?: (int) $login->id;
            if (!$cycle || !Org::member($id) || !Access::canSeeMember($login, $id)) {
                return $this->missing();
            }
            $lead = self::isLead($login, $id);
            $own = $id === (int) $login->id;
            $open = Survey::isOpen($cycle) && Access::canWrite($login);
            $relations = Survey::relations();
            $rows = [];
            $proposed = 0;
            $used = [$id => true];
            foreach (Survey::find([['cycle_id', $cycle->id], ['subject_id', $id]]) as $row) {
                $used[$row->rater_id] = true;
                $proposed += $row->status === Survey::PROPOSED ? 1 : 0;
                if ($own && !$lead && $row->relation !== 'peer') {
                    continue;
                }
                $rows[] = [
                    'id' => $row->id, 'name' => Org::name($row->rater_id), 'relation' => $relations[$row->relation],
                    // เจ้าตัวไม่ต้องรู้ว่าเพื่อนคนไหนส่งแล้ว
                    'status_text' => $row->status === Survey::PROPOSED ? Language::get('Waiting for the supervisor') : ($own ? Language::get('Invited') : Language::get($row->status === Survey::DONE ? 'Sent' : 'Not sent')),
                    'proposed' => $row->status === Survey::PROPOSED, 'done' => !$own && $row->status === Survey::DONE,
                    'can_remove' => $open && $row->status !== Survey::DONE && $row->relation !== 'self' && ($lead || ($own && $row->status === Survey::PROPOSED))
                ];
            }
            $others = array_filter(array_keys(Org::members()), function ($other) use ($used) {
                return !isset($used[$other]);
            });
            $relationOptions = [];
            foreach ($lead ? ['peer', 'subordinate', 'supervisor'] : ['peer'] as $relation) {
                $relationOptions[$relation] = $relations[$relation];
            }
            return $this->page([
                'cycle' => $cycle->id, 'member' => $id, 'name' => Org::name($id), 'is_own' => $own, 'rows' => $rows,
                'can_add' => $open && ($lead || ($own && $cycle->peer_mode === 'choose')), 'can_approve' => $open && $lead && $proposed > 0, 'proposed' => $proposed, 'peer_max' => $cycle->peer_max,
                'relation' => 'peer', 'rater_id' => '', 'open' => Survey::isOpen($cycle)
            ], ['rater_id' => self::withEmpty(Org::memberOptions($others), 'Please select'), 'relation' => self::options($relationOptions)]);
        });
    }

    /**
     * หัวหน้าโดยตรง คนแทน หรือผู้ดูแล (ไม่ใช่เจ้าตัว)
     *
     * @param object $login
     * @param int    $memberId
     *
     * @return bool
     */
    protected static function isLead($login, $memberId)
    {
        return (int) $login->id !== (int) $memberId && (Access::canManage($login) || Access::isReviewer($login, Org::supervisor($memberId), $memberId));
    }

    /**
     * @param Request  $request
     * @param callable $callback fn($login, $cycle, $id, $lead)
     *
     * @return \Kotchasan\Http\Response
     */
    protected function onMember(Request $request, callable $callback)
    {
        return $this->write($request, function ($login) use ($request, $callback) {
            $cycle = Cycle::get(self::int($request->post('cycle')));
            $id = self::int($request->post('member'));
            if (!$cycle || !Org::member($id) || !Access::canSeeMember($login, $id)) {
                return $this->missing();
            }
            if (!Survey::isOpen($cycle)) {
                return $this->errorResponse(Language::get('360 reviews are not open'), 400);
            }
            return $callback($login, $cycle, $id, self::isLead($login, $id));
        });
    }

    /**
     * POST api/kpi/raters/add
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function add(Request $request)
    {
        return $this->onMember($request, function ($login, $cycle, $id, $lead) use ($request) {
            $rater = self::int($request->post('rater_id'));
            $relation = self::line($request->post('relation'), 11);
            if (!Org::member($rater) || $rater === $id) {
                return $this->formErrorResponse(['rater_id' => Language::get('Please select from the list')], 400);
            }
            if (!$lead) {
                if ($cycle->peer_mode !== 'choose' || $id !== (int) $login->id) {
                    return $this->denied();
                }
                $relation = 'peer';
                if (count(Survey::find([['cycle_id', $cycle->id], ['subject_id', $id], ['relation', 'peer']])) >= $cycle->peer_max) {
                    return $this->formErrorResponse(['rater_id' => Language::get('You have chosen the highest number of peers')], 400);
                }
            }
            if (!in_array($relation, ['peer', 'subordinate', 'supervisor'], true)) {
                return $this->formErrorResponse(['relation' => Language::get('Please select from the list')], 400);
            }
            if (!Survey::add($cycle, $id, $rater, $relation, $lead ? Survey::INVITED : Survey::PROPOSED)) {
                return $this->formErrorResponse(['rater_id' => Language::get('This person is already on the list')], 400);
            }
            if ($lead) {
                Notify::send($rater, Language::get('You have a 360 review to give'), Org::name($id), '/kpi-survey?cycle='.$cycle->id, $login->id);
            }
            return $this->done('Added');
        });
    }

    /**
     * POST api/kpi/raters/remove
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function remove(Request $request)
    {
        return $this->write($request, function ($login) use ($request) {
            $row = Survey::get(self::int($request->post('id')));
            if (!$row || $row->relation === 'self' || !Survey::isOpen(Cycle::get($row->cycle_id))) {
                return $this->missing();
            }
            if (!self::isLead($login, $row->subject_id) && !($row->subject_id === (int) $login->id && $row->status === Survey::PROPOSED)) {
                return $this->denied();
            }
            return Survey::remove($row->id) ? $this->done('Removed') : $this->errorResponse(Language::get('This review was already sent'), 400);
        });
    }

    /**
     * POST api/kpi/raters/approve เห็นชอบรายชื่อที่เสนอทั้งหมด
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function approve(Request $request)
    {
        return $this->onMember($request, function ($login, $cycle, $id, $lead) {
            if (!$lead) {
                return $this->denied();
            }
            $raters = array_map(function ($row) {
                return $row->rater_id;
            }, Survey::find([['cycle_id', $cycle->id], ['subject_id', $id], ['status', Survey::PROPOSED]]));
            \Kotchasan\DB::create()->update('kpi_rater', [['cycle_id', $cycle->id], ['subject_id', $id], ['status', Survey::PROPOSED]], ['status' => Survey::INVITED]);
            Notify::send($raters, Language::get('You have a 360 review to give'), Org::name($id), '/kpi-survey?cycle='.$cycle->id, $login->id);
            return $this->done('Approved');
        });
    }
}
