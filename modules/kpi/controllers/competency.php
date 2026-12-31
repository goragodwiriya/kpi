<?php
/**
 * @filesource modules/kpi/controllers/competency.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Competency;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Org\Model as Org;

/**
 * ตั้งค่าสมรรถนะ
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Admin\Controller
{
    /**
     * GET api/kpi/competency/all
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function all(Request $request)
    {
        return $this->view($request, function () {
            $groups = Org::groups();
            $rows = [];
            foreach (Model::all(false) as $id => $row) {
                $expected = [];
                foreach ($groups as $group => $name) {
                    if (!empty($row->expected[$group])) {
                        $expected[] = $name.' '.$row->expected[$group];
                    }
                }
                $rows[] = ['id' => $id, 'name' => $row->name, 'definition' => (string) $row->definition, 'weight' => $row->weight, 'active' => (int) $row->active === 1, 'expected' => implode(' · ', $expected)];
            }
            return $this->page(['rows' => $rows]);
        });
    }

    /**
     * GET api/kpi/competency/form?id=
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function form(Request $request)
    {
        return $this->view($request, function () use ($request) {
            $id = self::int($request->get('id'));
            $row = Model::all(false)[$id] ?? null;
            $expected = [];
            foreach (Org::groups() as $group => $name) {
                $value = (int) ($row->expected[$group] ?? 3);
                $options = [];
                for ($i = 1; $i <= Model::LEVELS; $i++) {
                    $options[] = ['value' => (string) $i, 'selected' => $i === $value];
                }
                $expected[] = ['field' => 'expected['.$group.']', 'id' => 'kpi_expected_'.$group, 'name' => $name, 'options' => $options];
            }
            $levels = [];
            $shown = Model::levels($row ?: (object) ['levels' => []]);
            for ($i = 1; $i <= Model::LEVELS; $i++) {
                $levels[] = ['field' => 'levels['.$i.']', 'id' => 'kpi_level_'.$i, 'n' => $i, 'value' => (string) ($row->levels[$i] ?? ''), 'hint' => $shown[$i]];
            }
            return $this->modal('competency', $row ? '{LNG_Edit competency}' : '{LNG_Add competency}', [
                'id' => $row ? $id : 0, 'name' => $row ? $row->name : '', 'definition' => $row ? (string) $row->definition : '', 'weight' => $row ? $row->weight : 1, 'sort_order' => $row ? (int) $row->sort_order : 0, 'active' => !$row || (int) $row->active === 1,
                'expected' => $expected, 'levels' => $levels
            ]);
        });
    }

    /**
     * POST api/kpi/competency/save
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function save(Request $request)
    {
        return $this->change($request, function ($login) use ($request) {
            $id = self::int($request->post('id'));
            $name = self::line($request->post('name'), 200);
            if ($name === '') {
                return $this->formErrorResponse(['name' => Language::get('Please fill in')], 400);
            }
            $lists = [];
            foreach (['expected', 'levels'] as $field) {
                $posted = $request->post($field, []);
                $lists[$field] = $posted instanceof \Kotchasan\Http\Inputs ? $posted->toString() : [];
            }
            $expected = [];
            foreach (array_keys(Org::groups()) as $group) {
                $value = (int) ($lists['expected'][$group] ?? 0);
                if ($value >= 1 && $value <= Model::LEVELS) {
                    $expected[$group] = $value;
                }
            }
            $levels = [];
            for ($i = 1; $i <= Model::LEVELS; $i++) {
                $text = \Kpi\Input\Model::line($lists['levels'][$i] ?? '', 255);
                if ($text !== '') {
                    $levels[$i] = $text;
                }
            }
            $data = [
                'name' => $name, 'definition' => self::text($request->post('definition'), 1000), 'weight' => max(1, min(100, self::int($request->post('weight')))), 'sort_order' => max(0, min(9999, self::int($request->post('sort_order')))), 'active' => self::int($request->post('active')) === 1 ? 1 : 0,
                'expected' => json_encode((object) $expected), 'levels' => $levels ? json_encode((object) $levels, JSON_UNESCAPED_UNICODE) : null
            ];
            $db = \Kotchasan\DB::create();
            if ($id > 0) {
                $db->update('kpi_competency', [['id', $id]], $data);
            } else {
                $id = (int) $db->insert('kpi_competency', $data);
            }
            self::audit('Save', 'Save competency '.$name, $login->id, $id);
            return $this->done();
        });
    }

    /**
     * POST api/kpi/competency/remove
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function remove(Request $request)
    {
        return $this->change($request, function () use ($request) {
            return Model::remove(self::int($request->post('id'))) ? $this->done('Deleted') : $this->errorResponse(Language::get('Already used in a review. Turn it off instead.'), 400);
        });
    }
}
