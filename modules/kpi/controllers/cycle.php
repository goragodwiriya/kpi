<?php
/**
 * @filesource modules/kpi/controllers/cycle.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Cycle;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Evaluation\Model as Evaluation;
use Kpi\Input\Model as Input;
use Kpi\Notify\Model as Notify;
use Kpi\Org\Model as Org;

/**
 * รอบ KPI: กติกาคะแนน เกรด เปิด ปิด ประกาศผล
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Admin\Controller
{
    /** จำนวนเกรดสูงสุดในฟอร์ม */
    const MAX_GRADES = 8;

    /**
     * GET api/kpi/cycle/all รายการรอบ
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function all(Request $request)
    {
        return $this->view($request, function () {
            $statuses = Model::statuses();
            return $this->page(['cycles' => array_map(function ($cycle) use ($statuses) {
                return ['id' => $cycle->id, 'name' => $cycle->name, 'date_from' => $cycle->date_from, 'date_to' => $cycle->date_to, 'status' => $cycle->status, 'status_text' => $statuses[$cycle->status], 'url' => '/kpi-cycle?id='.$cycle->id];
            }, Model::all())]);
        });
    }

    /**
     * GET api/kpi/cycle/get?id= | ?preset=
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function get(Request $request)
    {
        return $this->view($request, function () use ($request) {
            $id = self::int($request->get('id'));
            $cycle = Model::get($id);
            if ($id > 0 && !$cycle) {
                return $this->missing();
            }
            $row = $cycle;
            if (!$cycle) {
                $row = (object) (Model::fromPreset(self::line($request->get('preset'), 20)) + ['status' => Model::SETUP, 'survey' => 0]);
                $row->grades = Input::json($row->grades);
                $row->rater_weights = Input::json($row->rater_weights);
            }
            $grades = [];
            for ($i = 0; $i < self::MAX_GRADES; $i++) {
                $grade = $row->grades[$i] ?? null;
                $grades[] = ['n' => $i + 1, 'name_field' => 'grade_name['.$i.']', 'min_field' => 'grade_min['.$i.']', 'quota_field' => 'grade_quota['.$i.']', 'name' => $grade ? $grade['name'] : '', 'min' => $grade ? (string) (float) $grade['min'] : '', 'quota' => $grade && $grade['quota'] > 0 ? (string) (float) $grade['quota'] : ''];
            }
            $relations = \Kpi\Survey\Model::relations();
            $raters = [];
            foreach (Model::RELATIONS as $relation) {
                $raters[] = ['field' => 'rater['.$relation.']', 'id' => 'kpi_rater_'.$relation, 'text' => $relations[$relation], 'value' => (string) (float) ($row->rater_weights[$relation] ?? 0)];
            }
            $locked = $cycle && $cycle->status >= Model::CLOSED;
            return $this->page([
                'id' => $id, 'is_new' => !$cycle, 'name' => $row->name, 'date_from' => $row->date_from, 'date_to' => $row->date_to, 'freq' => (string) $row->freq, 'due_days' => (int) $row->due_days,
                'kpi_weight' => (int) $row->kpi_weight, 'cap' => (int) $row->cap, 'missing' => $row->missing, 'comp_method' => $row->comp_method, 'peer_mode' => $row->peer_mode, 'peer_max' => (int) $row->peer_max, 'anon_min' => (int) $row->anon_min,
                'appeal_days' => (int) $row->appeal_days, 'grades' => $grades, 'raters' => $raters, 'status' => (int) $row->status, 'status_text' => Model::statuses()[(int) $row->status], 'locked' => $locked,
                'dates_locked' => $cycle && \Kotchasan\DB::create()->exists('kpi_item', [['cycle_id', $id]]),
                'can_open' => $cycle && $cycle->status === Model::SETUP, 'can_close' => $cycle && $cycle->status === Model::OPEN, 'can_reopen' => $cycle && $cycle->status === Model::CLOSED, 'can_announce' => $cycle && $cycle->status === Model::CLOSED,
                'checklist' => $cycle && $cycle->status === Model::OPEN ? Evaluation::checklist($cycle) : [], 'copy_from' => ''
            ], [
                'freq' => self::options(array_combine(Model::FREQS, array_map([\Kpi\Item\Model::class, 'freqText'], Model::FREQS))),
                'missing' => [['value' => 'zero', 'text' => Language::get('Count as 0')], ['value' => 'skip', 'text' => Language::get('Leave out and use the results that are in')]],
                'comp_method' => [['value' => 'max', 'text' => Language::get('Compare with the highest level (5)')], ['value' => 'expected', 'text' => Language::get('Compare with the level expected of the position group')]],
                'peer_mode' => [['value' => 'auto', 'text' => Language::get('The system picks people with the same supervisor')], ['value' => 'choose', 'text' => Language::get('Each person chooses and the supervisor approves')]],
                'copy_from' => self::withEmpty(array_values(array_filter(Model::options(), function ($option) use ($id) {
                    return (int) $option['value'] !== $id;
                })), 'Do not copy')
            ]);
        });
    }

    /**
     * POST api/kpi/cycle/save
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function save(Request $request)
    {
        return $this->change($request, function ($login) use ($request) {
            $id = self::int($request->post('id'));
            $cycle = Model::get($id);
            if ($id > 0 && !$cycle) {
                return $this->missing();
            }
            if ($cycle && $cycle->status >= Model::CLOSED) {
                return $this->errorResponse(Language::get('This cycle is closed'), 400);
            }
            $errors = [];
            $data = [
                'name' => self::line($request->post('name'), 100),
                'freq' => in_array(self::int($request->post('freq')), Model::FREQS, true) ? self::int($request->post('freq')) : 1,
                'due_days' => max(0, min(90, self::int($request->post('due_days')))),
                'missing' => self::line($request->post('missing')) === 'skip' ? 'skip' : 'zero',
                'comp_method' => self::line($request->post('comp_method')) === 'expected' ? 'expected' : 'max',
                'peer_mode' => self::line($request->post('peer_mode')) === 'choose' ? 'choose' : 'auto',
                'peer_max' => max(1, min(20, self::int($request->post('peer_max')))),
                'anon_min' => max(1, min(10, self::int($request->post('anon_min')))),
                'appeal_days' => max(0, min(90, self::int($request->post('appeal_days'))))
            ];
            if ($data['name'] === '') {
                $errors['name'] = Language::get('Please fill in');
            }
            foreach (['kpi_weight' => [0, 100], 'cap' => [100, 200]] as $name => $range) {
                $value = Input::number($request->post($name));
                if ($value === null || $value < $range[0] || $value > $range[1]) {
                    $errors[$name] = Language::get('Enter a number from').' '.$range[0].' - '.$range[1];
                }
                $data[$name] = (int) $value;
            }
            if (!$cycle || !\Kotchasan\DB::create()->exists('kpi_item', [['cycle_id', $id]])) {
                $from = Input::date($request->post('date_from'));
                $to = Input::date($request->post('date_to'));
                if ($from === null || $to === null || $to < $from) {
                    $errors['date_to'] = Language::get('The last day must be after the first day');
                } else {
                    // งวดนับเป็นเดือนเต็ม
                    $data['date_from'] = substr($from, 0, 7).'-01';
                    $data['date_to'] = date('Y-m-t', strtotime($to));
                    if (Model::months((object) $data) > 24) {
                        $errors['date_to'] = Language::get('A cycle can last up to 24 months');
                    }
                }
            }
            $data['grades'] = json_encode(self::grades($request, $errors), JSON_UNESCAPED_UNICODE);
            $weights = [];
            $posted = self::arrayOf($request, 'rater');
            foreach (Model::RELATIONS as $relation) {
                $weights[$relation] = max(0, min(100, (float) Input::number($posted[$relation] ?? '0')));
            }
            if (array_sum($weights) != 100) {
                $errors['rater'] = Language::get('The weights must add up to 100. Now').' '.\Kpi\Item\Model::num(array_sum($weights));
            }
            $data['rater_weights'] = json_encode($weights);
            if ($errors) {
                return $this->formErrorResponse($errors, 400);
            }
            $newId = Model::save($id, $data + ($cycle ? [] : ['created_by' => (int) $login->id]));
            $copied = 0;
            $from = $cycle ? null : Model::get(self::int($request->post('copy_from')));
            if ($from) {
                $copied = Model::copyItems($from, Model::get($newId), $login->id);
            }
            self::audit('Save', 'Save KPI cycle '.$data['name'], $login->id, $newId);
            return $this->done('Saved successfully', $cycle ? 'reload' : '/kpi-cycle?id='.$newId);
        });
    }

    /**
     * @param Request $request
     * @param string  $name
     *
     * @return array
     */
    protected static function arrayOf(Request $request, $name)
    {
        $posted = $request->post($name, []);
        return $posted instanceof \Kotchasan\Http\Inputs ? $posted->toString() : [];
    }

    /**
     * @param Request $request
     * @param array   $errors
     *
     * @return array
     */
    protected static function grades(Request $request, array &$errors)
    {
        $names = self::arrayOf($request, 'grade_name');
        $mins = self::arrayOf($request, 'grade_min');
        $quotas = self::arrayOf($request, 'grade_quota');
        $result = [];
        foreach ($names as $i => $name) {
            $name = Input::line($name, 50);
            if ($name !== '') {
                $min = Input::number($mins[$i] ?? '');
                if ($min === null) {
                    $errors['grades'] = Language::get('Enter the lowest score of every grade');
                }
                $result[] = ['name' => $name, 'min' => (float) $min, 'quota' => max(0, min(100, (float) Input::number($quotas[$i] ?? '')))];
            }
        }
        usort($result, function ($a, $b) {
            return $b['min'] <=> $a['min'];
        });
        if (!$result) {
            $errors['grades'] = Language::get('Add at least one grade');
        } elseif (!isset($errors['grades'])) {
            if (count(array_unique(array_column($result, 'min'))) !== count($result)) {
                $errors['grades'] = Language::get('Two grades have the same lowest score');
            } elseif (end($result)['min'] > 0) {
                $errors['grades'] = Language::get('The last grade must start at 0');
            }
        }
        return $result;
    }

    /**
     * POST api/kpi/cycle/start เริ่มใช้ครั้งแรกจากชุดตั้งต้น: สร้างรอบ เปิดรอบ และหน่วยงานระดับบนสุด
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function start(Request $request)
    {
        return $this->change($request, function ($login) use ($request) {
            $key = self::line($request->post('preset'), 20);
            if (!isset(Model::presets()[$key])) {
                return $this->missing();
            }
            if (Model::all()) {
                return $this->errorResponse(Language::get('There is already a cycle'), 400);
            }
            $id = Model::save(0, Model::fromPreset($key) + ['status' => Model::OPEN, 'created_by' => (int) $login->id]);
            if (!Org::units()) {
                $name = isset(self::$cfg->company['name']) ? html_entity_decode((string) self::$cfg->company['name'], ENT_QUOTES, 'UTF-8') : '';
                \Kotchasan\DB::create()->insert('kpi_unit', ['name' => $name === '' ? Language::get('Whole organization') : mb_substr($name, 0, 150), 'head_id' => 0]);
            }
            self::audit('Save', 'Start KPI with preset '.$key, $login->id, $id);
            return $this->done('Ready. Add units and people next.', '/kpi-units');
        });
    }

    /**
     * @param Request  $request
     * @param int[]    $from     สถานะที่ทำได้
     * @param callable $callback fn($login, $cycle)
     *
     * @return \Kotchasan\Http\Response
     */
    protected function onCycle(Request $request, array $from, callable $callback)
    {
        return $this->change($request, function ($login) use ($request, $from, $callback) {
            $cycle = Model::get(self::int($request->post('id')));
            if (!$cycle) {
                return $this->missing();
            }
            if (!in_array($cycle->status, $from, true)) {
                return $this->errorResponse(Language::get('The status of this cycle has changed. Load the page again.'), 409);
            }
            return $callback($login, $cycle);
        });
    }

    /**
     * POST api/kpi/cycle/open
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function open(Request $request)
    {
        return $this->onCycle($request, [Model::SETUP], function ($login, $cycle) {
            Model::save($cycle->id, ['status' => Model::OPEN]);
            self::audit('Save', 'Open KPI cycle '.$cycle->name, $login->id, $cycle->id);
            return $this->done('The cycle is open');
        });
    }

    /**
     * POST api/kpi/cycle/close
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function close(Request $request)
    {
        return $this->onCycle($request, [Model::OPEN], function ($login, $cycle) {
            Evaluation::close($cycle);
            self::audit('Save', 'Close KPI cycle '.$cycle->name, $login->id, $cycle->id);
            return $this->done('The cycle is closed and the scores are locked');
        });
    }

    /**
     * POST api/kpi/cycle/reopen
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function reopen(Request $request)
    {
        return $this->onCycle($request, [Model::CLOSED], function ($login, $cycle) {
            Evaluation::reopen($cycle);
            self::audit('Save', 'Reopen KPI cycle '.$cycle->name, $login->id, $cycle->id);
            return $this->done('The cycle is open');
        });
    }

    /**
     * POST api/kpi/cycle/announce
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function announce(Request $request)
    {
        return $this->onCycle($request, [Model::CLOSED], function ($login, $cycle) {
            if (Evaluation::announce($cycle)) {
                self::audit('Save', 'Announce the results of '.$cycle->name, $login->id, $cycle->id);
                $ids = array_filter(array_map(function ($row) {
                    return $row->member_id;
                }, Evaluation::rows($cycle->id)));
                Notify::send($ids, Language::get('Your result is ready'), $cycle->name, '/kpi-result?cycle='.$cycle->id);
            }
            return $this->done('The results were announced');
        });
    }

    /**
     * POST api/kpi/cycle/remove ลบรอบที่ยังไม่มี KPI
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function remove(Request $request)
    {
        return $this->onCycle($request, [Model::SETUP, Model::OPEN], function ($login, $cycle) {
            if (!Model::remove($cycle->id)) {
                return $this->errorResponse(Language::get('This cycle already has KPIs and cannot be deleted'), 400);
            }
            self::audit('Delete', 'Delete KPI cycle '.$cycle->name, $login->id, $cycle->id);
            return $this->done('Deleted', '/kpi-cycles');
        });
    }
}
