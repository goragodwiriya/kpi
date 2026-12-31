<?php
/**
 * @filesource modules/kpi/controllers/export.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Export;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Cycle\Model as Cycle;
use Kpi\File\Model as File;
use Kpi\Item\Model as Item;

/**
 * ไฟล์ Excel / CSV และหน้าพิมพ์ — เรียกผ่าน export.php?module=kpi&typ=...
 *
 *   typ=report  &type=&cycle=&unit=&category=&format=xlsx|csv|print
 *   typ=sheet   &cycle=&member=     ใบผลประเมินรายบุคคล A4 มีช่องลงนาม
 *   typ=people                      ผังคนสำหรับแก้แล้วนำเข้า
 *   typ=results &cycle=             แบบกรอกผลหลาย KPI
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function report(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $cycle = $this->cycle($request);
            if (!$cycle) {
                return $this->missing();
            }
            $permission = isset(self::$cfg->export_permission) ? (string) self::$cfg->export_permission : '';
            if ($permission !== '' && self::line($request->get('format')) !== 'print' && !self::hasPermission($login, $permission)) {
                return $this->denied();
            }
            $report = \Kpi\Report\Model::get($login, $cycle, self::line($request->get('type'), 20), self::int($request->get('unit')), self::line($request->get('category'), 20));
            $format = self::line($request->get('format'), 5);
            if ($format === 'print') {
                return self::printReport($report, $cycle);
            }
            $rows = array_map(function ($row) use ($report) {
                return array_map(function ($column) use ($row) {
                    $value = $row[$column['key']] ?? null;
                    return $value === null ? '' : ($column['type'] === 'text' || $column['type'] === 'date' || $column['type'] === 'grade' ? (string) $value : (is_numeric($value) ? $value + 0 : $value));
                }, $report['columns']);
            }, $report['rows']);
            return self::table($report['title'].' '.$cycle->name, array_column($report['columns'], 'label'), $rows, $format);
        });
    }

    /**
     * ไฟล์ตาราง
     *
     * @param string $name
     * @param array  $header
     * @param array  $rows
     * @param string $format
     *
     * @return \Kotchasan\Http\Response
     */
    protected static function table($name, array $header, array $rows, $format)
    {
        if ($format === 'csv') {
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, "\xEF\xBB\xBF");
            foreach (array_merge([$header], $rows) as $row) {
                fputcsv($stream, array_map(function ($value) {
                    // กันข้อความที่ผู้ใช้พิมพ์ขึ้นต้นด้วย = + - @ กลายเป็นสูตรเมื่อเปิดใน Excel
                    return is_string($value) ? \Kotchasan\Csv::escapeFormula($value) : $value;
                }, $row), ',', '"', '');
            }
            rewind($stream);
            return File::response(stream_get_contents($stream), $name.'.csv', 'text/csv; charset=UTF-8');
        }
        return File::response(\Kotchasan\Xlsx::create($header, $rows, 'KPI'), $name.'.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    /**
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function people(Request $request)
    {
        return $this->read($request, function ($login) {
            return Access::canManage($login) ? self::table(Language::get('KPI people'), \Kpi\Import\Model::peopleHeader(), \Kpi\Import\Model::peopleRows(), 'xlsx') : $this->denied();
        });
    }

    /**
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function results(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $cycle = $this->cycle($request);
            return $cycle ? self::table(Language::get('KPI results').' '.$cycle->name, \Kpi\Import\Model::resultHeader(), \Kpi\Import\Model::resultRows($cycle, $login), 'xlsx') : $this->missing();
        });
    }

    /**
     * @param array  $report
     * @param object $cycle
     *
     * @return \Kotchasan\Http\Response
     */
    protected static function printReport(array $report, $cycle)
    {
        $html = self::heading($report['title'], $cycle->name).'<table class="kpi-table"><thead><tr>';
        foreach ($report['columns'] as $column) {
            $html .= '<th class="'.self::align($column['type']).'">'.self::e($column['label']).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($report['rows'] as $row) {
            $html .= '<tr'.(empty($row['is_total']) ? '' : ' class="total"').'>';
            foreach ($report['columns'] as $column) {
                $html .= '<td class="'.self::align($column['type']).'">'.self::e(self::cell($row[$column['key']] ?? null, $column['type'])).'</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        foreach ($report['notes'] as $note) {
            $html .= '<p class="note">'.self::e($note).'</p>';
        }
        return self::printPage($report['title'], $html, count($report['columns']) > 7);
    }

    /**
     * ใบผลประเมินรายบุคคล A4 พร้อมช่องลงนาม
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function sheet(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $cycle = $this->cycle($request);
            $id = self::int($request->get('member')) ?: (int) $login->id;
            if (!$cycle || !Access::canSeeMember($login, $id)) {
                return $this->missing();
            }
            $sheet = \Kpi\Sheet\Model::get($login, $cycle, $id);
            $html = self::heading(Language::get('Performance summary'), $cycle->name);
            $html .= '<table class="kpi-facts">';
            foreach (array_chunk(['Name' => $sheet['name'], 'Position' => $sheet['position'], 'Work unit' => $sheet['unit'], 'Supervisor' => $sheet['supervisor']], 2, true) as $pair) {
                $html .= '<tr>';
                foreach ($pair as $label => $value) {
                    $html .= '<th>'.self::e(Language::get($label)).'</th><td>'.self::e($value === '' ? '-' : $value).'</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</table>';

            $html .= '<h2>1. '.self::e(Language::get('KPI results')).($sheet['has_comp'] ? ' ('.Language::get('Weight').' '.$sheet['kpi_weight'].'%)' : '').'</h2><table class="kpi-table"><thead><tr>';
            foreach (['KPI' => 'left', 'Target' => 'left', 'Result' => 'left', 'Weight' => 'right', 'Score' => 'right', 'Score × weight' => 'right'] as $label => $class) {
                $html .= '<th class="'.$class.'">'.self::e(Language::get($label)).'</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($sheet['items'] as $item) {
                $html .= '<tr><td>'.self::e($item['name']).'</td><td>'.self::e($item['target_text']).'</td><td>'.self::e($item['skip'] ? Language::get('Not measured') : $item['total_text']).'</td><td class="right">'.self::cell($item['weight'], 'number')
                    .'</td><td class="right">'.self::cell($item['score'], 'score').'</td><td class="right">'.($item['score'] === null ? '' : self::cell($item['score'] * $item['weight'] / 100, 'score')).'</td></tr>';
            }
            $html .= '<tr class="total"><td colspan="5">'.self::e(Language::get('KPI score')).'</td><td class="right">'.self::cell($sheet['kpi'], 'score').'</td></tr></tbody></table>';

            if ($sheet['has_comp'] && $sheet['has_survey']) {
                $html .= '<h2>2. '.self::e(Language::get('Competencies')).' ('.Language::get('Weight').' '.$sheet['comp_weight'].'%)</h2><table class="kpi-table"><thead><tr><th class="left">'.self::e(Language::get('Competency')).'</th>';
                foreach ($sheet['groups'] as $group) {
                    $html .= '<th class="right">'.self::e($group['name']).'</th>';
                }
                $html .= '<th class="right">'.self::e(Language::get('Average')).'</th><th class="right">'.self::e(Language::get('Expected')).'</th><th class="right">'.self::e(Language::get('Score')).'</th></tr></thead><tbody>';
                foreach ($sheet['survey_rows'] as $row) {
                    $html .= '<tr><td>'.self::e($row['name']).'</td>';
                    foreach ($row['cells'] as $cell) {
                        $html .= '<td class="right">'.self::cell($cell['value'], 'score').'</td>';
                    }
                    $html .= '<td class="right">'.self::cell($row['average'], 'score').'</td><td class="right">'.self::cell($row['expected'], 'number').'</td><td class="right">'.self::cell($row['percent'], 'score').'</td></tr>';
                }
                $html .= '<tr class="total"><td colspan="'.(count($sheet['groups']) + 3).'">'.self::e(Language::get('Competency score')).'</td><td class="right">'.self::cell($sheet['comp'], 'score').'</td></tr></tbody></table>';
            }
            if ($sheet['full']) {
                $html .= '<table class="kpi-total"><tr><th>'.self::e(Language::get('Total score')).'</th><td>'.self::cell($sheet['final'], 'score').'</td><th>'.self::e(Language::get('Grade')).'</th><td>'.self::e($sheet['grade'] === '' ? '-' : $sheet['grade']).'</td></tr></table>';
                if ($sheet['adjust'] != 0) {
                    $html .= '<p class="note">'.self::e(Language::get('Adjusted').' '.self::cell($sheet['adjust'], 'number').': '.$sheet['adjust_reason']).'</p>';
                }
                $html .= '<h2>'.self::e(Language::get('Comment of the supervisor')).'</h2><div class="kpi-box">'.nl2br(self::e($sheet['comment'])).'</div>';
            }
            $plans = \Kpi\Plan\Model::find([['cycle_id', $cycle->id], ['member_id', $id]]);
            if ($plans) {
                $html .= '<h2>'.self::e(Language::get('Development plan')).'</h2><table class="kpi-table"><tbody>';
                foreach ($plans as $plan) {
                    $html .= '<tr><td>'.self::e($plan['topic']).'</td><td class="right">'.self::cell($plan['due'], 'date').'</td></tr>';
                }
                $html .= '</tbody></table>';
            }
            $html .= '<div class="kpi-signs">';
            foreach (['Person reviewed' => $sheet['name'], 'Supervisor' => $sheet['supervisor'], 'Higher supervisor' => ''] as $label => $name) {
                $html .= '<div><p>'.self::e(Language::get('Signed')).' ..........................................</p><p>('.($name === '' ? '..........................................' : self::e($name)).')</p><p>'.self::e(Language::get($label)).'</p><p>'.self::e(Language::get('Date')).' ........./........./.........</p></div>';
            }
            $html .= '</div>';
            if (!$sheet['closed']) {
                $html .= '<p class="note">'.self::e(Language::get('The cycle is still open, so these scores can change')).'</p>';
            }
            return self::printPage(Language::get('Performance summary').' '.$sheet['name'], $html, false);
        });
    }

    /**
     * @param string $title
     * @param string $cycle
     *
     * @return string
     */
    protected static function heading($title, $cycle)
    {
        $company = isset(self::$cfg->company['name']) ? html_entity_decode((string) self::$cfg->company['name'], ENT_QUOTES, 'UTF-8') : '';
        return '<header>'.($company === '' ? '' : '<p>'.self::e($company).'</p>').'<h1>'.self::e($title).'</h1><p>'.self::e($cycle).'</p></header>';
    }

    /**
     * @param string $title
     * @param string $content
     * @param bool   $landscape
     *
     * @return \Kotchasan\Http\Response
     */
    protected static function printPage($title, $content, $landscape)
    {
        $content = '<div class="print-bar noprint"><button type="button" class="print-button" onclick="window.print()">'.self::e(Language::get('Print')).'</button></div><main class="kpi-paper'.($landscape ? ' wide' : '').'">'.$content.'</main>';
        return \Export\Export\Controller::printHtml($title, $content, [
            'body_class' => 'kpi-print',
            'stylesheets' => ['modules/kpi/print.css'],
            'page_style' => '<style>@page { size: A4 '.($landscape ? 'landscape' : 'portrait').'; margin: 12mm; }</style>'
        ]);
    }

    /**
     * @param mixed  $value
     * @param string $type
     *
     * @return string
     */
    protected static function cell($value, $type)
    {
        if ($value === null || $value === '') {
            return '';
        }
        switch ($type) {
            case 'score':
                return number_format((float) $value, 2);
            case 'number':
                return Item::num($value);
            case 'percent':
                return Item::num($value).'%';
            case 'date':
                return \Kotchasan\Date::format($value, 'd M Y');
        }
        return (string) $value;
    }

    /**
     * @param string $type
     *
     * @return string
     */
    protected static function align($type)
    {
        return in_array($type, ['score', 'number', 'percent'], true) ? 'right' : 'left';
    }

    /**
     * escape + กันข้อความที่ผู้ใช้พิมพ์ถูกแปลเป็น {LNG_...} ตอน printHtml()
     *
     * @param string $text
     *
     * @return string
     */
    protected static function e($text)
    {
        return str_replace('{LNG_', '&#123;LNG_', htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'));
    }
}
