<?php
/**
 * @filesource modules/kpi/controllers/rate.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Rate;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Competency\Model as Competency;
use Kpi\Cycle\Model as Cycle;
use Kpi\Org\Model as Org;
use Kpi\Survey\Model as Survey;

/**
 * แบบประเมิน 360 องศา — เปิดได้เฉพาะผู้ประเมินคนนั้นเท่านั้น ผู้ดูแลก็เปิดคำตอบของคนอื่นไม่ได้
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/rate/get?id=
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function get(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $row = Survey::get(self::int($request->get('id')));
            if (!$row || $row->rater_id !== (int) $login->id || $row->status === Survey::PROPOSED) {
                return $this->missing();
            }
            $cycle = Cycle::get($row->cycle_id);
            $scores = Survey::ratings($row->id);
            $items = [];
            foreach (Competency::all() as $id => $competency) {
                $choices = [];
                foreach (Competency::levels($competency) as $level => $text) {
                    $choices[] = ['value' => (string) $level, 'text' => $text, 'id' => 'kpi_rate_'.$id.'_'.$level, 'name' => 'score['.$id.']', 'checked' => ($scores[$id] ?? null) === $level];
                }
                $items[] = [
                    'id' => $id, 'name' => $competency->name, 'definition' => (string) $competency->definition, 'choices' => $choices,
                    'skip_id' => 'kpi_rate_'.$id.'_0', 'skip_name' => 'score['.$id.']', 'skipped' => array_key_exists($id, $scores) && $scores[$id] === null
                ];
            }
            $member = Org::member($row->subject_id);
            return $this->page([
                'id' => $row->id, 'name' => Org::name($row->subject_id), 'position' => $member ? $member->position : '', 'cycle_name' => $cycle->name, 'relation' => Survey::relations()[$row->relation],
                'is_self' => $row->relation === 'self', 'anonymous' => in_array($row->relation, Survey::ANONYMOUS, true), 'anon_min' => $cycle->anon_min, 'items' => $items, 'until' => $cycle->survey_to,
                'strength' => (string) $row->strength, 'improve' => (string) $row->improve, 'done' => $row->status === Survey::DONE, 'open' => Survey::isOpen($cycle), 'back_url' => '/kpi-survey?cycle='.$cycle->id
            ]);
        });
    }

    /**
     * POST api/kpi/rate/save ส่งแบบประเมิน (แก้ได้จนกว่าจะปิดรับ)
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function save(Request $request)
    {
        return $this->write($request, function ($login) use ($request) {
            $row = Survey::get(self::int($request->post('id')));
            if (!$row || $row->rater_id !== (int) $login->id || $row->status === Survey::PROPOSED) {
                return $this->missing();
            }
            $cycle = Cycle::get($row->cycle_id);
            if (!Survey::isOpen($cycle)) {
                return $this->errorResponse(Language::get('360 reviews are not open'), 400);
            }
            $posted = $request->post('score', []);
            $posted = $posted instanceof \Kotchasan\Http\Inputs ? $posted->toString() : [];
            $scores = [];
            $left = [];
            foreach (Competency::all() as $id => $competency) {
                $value = isset($posted[$id]) && is_scalar($posted[$id]) ? (string) $posted[$id] : '';
                if ($value === '0' && $row->relation !== 'self') {
                    $scores[$id] = null;
                } elseif (in_array($value, ['1', '2', '3', '4', '5'], true)) {
                    $scores[$id] = (int) $value;
                } else {
                    $left[] = $competency->name;
                }
            }
            if ($left) {
                return $this->errorResponse(Language::get('Not answered yet').': '.implode(', ', $left), 400);
            }
            Survey::save($row, $scores, self::text($request->post('strength'), 2000), self::text($request->post('improve'), 2000));
            return $this->done('Thank you. Your review was sent.', '/kpi-survey?cycle='.$cycle->id);
        });
    }
}
