<?php
/**
 * @filesource modules/kpi/controllers/import.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Import;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Cycle\Model as Cycle;
use Kpi\Notify\Model as Notify;
use Kpi\Org\Model as Org;

/**
 * ส่งผลหลาย KPI พร้อมกันจากไฟล์
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/import/form หน้าต่างเลือกไฟล์
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function form(Request $request)
    {
        return $this->read($request, function () use ($request) {
            $cycle = $this->cycle($request);
            return $cycle ? $this->modal('import', '{LNG_Send results from a file}', ['cycle' => $cycle->id, 'template_url' => WEB_URL.'export.php?module=kpi&typ=results&cycle='.$cycle->id]) : $this->missing();
        });
    }

    /**
     * POST api/kpi/import/results
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function results(Request $request)
    {
        return $this->write($request, function ($login) use ($request) {
            $cycle = Cycle::get(self::int($request->post('cycle')));
            if (!$cycle || $cycle->status !== Cycle::OPEN) {
                return $this->errorResponse(Language::get('This cycle is not open'), 400);
            }
            list($count, $errors, $items) = Model::results($cycle, Model::read($request->getUploadedFiles()['file'] ?? null), $login);
            if ($errors) {
                return $this->errorResponse(implode("\n", array_slice($errors, 0, 10)).(count($errors) > 10 ? "\n…" : ''), 400);
            }
            $reviewers = [];
            foreach ($items as $item) {
                $reviewers = array_merge($reviewers, Org::notifyFor(Org::resultReviewer($item)));
            }
            Notify::send($reviewers, Language::get('KPI results are waiting for your review'), Org::name($login->id).' · '.$count, '/kpi-review?cycle='.$cycle->id, $login->id);
            return $this->redirectResponse('reload', Language::get('Results sent').': '.$count, 200, 500, '', true);
        });
    }
}
