<?php
/**
 * @filesource modules/kpi/controllers/init.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Init;

use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Cycle\Model as Cycle;
use Kpi\Org\Model as Org;

/**
 * ลงทะเบียนสิทธิ์ เมนู และการ์ดหน้าแรกของโมดูล kpi
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Gcms\Controller
{
    /**
     * @param array       $permissions
     * @param mixed       $params
     * @param object|null $login
     *
     * @return array
     */
    public static function initPermission($permissions, $params = null, $login = null)
    {
        $permissions[] = ['value' => Access::MANAGE, 'text' => '{LNG_Can manage the} {LNG_KPI system}'];
        $permissions[] = ['value' => Access::VIEW, 'text' => '{LNG_Can view KPI reports of every unit and person}'];
        return $permissions;
    }

    /**
     * @param array       $menus
     * @param mixed       $params
     * @param object|null $login
     *
     * @return array
     */
    public static function initMenus($menus, $params = null, $login = null)
    {
        if (!Access::isActive($login)) {
            return $menus;
        }
        $children = [
            ['title' => '{LNG_My KPI work}', 'url' => '/kpi', 'icon' => 'icon-home'],
            ['title' => '{LNG_Review results}', 'url' => '/kpi-review', 'icon' => 'icon-valid'],
            ['title' => '{LNG_All KPIs}', 'url' => '/kpi-cards', 'icon' => 'icon-list'],
            ['title' => '{LNG_Goal map}', 'url' => '/kpi-tree', 'icon' => 'icon-category'],
            ['title' => '{LNG_360 reviews}', 'url' => '/kpi-survey', 'icon' => 'icon-group'],
            ['title' => '{LNG_My result}', 'url' => '/kpi-result', 'icon' => 'icon-star1'],
            ['title' => '{LNG_Report}', 'url' => '/kpi-report', 'icon' => 'icon-report'],
            ['title' => '{LNG_My stand-in}', 'url' => '/kpi-delegate', 'icon' => 'icon-users']
        ];
        $result = [['title' => 'KPI', 'icon' => 'icon-stats', 'children' => $children]];
        if (Access::canManage($login)) {
            $result[] = [
                'title' => '{LNG_KPI settings}',
                'icon' => 'icon-settings',
                'children' => [
                    ['title' => '{LNG_Cycles and scoring rules}', 'url' => '/kpi-cycles', 'icon' => 'icon-calendar'],
                    ['title' => '{LNG_Units and heads}', 'url' => '/kpi-units', 'icon' => 'icon-office'],
                    ['title' => '{LNG_People}', 'url' => '/kpi-people', 'icon' => 'icon-personnel'],
                    ['title' => '{LNG_Competencies}', 'url' => '/kpi-competencies', 'icon' => 'icon-star0'],
                    ['title' => '{LNG_KPI library}', 'url' => '/kpi-library', 'icon' => 'icon-book']
                ]
            ];
        }
        return parent::insertMenuAfter($menus, $result, 'dashboard');
    }

    /**
     * @param array       $cards
     * @param mixed       $params
     * @param object|null $login
     *
     * @return array
     */
    public static function initDashboardCards($cards, $params = null, $login = null)
    {
        $cycle = Access::isActive($login) ? Cycle::current() : null;
        if (!$cycle || $cycle->status === Cycle::SETUP) {
            return $cards;
        }
        $board = \Kpi\Board\Model::load($cycle);
        $tasks = \Kpi\Todo\Model::of($cycle, $login->id, $board);
        $late = count(array_filter($tasks, function ($task) {
            return $task['late'];
        }));
        $cards[] = [
            'title' => Language::get('KPI work waiting for me'),
            'value' => count($tasks),
            'unit' => '',
            'icon' => 'icon-inbox',
            'url' => '/kpi',
            'hint' => $late > 0 ? [['text' => Language::get('Overdue')], ['number' => $late]] : [['text' => $cycle->name]],
            'class' => $late > 0 ? 'negative' : 'positive'
        ];
        $mine = $board->owners['m'.(int) $login->id] ?? null;
        if ($mine && $mine->score !== null && $cycle->status !== Cycle::CLOSED) {
            $cards[] = self::scoreCard(Language::get('My KPI score'), $mine, $cycle);
        }
        $member = Org::member($login->id);
        if ($member) {
            $unit = $board->owners['u'.(int) $member->unit_id] ?? null;
            if ($unit && $unit->score !== null) {
                $cards[] = self::scoreCard($unit->name, $unit, $cycle);
            }
        }
        return $cards;
    }

    /**
     * @param string $title
     * @param object $owner
     * @param object $cycle
     *
     * @return array
     */
    protected static function scoreCard($title, $owner, $cycle)
    {
        return [
            'title' => $title,
            'value' => $owner->score,
            'decimals' => 2,
            'unit' => '',
            'icon' => 'icon-stats',
            'url' => '/kpi-card?cycle='.$cycle->id.'&owner='.$owner->key,
            'hint' => [['text' => Language::get('Results in')], ['percent' => $owner->coverage]],
            'class' => $owner->tone === 'low' ? 'negative' : 'positive'
        ];
    }
}
