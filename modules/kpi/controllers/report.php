<?php
/**
 * @filesource modules/kpi/controllers/report.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Report;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Cycle\Model as Cycle;
use Kpi\Item\Model as Item;
use Kpi\Org\Model as Org;

/**
 * หน้ารายงาน
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/report/get?type=&cycle=&unit=&category=
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function get(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $cycle = $this->cycle($request);
            $types = [];
            foreach (Model::types($login) as $key => $pair) {
                $types[] = ['key' => $key, 'text' => $pair[0]];
            }
            $options = ['cycle' => Cycle::options(), 'unit' => self::withEmpty(Org::unitOptions(array_values(array_filter(array_keys(Org::units()), function ($id) use ($login) {
                return Access::canSeeUnit($login, $id);
            }))), 'Every unit'), 'category' => self::options(Item::categories(), 'Every group')];
            if (!$cycle) {
                return $this->page(['has_cycle' => false, 'types' => [], 'title' => Language::get('Report'), 'question' => '', 'cards' => [], 'notes' => [], 'table' => ['data' => [], 'columnGroups' => ['columns' => []]]], $options);
            }
            $unit = self::int($request->get('unit'));
            $category = self::line($request->get('category'), 20);
            $report = Model::get($login, $cycle, self::line($request->get('type'), 20), $unit, $category);
            $query = 'cycle='.$cycle->id.($unit > 0 ? '&unit='.$unit : '').($category !== '' ? '&category='.rawurlencode($category) : '');
            foreach ($types as $i => $type) {
                $types[$i] += ['url' => '/kpi-report?type='.$type['key'].'&'.$query, 'active' => $type['key'] === $report['type']];
            }
            $first = $report['columns'][0]['key'];
            foreach ($report['rows'] as $i => $row) {
                $report['rows'][$i]['id'] = $i + 1;
                $report['rows'][$i]['first'] = $row[$first] ?? '';
            }
            $export = WEB_URL.'export.php?module=kpi&typ=report&type='.$report['type'].'&'.$query.'&format=';
            return $this->page([
                'has_cycle' => true, 'type' => $report['type'], 'types' => $types, 'title' => $report['title'], 'question' => $report['question'], 'cycle_id' => (string) $cycle->id, 'cycle_name' => $cycle->name,
                'unit' => $unit > 0 ? (string) $unit : '', 'category' => $category, 'cards' => $report['cards'], 'notes' => $report['notes'], 'empty' => !$report['rows'],
                'table' => ['data' => $report['rows'], 'columnGroups' => ['columns' => array_map(function ($column, $i) {
                    return $column + ['head' => $i === 0 ? 'first' : $column['type']];
                }, $report['columns'], array_keys($report['columns']))]],
                'xlsx_url' => $export.'xlsx', 'csv_url' => $export.'csv', 'print_url' => $export.'print', 'can_remind' => !empty($report['can_remind']) && Access::canManage($login)
            ], $options);
        });
    }

    /**
     * POST api/kpi/report/remind เตือนทุกคนที่มีงานค้าง (คนละไม่เกินวันละครั้ง)
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function remind(Request $request)
    {
        return $this->write($request, function ($login) {
            if (!Access::canManage($login)) {
                return $this->denied();
            }
            $count = \Kpi\Reminder\Model::run();
            return $this->successResponse(null, Language::get('People reminded').': '.$count.($count === 0 ? ' ('.Language::get('everyone was reminded today, or nothing is waiting').')' : ''));
        });
    }
}
