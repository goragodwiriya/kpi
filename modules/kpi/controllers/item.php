<?php
/**
 * @filesource modules/kpi/controllers/item.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Item;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Board\Model as Board;
use Kpi\Cycle\Model as Cycle;
use Kpi\File\Model as File;
use Kpi\Input\Model as Input;
use Kpi\Notify\Model as Notify;
use Kpi\Org\Model as Org;
use Kpi\Plan\Model as Plan;
use Kpi\Result\Model as Result;
use Kpi\Score\Model as Score;

/**
 * หน้า KPI รายตัว: กราฟ ผลรายงวด ส่งผล หลักฐาน แผนแก้ไข และประวัติ
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/item/get?id=
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function get(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $id = self::int($request->get('id'));
            $found = Model::get($id);
            $cycle = $found ? Cycle::get($found->cycle_id) : null;
            if (!$cycle || $found->status === Model::CANCELLED || !Access::canSeeItem($login, $found)) {
                return $this->missing();
            }
            $board = Board::load($cycle, [['id', $id]]);
            $item = $board->items[$id];
            $record = $cycle->status === Cycle::OPEN && $item->status === Model::ACTIVE && $item->skip === 0 && Access::canWrite($login) && Access::canRecord($login, $item);
            $files = File::of(array_map(function ($row) {
                return $row->id;
            }, $item->rows));
            $statuses = Result::statuses();
            $today = date('Y-m-d');
            $periods = [];
            $choices = [];
            $next = '';
            foreach (Cycle::periods($cycle, $item->freq) as $n => $period) {
                $row = $item->rows[$n] ?? null;
                $score = $board->periodScore($item, $n);
                $sendable = $record && $period['from'] <= $today && (!$row || $row->status !== Result::PASSED);
                if ($sendable) {
                    $choices[] = ['value' => (string) $n, 'text' => $period['label'].($row ? ' ('.$statuses[$row->status].')' : '')];
                    if ($next === '' && (!$row || $row->status === Result::RETURNED)) {
                        $next = (string) $n;
                    }
                }
                $periods[] = [
                    'n' => $n,
                    'label' => $period['label'],
                    'due' => $period['due'],
                    'target' => isset($item->targets[$n]) ? Model::num($item->targets[$n]) : '',
                    'result' => $row ? Result::text($item, $row) : '',
                    'status' => $row ? 's'.$row->status : ($period['due'] < $today ? 'late' : 'none'),
                    'status_text' => $row ? $statuses[$row->status] : ($period['to'] >= $today ? '' : Language::get($period['due'] < $today ? 'Overdue' : 'Not sent')),
                    'score' => $score,
                    'tone' => Score::tone($score),
                    'note' => $row ? (string) $row->note : '',
                    'reason' => $row ? $row->reason : '',
                    'by' => $row ? Org::name($row->submitted_by) : '',
                    'reviewer' => $row && (int) $row->reviewed_by > 0 ? Org::name($row->reviewed_by) : '',
                    'files' => $row ? ($files[$row->id] ?? []) : [],
                    'row_id' => $row ? $row->id : 0,
                    'can_undo' => $row && $row->status === Result::PASSED && $cycle->status === Cycle::OPEN && self::mayReview($login, $item, 0)
                ];
            }
            $values = [];
            foreach ($item->rows as $n => $row) {
                $values[$n] = ['value' => $row->value === null ? '' : (string) (float) $row->value, 'num' => $row->num === null ? '' : (string) (float) $row->num, 'den' => $row->den === null ? '' : (string) (float) $row->den, 'note' => (string) $row->note];
            }
            $parent = $item->parent_id > 0 ? Model::get($item->parent_id) : null;
            $edit = Access::canWrite($login) && $cycle->status < Cycle::CLOSED && Access::canEditCard($login, $item->unit_id, $item->member_id);
            $reviewer = Org::resultReviewer($item);
            return $this->page([
                'definition' => (string) $item->definition,
                'source' => $item->source,
                'mode_text' => Model::modes()[$item->mode] ?? '',
                'agg_text' => Model::aggs()[$item->agg] ?? '',
                'freq_text' => Model::freqText($item->freq),
                'explain' => self::explain($item),
                'recorder_name' => Org::name($item->recorder_id),
                'reviewer_name' => $reviewer > 0 ? Org::name($reviewer) : Language::get('KPI administrator'),
                'parent_name' => $parent && Access::canSeeItem($login, $parent) ? $parent->name : '',
                'parent_url' => $parent ? '/kpi-item?id='.$parent->id : '',
                'card_url' => '/kpi-card?cycle='.$cycle->id.'&owner='.$item->owner,
                'edit_url' => '/kpi-edit?id='.$item->id,
                'cycle_name' => $cycle->name,
                'ratio' => $item->ratio === 1,
                'unit_name' => $item->unit_name,
                'periods' => $periods,
                'charts' => count(array_filter($item->rows, function ($row) {
                    return $row->status === Result::PASSED;
                })) > 1 ? [['url' => 'api/kpi/item/chart?id='.$item->id]] : [],
                'can_send' => $record && $choices !== [],
                'period' => $next !== '' ? $next : ($choices ? $choices[0]['value'] : ''),
                'values' => $values,
                'can_edit' => $edit,
                'can_skip' => $edit && $item->status === Model::ACTIVE,
                'can_discard' => $edit && $item->proposed > 0,
                'plans' => Plan::find([['item_id', $item->id]]),
                'can_plan' => Access::canWrite($login) && $cycle->status === Cycle::OPEN && ($edit || Access::canRecord($login, $item) || Access::canReview($login, $item)),
                'today' => $today,
                'history' => Model::history($item->id)
            ] + Board::toArray($item), ['period' => $choices, 'owner_id' => Org::memberOptions(), 'plan_owner' => (string) ($item->member_id > 0 ? $item->member_id : $item->resp_id)]);
        });
    }

    /**
     * ผู้ตรวจตัวจริง คนแทน หรือผู้ดูแล KPI ที่ไม่ใช่เจ้าของผล
     *
     * @param object $login
     * @param object $item
     * @param int    $submittedBy
     *
     * @return bool
     */
    protected static function mayReview($login, $item, $submittedBy)
    {
        return Access::canWrite($login) && (Access::canReview($login, $item, $submittedBy)
            || (Access::canManage($login) && !Access::canRecord($login, $item) && (int) $submittedBy !== (int) $login->id));
    }

    /**
     * วิธีให้คะแนนเป็นข้อความ
     *
     * @param object $item
     *
     * @return string
     */
    protected static function explain($item)
    {
        $params = $item->params;
        if ($item->mode === 'down') {
            return Language::get('Score 0 at').' '.Model::num($params['worst'] ?? null).' '.$item->unit_name;
        }
        if ($item->mode === 'levels') {
            $parts = [];
            foreach ($params['values'] ?? [] as $i => $value) {
                $parts[] = Model::num($value).' = '.Model::num($params['scores'][$i] ?? null);
            }
            return implode(', ', $parts).(empty($params['smooth']) ? '' : ' ('.Language::get('in proportion between levels').')');
        }
        return '';
    }

    /**
     * GET api/kpi/item/chart?id= ผลรายงวดเทียบเป้า
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function chart(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $item = Model::get(self::int($request->get('id')));
            $cycle = $item ? Cycle::get($item->cycle_id) : null;
            if (!$cycle || !Access::canSeeItem($login, $item)) {
                return $this->missing();
            }
            $rows = Result::rows([$item->id])[$item->id] ?? [];
            $periods = Cycle::periods($cycle, $item->freq);
            $result = $target = [];
            foreach ($periods as $n => $period) {
                if (!isset($rows[$n]) || $rows[$n]->status !== Result::PASSED) {
                    continue;
                }
                $result[] = ['label' => $period['label'], 'value' => round((float) Score::value($rows[$n]), 2)];
                if ($item->target !== null && in_array($item->mode, ['up', 'down'], true)) {
                    $target[] = ['label' => $period['label'], 'value' => round($item->target * Score::expected(Model::rule($item), [$n], count($periods)), 2)];
                }
            }
            $series = [['name' => Language::get('Result'), 'data' => $result]];
            if ($target) {
                $series[] = ['name' => Language::get('Target'), 'data' => $target];
            }
            return $this->successResponse($series, 'OK');
        });
    }

    /**
     * POST api/kpi/item/send ส่งผลหนึ่งงวด (แนบหลักฐานได้)
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function send(Request $request)
    {
        return $this->write($request, function ($login) use ($request) {
            $item = Model::get(self::int($request->post('id')));
            if (!$item || !Access::canSeeItem($login, $item)) {
                return $this->missing();
            }
            $cycle = Cycle::get($item->cycle_id);
            if (!Access::canRecord($login, $item)) {
                return $this->denied();
            }
            if ($cycle->status !== Cycle::OPEN || $item->status !== Model::ACTIVE || $item->skip === 1) {
                return $this->errorResponse(Language::get('This KPI does not take results now'), 400);
            }
            $n = self::int($request->post('period'));
            $period = \Kpi\Import\Model::period($cycle, $item, $n);
            try {
                $data = \Kpi\Import\Model::values($item, $request->post('value'), $request->post('num'), $request->post('den'), (string) Input::scalar($request->post('note'))->getValue());
            } catch (\InvalidArgumentException $e) {
                return $this->formErrorResponse([$item->ratio === 1 ? 'num' : 'value' => $e->getMessage()], 400);
            }
            $files = File::uploaded($request, 'files');
            $old = Result::rows([$item->id])[$item->id][$n] ?? null;
            if (count($files) + ($old ? count(File::of([$old->id])[$old->id] ?? []) : 0) > File::MAX_FILES) {
                return $this->errorResponse(Language::get('Up to 10 files for each period'), 400);
            }
            $rowId = Result::submit($item, $n, $data, $login->id);
            foreach ($files as $file) {
                File::add($rowId, $file, $login->id);
            }
            $reviewer = Org::resultReviewer($item);
            Notify::send(Org::notifyFor($reviewer), Language::get('A KPI result is waiting for your review'), $item->name.' · '.$period['label'].' · '.Model::ownerName($item->unit_id, $item->member_id), '/kpi-review?cycle='.$cycle->id, $login->id);
            return $this->done('Sent for review');
        });
    }

    /**
     * POST api/kpi/item/removefile ลบหลักฐานของผลที่ยังไม่ผ่าน
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function removefile(Request $request)
    {
        return $this->write($request, function ($login) use ($request) {
            $file = File::get(self::int($request->post('id')));
            $row = $file ? Result::get($file->period_id) : null;
            $item = $row ? Model::get($row->item_id) : null;
            if (!$item || !Access::canRecord($login, $item)) {
                return $this->missing();
            }
            if ($row->status === Result::PASSED || Cycle::get($item->cycle_id)->status !== Cycle::OPEN) {
                return $this->errorResponse(Language::get('This result has already passed and is locked'), 400);
            }
            File::remove($file);
            Model::log($item->id, $login->id, 'result', Language::get('Removed a file').': '.$file->file_name);
            return $this->done('Deleted');
        });
    }

    /**
     * POST api/kpi/item/pass
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function pass(Request $request)
    {
        return $this->onResult($request, function ($login, $item, $row, $cycle) use ($request) {
            // เวลาที่หน้าจอเห็น — เจ้าของส่งตัวเลขใหม่ทับแล้วต้องดูใหม่ก่อนกดผ่าน
            $seen = self::line($request->post('seen'), 20);
            if ($seen !== '' && $seen !== substr((string) $row->submitted_at, 0, 19)) {
                return $this->errorResponse(Language::get('The result changed after you opened this page. Look again.'), 409);
            }
            if (!Result::pass($item, $row, $login->id)) {
                return $this->errorResponse(Language::get('This result is not waiting for review'), 409);
            }
            Notify::send($row->submitted_by, Language::get('Your KPI result passed'), $item->name.' · '.Result::label($item, $row->period), '/kpi-item?id='.$item->id, $login->id);
            return $this->done('Passed');
        });
    }

    /**
     * GET api/kpi/item/reason เปิดหน้าต่างใส่เหตุผลที่ตีกลับ
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function reason(Request $request)
    {
        return $this->read($request, function () use ($request) {
            return $this->modal('return-result', '{LNG_Return the result}', ['id' => self::int($request->get('id'))]);
        });
    }

    /**
     * POST api/kpi/item/giveback
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function giveback(Request $request)
    {
        return $this->onResult($request, function ($login, $item, $row, $cycle) use ($request) {
            $reason = self::line($request->post('reason'), 500);
            if ($reason === '') {
                return $this->formErrorResponse(['reason' => Language::get('Please fill in')], 400);
            }
            if (!Result::giveBack($item, $row, $login->id, $reason)) {
                return $this->errorResponse(Language::get('This result is not waiting for review'), 409);
            }
            Notify::send($row->submitted_by, Language::get('Your KPI result was returned'), $item->name.' · '.Result::label($item, $row->period)."\n".$reason, '/kpi-item?id='.$item->id, $login->id);
            return $this->done('Returned');
        });
    }

    /**
     * @param Request  $request
     * @param callable $callback fn($login, $item, $row, $cycle)
     *
     * @return \Kotchasan\Http\Response
     */
    protected function onResult(Request $request, callable $callback)
    {
        return $this->write($request, function ($login) use ($request, $callback) {
            $row = Result::get(self::int($request->post('id')));
            $item = $row ? Model::get($row->item_id) : null;
            if (!$item) {
                return $this->missing();
            }
            if (!self::mayReview($login, $item, $row->submitted_by)) {
                return $this->denied();
            }
            $cycle = Cycle::get($item->cycle_id);
            if ($cycle->status !== Cycle::OPEN) {
                return $this->errorResponse(Language::get('This cycle is closed'), 400);
            }
            return $callback($login, $item, $row, $cycle);
        });
    }

    /**
     * POST api/kpi/item/plan เพิ่มแผนแก้ไข
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function plan(Request $request)
    {
        return $this->write($request, function ($login) use ($request) {
            $item = Model::get(self::int($request->post('id')));
            if (!$item || !Access::canSeeItem($login, $item)) {
                return $this->missing();
            }
            if (!Access::canRecord($login, $item) && !Access::canReview($login, $item) && !Access::canEditCard($login, $item->unit_id, $item->member_id)) {
                return $this->denied();
            }
            $topic = self::line($request->post('topic'), 255);
            $due = Input::date($request->post('due'));
            $owner = self::int($request->post('owner_id'));
            $errors = [];
            if ($topic === '') {
                $errors['topic'] = Language::get('Please fill in');
            }
            if ($due === null) {
                $errors['due'] = Language::get('Invalid date');
            }
            if (!Org::member($owner)) {
                $errors['owner_id'] = Language::get('Please select from the list');
            }
            if ($errors) {
                return $this->formErrorResponse($errors, 400);
            }
            \Kotchasan\DB::create()->insert('kpi_action', ['cycle_id' => $item->cycle_id, 'item_id' => $item->id, 'topic' => $topic, 'owner_id' => $owner, 'due' => $due, 'created_by' => (int) $login->id, 'created_at' => date('Y-m-d H:i:s')]);
            Model::log($item->id, $login->id, 'plan', $topic);
            Notify::send($owner, Language::get('You have a KPI improvement plan'), $item->name.': '.$topic, '/kpi-item?id='.$item->id, $login->id);
            return $this->done();
        });
    }

    /**
     * POST api/kpi/item/plandone ทำเสร็จ / เปิดใหม่
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function plandone(Request $request)
    {
        return $this->onPlan($request, function ($plan) {
            \Kotchasan\DB::create()->update('kpi_action', [['id', (int) $plan->id]], ['done_at' => empty($plan->done_at) ? date('Y-m-d H:i:s') : null]);
            return $this->done();
        });
    }

    /**
     * POST api/kpi/item/planremove
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function planremove(Request $request)
    {
        return $this->onPlan($request, function ($plan, $login) {
            if ((int) $plan->created_by !== (int) $login->id && !Access::canManage($login)) {
                return $this->denied();
            }
            \Kotchasan\DB::create()->delete('kpi_action', [['id', (int) $plan->id]], 0);
            return $this->done('Deleted');
        });
    }

    /**
     * แผนที่ผู้ใช้นี้แก้ได้: ผู้รับผิดชอบแผน คนสร้าง หัวหน้า หรือผู้ดูแล
     *
     * @param Request  $request
     * @param callable $callback fn($plan, $login)
     *
     * @return \Kotchasan\Http\Response
     */
    protected function onPlan(Request $request, callable $callback)
    {
        return $this->write($request, function ($login) use ($request, $callback) {
            $plan = Plan::get(self::int($request->post('id')));
            if (!$plan) {
                return $this->missing();
            }
            $id = (int) $login->id;
            $item = (int) $plan->item_id > 0 ? Model::get($plan->item_id) : null;
            $head = $item ? Access::canReview($login, $item) : in_array(Org::supervisor($plan->member_id), Org::actingFor($id), true);
            if ((int) $plan->owner_id !== $id && (int) $plan->created_by !== $id && !$head && !Access::canManage($login)) {
                return $this->denied();
            }
            return $callback($plan, $login);
        });
    }
}
