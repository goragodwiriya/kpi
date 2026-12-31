<?php
/**
 * @filesource modules/kpi/controllers/sheet.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Sheet;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Cycle\Model as Cycle;
use Kpi\Evaluation\Model as Evaluation;
use Kpi\Input\Model as Input;
use Kpi\Notify\Model as Notify;
use Kpi\Org\Model as Org;
use Kpi\Plan\Model as Plan;

/**
 * ใบผลประเมินรายบุคคล: คะแนนรวม เกรด 360 องศา ความเห็นหัวหน้า แผนพัฒนา รับทราบ และอุทธรณ์
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/sheet/get?cycle=&member=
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
            if (!$cycle || !Access::canSeeMember($login, $id)) {
                return $this->page(['has_cycle' => false], ['cycle' => Cycle::options()]);
            }
            $sheet = Model::get($login, $cycle, $id);
            $write = Access::canWrite($login);
            $own = $id === (int) $login->id;
            $lead = !$own && (Access::canManage($login) || Access::isReviewer($login, Org::supervisor($id), $id));
            $announced = $cycle->status === Cycle::ANNOUNCED;
            $row = $sheet['row'];
            unset($sheet['row']);
            $appeals = [];
            $waiting = 0;
            foreach ($row && $announced ? Evaluation::appeals($row->id) : [] as $appeal) {
                $status = (int) $appeal->status;
                $waiting = $status === Evaluation::APPEAL_WAITING ? (int) $appeal->id : $waiting;
                $appeals[] = [
                    'reason' => $appeal->reason, 'created_at' => $appeal->created_at, 'answer' => (string) $appeal->answer, 'answered_at' => $appeal->answered_at, 'by' => Org::name($appeal->answered_by),
                    'status_text' => Language::get([Evaluation::APPEAL_WAITING => 'Waiting for an answer', Evaluation::APPEAL_ACCEPTED => 'Accepted', Evaluation::APPEAL_REJECTED => 'Not accepted'][$status]),
                    'tone' => [Evaluation::APPEAL_WAITING => 'watch', Evaluation::APPEAL_ACCEPTED => 'good', Evaluation::APPEAL_REJECTED => 'low'][$status]
                ];
            }
            $until = Evaluation::appealUntil($cycle);
            $people = array_filter(array_keys(Org::members()), function ($other) use ($login) {
                return Access::canSeeMember($login, $other);
            });
            return $this->page($sheet + [
                'has_cycle' => true, 'cycle' => $cycle->id, 'member' => $id, 'is_own' => $own,
                'can_comment' => $write && $lead && !$announced && $cycle->status !== Cycle::SETUP, 'can_plan' => $write && ($lead || $own), 'can_adjust' => $write && !$own && Access::canManage($login) && $cycle->status === Cycle::CLOSED && $row !== null,
                'can_ack' => $write && $own && $announced && $row && $row->ack_at === null, 'ack_at' => $row ? $row->ack_at : null, 'ack_note' => $row ? $row->ack_note : '',
                'can_appeal' => $write && $own && $announced && $row && $waiting === 0 && $until >= date('Y-m-d'), 'appeal_until' => $until,
                'can_answer' => $write && !$own && $waiting > 0 && Access::canManage($login), 'appeal_id' => $waiting, 'appeals' => $appeals, 'has_appeals' => $appeals !== [],
                'plans' => Plan::find([['cycle_id', $cycle->id], ['member_id', $id]]), 'today' => date('Y-m-d'),
                'print_url' => WEB_URL.'export.php?module=kpi&typ=sheet&cycle='.$cycle->id.'&member='.$id, 'has_choice' => count($people) > 1
            ], ['cycle' => Cycle::options(), 'member' => Org::memberOptions($people), 'owner_id' => Org::memberOptions()]);
        });
    }

    /**
     * ตรวจคำขอที่ทำกับผลของคนหนึ่งคน
     *
     * @param Request  $request
     * @param callable $callback fn($login, $cycle, $id, $row)
     *
     * @return \Kotchasan\Http\Response
     */
    protected function onSheet(Request $request, callable $callback)
    {
        return $this->write($request, function ($login) use ($request, $callback) {
            $cycle = Cycle::get(self::int($request->post('cycle')));
            $id = self::int($request->post('member'));
            if (!$cycle || !Access::canSeeMember($login, $id)) {
                return $this->missing();
            }
            return $callback($login, $cycle, $id, Evaluation::row($cycle->id, 'm'.$id));
        });
    }

    /**
     * POST api/kpi/sheet/comment ความเห็นของหัวหน้า
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function comment(Request $request)
    {
        return $this->onSheet($request, function ($login, $cycle, $id) use ($request) {
            if ($id === (int) $login->id || (!Access::canManage($login) && !Access::isReviewer($login, Org::supervisor($id), $id))) {
                return $this->denied();
            }
            if ($cycle->status === Cycle::ANNOUNCED) {
                return $this->errorResponse(Language::get('The result was announced and cannot change'), 400);
            }
            Evaluation::comment($cycle, $id, self::text($request->post('comment'), 3000), $login->id);
            return $this->done();
        });
    }

    /**
     * POST api/kpi/sheet/adjust ปรับเทียบคะแนน (หลังปิดรอบ ก่อนประกาศ)
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function adjust(Request $request)
    {
        return $this->onSheet($request, function ($login, $cycle, $id, $row) use ($request) {
            if (!Access::canManage($login) || $id === (int) $login->id) {
                return $this->denied();
            }
            if ($cycle->status !== Cycle::CLOSED || !$row) {
                return $this->errorResponse(Language::get('Scores can be adjusted after the cycle closes and before the announcement'), 400);
            }
            list($value, $errors) = self::adjustment($request);
            $reason = self::line($request->post('reason'), 500);
            if ($reason === '' && $value != 0) {
                $errors['reason'] = Language::get('Please fill in');
            }
            if ($errors) {
                return $this->formErrorResponse($errors, 400);
            }
            Evaluation::adjust($cycle, $row, $value, $reason);
            self::audit('Save', 'Adjust the score of '.Org::name($id).' by '.$value, $login->id, $row->id);
            return $this->done();
        });
    }

    /**
     * @param Request $request
     *
     * @return array [ค่า, ข้อผิดพลาด]
     */
    protected static function adjustment(Request $request)
    {
        $value = Input::number($request->post('adjust'));
        return $value === null || abs($value) > 100 ? [0, ['adjust' => Language::get('Enter a number from -100 to 100')]] : [round($value, 2), []];
    }

    /**
     * POST api/kpi/sheet/ack รับทราบผล
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function ack(Request $request)
    {
        return $this->onSheet($request, function ($login, $cycle, $id, $row) use ($request) {
            if ($id !== (int) $login->id) {
                return $this->denied();
            }
            if ($cycle->status !== Cycle::ANNOUNCED || !$row) {
                return $this->errorResponse(Language::get('The result is not announced yet'), 400);
            }
            \Kotchasan\DB::create()->update('kpi_score', [['id', $row->id], ['ack_at', null]], ['ack_at' => date('Y-m-d H:i:s'), 'ack_note' => self::line($request->post('ack_note'), 500)]);
            return $this->done('Thank you. Your confirmation was saved.');
        });
    }

    /**
     * POST api/kpi/sheet/appeal ยื่นอุทธรณ์
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function appeal(Request $request)
    {
        return $this->onSheet($request, function ($login, $cycle, $id, $row) use ($request) {
            if ($id !== (int) $login->id) {
                return $this->denied();
            }
            $until = Evaluation::appealUntil($cycle);
            if ($until === null || $until < date('Y-m-d') || !$row) {
                return $this->errorResponse(Language::get('The time to appeal has passed'), 400);
            }
            $reason = self::text($request->post('reason'), 3000);
            if ($reason === '') {
                return $this->formErrorResponse(['reason' => Language::get('Please fill in')], 400);
            }
            $db = \Kotchasan\DB::create();
            if ($db->exists('kpi_appeal', [['score_id', $row->id], ['status', Evaluation::APPEAL_WAITING]])) {
                return $this->errorResponse(Language::get('An appeal is already waiting for an answer'), 400);
            }
            $db->insert('kpi_appeal', ['score_id' => $row->id, 'reason' => $reason, 'status' => Evaluation::APPEAL_WAITING, 'created_at' => date('Y-m-d H:i:s')]);
            Notify::send(Org::managers(), Language::get('An appeal is waiting for your answer'), Org::name($id).' · '.$cycle->name, '/kpi-result?cycle='.$cycle->id.'&member='.$id, $login->id);
            return $this->done('Your appeal was sent');
        });
    }

    /**
     * POST api/kpi/sheet/answer ตอบอุทธรณ์
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function answer(Request $request)
    {
        return $this->onSheet($request, function ($login, $cycle, $id, $row) use ($request) {
            if (!Access::canManage($login) || $id === (int) $login->id) {
                return $this->denied();
            }
            if ($cycle->status !== Cycle::ANNOUNCED || !$row) {
                return $this->missing();
            }
            $accept = self::line($request->post('decision')) === 'accept';
            $errors = [];
            $value = $row->adjust;
            if ($accept) {
                list($value, $errors) = self::adjustment($request);
            }
            $answer = self::text($request->post('answer'), 500);
            if ($answer === '') {
                $errors['answer'] = Language::get('Please fill in');
            }
            if ($errors) {
                return $this->formErrorResponse($errors, 400);
            }
            if (!Evaluation::answer($cycle, $row, self::int($request->post('appeal_id')), $accept, $value, $answer, $login->id)) {
                return $this->errorResponse(Language::get('This appeal was already answered'), 409);
            }
            self::audit('Save', 'Answer the appeal of '.Org::name($id), $login->id, $row->id);
            Notify::send($id, Language::get('Your appeal was answered'), $answer, '/kpi-result?cycle='.$cycle->id, $login->id);
            return $this->done();
        });
    }

    /**
     * POST api/kpi/sheet/plan เพิ่มแผนพัฒนารายบุคคล
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function plan(Request $request)
    {
        return $this->onSheet($request, function ($login, $cycle, $id) use ($request) {
            if ($id !== (int) $login->id && !Access::canManage($login) && !Access::isReviewer($login, Org::supervisor($id), $id)) {
                return $this->denied();
            }
            $topic = self::line($request->post('topic'), 255);
            $due = Input::date($request->post('due'));
            $errors = [];
            if ($topic === '') {
                $errors['topic'] = Language::get('Please fill in');
            }
            if ($due === null) {
                $errors['due'] = Language::get('Invalid date');
            }
            if ($errors) {
                return $this->formErrorResponse($errors, 400);
            }
            \Kotchasan\DB::create()->insert('kpi_action', ['cycle_id' => $cycle->id, 'member_id' => $id, 'topic' => $topic, 'owner_id' => $id, 'due' => $due, 'created_by' => (int) $login->id, 'created_at' => date('Y-m-d H:i:s')]);
            return $this->done();
        });
    }
}
