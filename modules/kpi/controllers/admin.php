<?php
/**
 * @filesource modules/kpi/controllers/admin.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Admin;

use Kotchasan\Http\Request;
use Kpi\Access\Model as Access;

/**
 * ฐานของหน้าตั้งค่า: เฉพาะผู้ดูแล KPI
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * @param Request  $request
     * @param callable $callback fn($login)
     *
     * @return \Kotchasan\Http\Response
     */
    protected function view(Request $request, callable $callback)
    {
        return $this->read($request, function ($login) use ($callback) {
            return Access::canManage($login) ? $callback($login) : $this->denied();
        });
    }

    /**
     * @param Request  $request
     * @param callable $callback fn($login)
     *
     * @return \Kotchasan\Http\Response
     */
    protected function change(Request $request, callable $callback)
    {
        return $this->write($request, function ($login) use ($callback) {
            return Access::canManage($login) ? $callback($login) : $this->denied();
        });
    }
}
