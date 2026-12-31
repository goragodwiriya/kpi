<?php
/**
 * @filesource modules/kpi/controllers/download.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Download;

use Kotchasan\Http\Request;
use Kotchasan\Http\Response;
use Kpi\Access\Model as Access;
use Kpi\File\Model as File;
use Kpi\Item\Model as Item;
use Kpi\Result\Model as Result;

/**
 * เปิดหลักฐาน — ใช้กฎเดียวกับหน้า KPI ทุกครั้งที่เปิด และส่งเป็นไฟล์ดาวน์โหลดเสมอ
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/download/file?id=
     *
     * @param Request $request
     *
     * @return Response
     */
    public function file(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $file = File::get(self::int($request->get('id')));
            $row = $file ? Result::get($file->period_id) : null;
            $item = $row ? Item::get($row->item_id) : null;
            $path = $item && Access::canSeeItem($login, $item) ? File::path($file) : null;
            if ($path === null) {
                return $this->missing();
            }
            return File::response((string) file_get_contents($path), $file->file_name);
        });
    }
}
