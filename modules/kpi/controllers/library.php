<?php
/**
 * @filesource modules/kpi/controllers/library.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Library;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Item\Model as Item;
use Kpi\Score\Model as Score;

/**
 * คลัง KPI
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Admin\Controller
{
    /**
     * GET api/kpi/library/all
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function all(Request $request)
    {
        return $this->view($request, function () {
            $modes = Item::modes();
            $aggs = Item::aggs();
            $categories = Item::categories();
            return $this->page(['rows' => array_map(function ($row) use ($modes, $aggs, $categories) {
                return ['id' => $row->id, 'name' => $row->name, 'definition' => (string) $row->definition, 'field' => $row->field, 'category' => $categories[$row->category] ?? '', 'unit_name' => $row->unit_name, 'mode' => $modes[$row->mode] ?? '', 'agg' => $aggs[$row->agg] ?? '', 'source' => $row->source];
            }, Model::all())]);
        });
    }

    /**
     * GET api/kpi/library/form?id=
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function form(Request $request)
    {
        return $this->view($request, function () use ($request) {
            $row = Model::get(self::int($request->get('id')));
            return $this->modal('measure', $row ? '{LNG_Edit KPI in the library}' : '{LNG_Add KPI to the library}', [
                'id' => $row ? $row->id : 0, 'name' => $row ? $row->name : '', 'definition' => $row ? (string) $row->definition : '', 'field' => $row ? $row->field : '', 'category' => $row ? $row->category : '', 'unit_name' => $row ? $row->unit_name : '',
                'mode' => $row ? $row->mode : 'up', 'agg' => $row ? $row->agg : 'sum', 'ratio' => $row && $row->ratio === 1, 'source' => $row ? $row->source : ''
            ], ['category' => self::options(Item::categories(), 'Not specified'), 'mode' => self::options(Item::modes()), 'agg' => self::options(Item::aggs())]);
        });
    }

    /**
     * POST api/kpi/library/save
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function save(Request $request)
    {
        return $this->change($request, function () use ($request) {
            $row = Model::get(self::int($request->post('id')));
            $data = ['name' => self::line($request->post('name'), 200), 'definition' => self::text($request->post('definition'), 2000), 'field' => self::line($request->post('field'), 50), 'unit_name' => self::line($request->post('unit_name'), 30), 'source' => self::line($request->post('source'), 150), 'ratio' => self::int($request->post('ratio')) === 1 ? 1 : 0];
            foreach (['category' => array_merge([''], Item::CATEGORIES), 'mode' => Score::MODES, 'agg' => Score::AGGS] as $name => $allowed) {
                $value = self::line($request->post($name), 20);
                $data[$name] = in_array($value, $allowed, true) ? $value : $allowed[0];
            }
            if ($data['name'] === '') {
                return $this->formErrorResponse(['name' => Language::get('Please fill in')], 400);
            }
            $db = \Kotchasan\DB::create();
            if ($row) {
                $db->update('kpi_measure', [['id', $row->id]], $data + ($row->mode === $data['mode'] ? [] : ['params' => null]));
            } else {
                $db->insert('kpi_measure', $data);
            }
            return $this->done();
        });
    }

    /**
     * POST api/kpi/library/remove
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function remove(Request $request)
    {
        return $this->change($request, function () use ($request) {
            \Kotchasan\DB::create()->delete('kpi_measure', [['id', self::int($request->post('id'))]], 0);
            return $this->done('Deleted');
        });
    }
}
