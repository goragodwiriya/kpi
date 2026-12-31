<?php
/**
 * @filesource modules/kpi/controllers/people.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\People;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Org\Model as Org;

/**
 * ตารางคน: อยู่หน่วยงานไหน หัวหน้า กลุ่มตำแหน่ง และการนำเข้าจากไฟล์
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Gcms\Table
{
    /**
     * @var array
     */
    protected $allowedSortColumns = ['id', 'name', 'unit', 'position'];

    /**
     * @var array
     */
    protected $searchColumns = ['name', 'username', 'unit', 'position'];

    /**
     * @param Request $request
     * @param object  $login
     *
     * @return mixed
     */
    protected function checkAuthorization(Request $request, $login)
    {
        return Access::canManage($login) ? true : $this->errorResponse('Permission required', 403);
    }

    /**
     * @param Request $request
     * @param object  $login
     *
     * @return array
     */
    protected function getCustomParams(Request $request, $login): array
    {
        return ['unit_id' => \Kpi\Input\Model::scalar($request->get('unit_id'))->filter('0-9')];
    }

    /**
     * @param array  $params
     * @param object $login
     *
     * @return array
     */
    protected function toDataRows(array $params, $login)
    {
        $groups = Org::groups();
        $rows = [];
        foreach (\Kotchasan\DB::create()->select('user', [['active', 1]], ['orderBy' => ['name' => 'ASC']], ['id', 'username', 'name']) as $user) {
            $member = Org::member($user->id);
            $unitId = $member ? (int) $member->unit_id : 0;
            if ($params['unit_id'] !== '' && (int) $params['unit_id'] !== $unitId) {
                continue;
            }
            $boss = $member ? Org::supervisor($user->id) : 0;
            $rows[] = [
                'id' => (int) $user->id, 'name' => (string) $user->name !== '' ? $user->name : $user->username, 'username' => (string) $user->username, 'unit_id' => $unitId, 'unit' => Org::unitName($unitId),
                'position' => $member ? $member->position : '', 'group' => $member ? ($groups[(int) $member->group_id] ?? '') : '', 'supervisor' => $boss > 0 ? Org::name($boss) : ''
            ];
        }
        return $rows;
    }

    /**
     * @param array  $params
     * @param object $login
     *
     * @return array
     */
    protected function getFilters(array $params, $login = null)
    {
        $options = Org::unitOptions();
        $options[] = ['value' => '0', 'text' => Language::get('Not in a unit yet')];
        return ['unit_id' => $options];
    }
}
