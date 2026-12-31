<?php
/**
 * @filesource modules/kpi/controllers/survey.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Survey;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Cycle\Model as Cycle;
use Kpi\Input\Model as Input;
use Kpi\Notify\Model as Notify;
use Kpi\Org\Model as Org;

/**
 * รอบประเมิน 360 องศา: แบบประเมินที่ฉันต้องทำ ผู้ประเมินของแต่ละคน และการเปิดปิดรอบ (ผู้ดูแล)
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/survey/get?cycle=
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function get(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $cycle = $this->cycle($request);
            $manage = Access::canManage($login);
            $relations = Model::relations();
            $mine = [];
            $people = [];
            $done = $all = 0;
            if ($cycle) {
                $open = Model::isOpen($cycle);
                foreach (Model::find([['cycle_id', $cycle->id], ['rater_id', (int) $login->id], ['status', '!=', Model::PROPOSED]]) as $row) {
                    $mine[] = ['url' => '/kpi-rate?id='.$row->id, 'name' => Org::name($row->subject_id), 'relation' => $relations[$row->relation], 'done' => $row->status === Model::DONE, 'can_open' => $open, 'is_self' => $row->relation === 'self'];
                }
                usort($mine, function ($a, $b) {
                    return [$a['done'], !$a['is_self'], $a['name']] <=> [$b['done'], !$b['is_self'], $b['name']];
                });
                $counts = [];
                foreach (Model::find([['cycle_id', $cycle->id]]) as $row) {
                    $counts[$row->subject_id] = ($counts[$row->subject_id] ?? []) + ['all' => 0, 'done' => 0, 'proposed' => 0];
                    if ($row->status === Model::PROPOSED) {
                        $counts[$row->subject_id]['proposed']++;
                        continue;
                    }
                    $counts[$row->subject_id]['all']++;
                    $counts[$row->subject_id]['done'] += $row->status === Model::DONE ? 1 : 0;
                    $all++;
                    $done += $row->status === Model::DONE ? 1 : 0;
                }
                foreach (Org::members() as $id => $member) {
                    $own = $id === (int) $login->id;
                    if ($own ? $cycle->peer_mode === 'choose' : Access::canSeeMember($login, $id)) {
                        $count = $counts[$id] ?? ['all' => 0, 'done' => 0, 'proposed' => 0];
                        $people[] = $count + ['name' => $member->name, 'unit' => Org::unitName($member->unit_id), 'width' => $count['all'] > 0 ? (int) round($count['done'] * 100 / $count['all']) : 0, 'url' => '/kpi-raters?cycle='.$cycle->id.'&member='.$id];
                    }
                }
            }
            $states = [Model::NOT_STARTED => 'Not started', Model::RUNNING => 'Open for reviews', Model::ENDED => 'Ended'];
            return $this->page([
                'has_cycle' => (bool) $cycle, 'cycle_id' => $cycle ? (string) $cycle->id : '', 'used' => $cycle && $cycle->kpi_weight < 100, 'state' => $cycle ? $cycle->survey : 0, 'state_text' => $cycle ? Language::get($states[$cycle->survey]) : '',
                'until' => $cycle ? $cycle->survey_to : null, 'mine' => $mine, 'people' => $people, 'done' => $done, 'all' => $all, 'can_manage' => $manage, 'anon_min' => $cycle ? $cycle->anon_min : 3,
                'can_start' => $manage && $cycle && $cycle->status === Cycle::OPEN && $cycle->kpi_weight < 100, 'can_end' => $manage && Model::isOpen($cycle),
                'until_default' => $cycle && $cycle->survey_to ? $cycle->survey_to : date('Y-m-d', strtotime('+14 days'))
            ], ['cycle' => Cycle::options()]);
        });
    }

    /**
     * POST api/kpi/survey/start เปิดรับประเมิน (หรือเลื่อนวันและเติมผู้ประเมินที่ขาด)
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function start(Request $request)
    {
        return $this->manage($request, function ($login, $cycle) use ($request) {
            $until = Input::date($request->post('until'));
            if ($until === null || $until < date('Y-m-d')) {
                return $this->formErrorResponse(['until' => Language::get('Choose today or a later day')], 400);
            }
            if ($cycle->status !== Cycle::OPEN || $cycle->kpi_weight >= 100) {
                return $this->errorResponse(Language::get('Open the cycle and give competencies a weight first'), 400);
            }
            if (!\Kpi\Competency\Model::all()) {
                return $this->errorResponse(Language::get('Add at least one competency first'), 400);
            }
            $first = $cycle->survey !== Model::RUNNING;
            $added = Model::start($cycle, $until);
            self::audit('Save', 'Open 360 reviews of '.$cycle->name.', '.$added.' added', $login->id, $cycle->id);
            if ($first) {
                $raters = array_unique(array_map(function ($row) {
                    return $row->rater_id;
                }, Model::find([['cycle_id', $cycle->id], ['status', Model::INVITED]])));
                Notify::send($raters, Language::get('360 reviews are open'), $cycle->name.' · '.Language::get('until').' '.\Kotchasan\Date::format($until, 'd M Y'), '/kpi-survey?cycle='.$cycle->id);
            }
            return $this->done('360 reviews are open');
        });
    }

    /**
     * POST api/kpi/survey/end ปิดรับประเมิน ผลจึงเริ่มแสดง
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function end(Request $request)
    {
        return $this->manage($request, function ($login, $cycle) {
            if ($cycle->survey !== Model::RUNNING) {
                return $this->errorResponse(Language::get('360 reviews are not open'), 400);
            }
            Cycle::save($cycle->id, ['survey' => Model::ENDED]);
            self::audit('Save', 'End 360 reviews of '.$cycle->name, $login->id, $cycle->id);
            return $this->done('360 reviews ended');
        });
    }

    /**
     * @param Request  $request
     * @param callable $callback fn($login, $cycle)
     *
     * @return \Kotchasan\Http\Response
     */
    protected function manage(Request $request, callable $callback)
    {
        return $this->write($request, function ($login) use ($request, $callback) {
            if (!Access::canManage($login)) {
                return $this->denied();
            }
            $cycle = Cycle::get(self::int($request->post('cycle')));
            return $cycle ? $callback($login, $cycle) : $this->missing();
        });
    }
}
