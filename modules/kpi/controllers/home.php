<?php
/**
 * @filesource modules/kpi/controllers/home.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Home;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Board\Model as Board;
use Kpi\Cycle\Model as Cycle;
use Kpi\Item\Model as Item;
use Kpi\Org\Model as Org;

/**
 * หน้าแรกของ KPI: งานที่รอฉัน คะแนนของฉัน และ KPI ที่น่าห่วง
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/home/get?cycle=
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function get(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $cycle = $this->cycle($request);
            $manage = Access::canManage($login);
            $member = Org::member($login->id);
            $data = [
                'name' => Org::name($login->id), 'has_cycle' => (bool) $cycle, 'can_manage' => $manage, 'in_org' => (bool) $member,
                'cycle_id' => '', 'cycle_name' => '', 'cycle_status' => '', 'tasks' => [], 'more' => 0, 'mine' => null, 'has_mine' => false, 'unit' => null, 'has_unit' => false, 'items' => [],
                'worry' => [], 'has_worry' => false, 'can_draft' => false, 'my_card_url' => '', 'unit_card_url' => '', 'presets' => self::presets($manage && !$cycle)
            ];
            if (!$cycle) {
                return $this->page($data, ['cycle' => []]);
            }
            $board = Board::load($cycle);
            $tasks = \Kpi\Todo\Model::of($cycle, $login->id, $board);
            $mine = $board->owners['m'.(int) $login->id] ?? null;
            $unit = $member ? ($board->owners['u'.(int) $member->unit_id] ?? null) : null;
            $scope = Access::units($login);
            $worry = array_filter($board->items, function ($item) use ($scope, $login) {
                return $item->tone === 'low' && $item->member_id !== (int) $login->id && ($item->member_id > 0 ? Access::canSeeMember($login, $item->member_id) : in_array($item->unit_id, $scope, true));
            });
            usort($worry, function ($a, $b) {
                return $a->score <=> $b->score;
            });
            return $this->page([
                'cycle_id' => (string) $cycle->id,
                'cycle_name' => $cycle->name,
                'cycle_status' => Cycle::statuses()[$cycle->status],
                'tasks' => array_slice($tasks, 0, 12),
                'more' => max(0, count($tasks) - 12),
                'mine' => $mine ? Board::ownerArray($mine) : null,
                'has_mine' => (bool) $mine,
                'unit' => $unit ? Board::ownerArray($unit) : null,
                'has_unit' => (bool) $unit,
                'items' => $mine ? array_values(array_map([Board::class, 'toArray'], $mine->items)) : [],
                'worry' => array_map([Board::class, 'toArray'], array_slice($worry, 0, 6)),
                'has_worry' => count($worry) > 0,
                'can_draft' => !$mine && (bool) $member && $cycle->status === Cycle::OPEN,
                'my_card_url' => '/kpi-card?cycle='.$cycle->id.'&owner=m'.(int) $login->id,
                'unit_card_url' => $unit ? '/kpi-card?cycle='.$cycle->id.'&owner='.$unit->key : ''
            ] + $data, ['cycle' => Cycle::options()]);
        });
    }

    /**
     * ชุดตั้งต้นสำหรับเริ่มใช้ครั้งแรก
     *
     * @param bool $show
     *
     * @return array
     */
    protected static function presets($show)
    {
        $result = [];
        foreach ($show ? Cycle::presets() : [] as $key => $preset) {
            $cycle = Cycle::fromPreset($key);
            $result[] = [
                'key' => $key,
                'text' => $preset['text'],
                'detail' => $cycle['name'].' · '.Language::get('Highest score').' '.$preset['cap'].' · '.implode(' / ', array_column($preset['grades'], 0))
            ];
        }
        return $result;
    }
}
