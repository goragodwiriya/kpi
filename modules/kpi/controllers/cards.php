<?php
/**
 * @filesource modules/kpi/controllers/cards.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Cards;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Board\Model as Board;
use Kpi\Cycle\Model as Cycle;
use Kpi\Item\Model as Item;
use Kpi\Org\Model as Org;

/**
 * KPI ทั้งหมดที่ผู้ใช้เห็นได้ และผังเป้าหมาย
 *
 *   GET api/kpi/cards/get    ใบ KPI แยกตามหน่วยงาน
 *   GET api/kpi/cards/tree   KPI ที่ผูกกันเป็นชั้น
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
    public function get(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $cycle = $this->cycle($request);
            $sections = [];
            $board = $cycle ? Board::load($cycle) : null;
            foreach ($cycle ? Org::units() : [] as $id => $unit) {
                if (!Access::canSeeUnit($login, $id)) {
                    continue;
                }
                $rows = [self::row($board, $cycle, 'u'.$id, $unit->name)];
                foreach (Org::members() as $memberId => $member) {
                    if ((int) $member->unit_id === $id && Access::canSeeMember($login, $memberId)) {
                        $rows[] = self::row($board, $cycle, 'm'.$memberId, $member->name);
                    }
                }
                $sections[] = ['id' => $id, 'name' => $unit->name, 'depth' => 'kpi-depth'.min(4, $unit->depth), 'rows' => $rows];
            }
            return $this->page([
                'has_cycle' => (bool) $cycle, 'cycle_id' => $cycle ? (string) $cycle->id : '', 'sections' => $sections, 'can_manage' => Access::canManage($login), 'has_units' => count(Org::units()) > 0
            ], ['cycle' => Cycle::options()]);
        });
    }

    /**
     * @param Board  $board
     * @param object $cycle
     * @param string $key
     * @param string $name
     *
     * @return array
     */
    protected static function row($board, $cycle, $key, $name)
    {
        $states = ['pending' => 'Waiting for Approval', 'returned' => 'Returned', 'draft' => 'Not sent for approval', 'active' => '', 'empty' => 'No KPIs yet'];
        $owner = $board->owners[$key] ?? null;
        $row = $owner ? Board::ownerArray($owner) : ['key' => $key, 'name' => $name, 'is_unit' => $key[0] === 'u', 'score' => null, 'width' => 0, 'tone' => 'none', 'coverage' => 0, 'state' => 'empty', 'missing' => 0, 'waiting' => 0];
        return ['count' => $owner ? count($owner->items) : 0, 'state_text' => $states[$row['state']] === '' ? '' : Language::get($states[$row['state']]), 'url' => '/kpi-card?cycle='.$cycle->id.'&owner='.$key] + $row;
    }

    /**
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function tree(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $cycle = $this->cycle($request);
            $nodes = [];
            if ($cycle) {
                $board = Board::load($cycle);
                $children = [];
                foreach ($board->items as $id => $item) {
                    if (Access::canSeeItem($login, $item)) {
                        $parent = isset($board->items[$item->parent_id]) && Access::canSeeItem($login, $board->items[$item->parent_id]) ? $item->parent_id : 0;
                        $children[$parent][] = $id;
                    }
                }
                $seen = [];
                $walk = function ($parent, $depth) use (&$walk, &$nodes, &$seen, $children, $board) {
                    foreach ($children[$parent] ?? [] as $id) {
                        if (!isset($seen[$id])) {
                            $seen[$id] = true;
                            $nodes[] = ['depth' => 'kpi-depth'.min(4, $depth), 'children' => count($children[$id] ?? [])] + Board::toArray($board->items[$id]);
                            $walk($id, $depth + 1);
                        }
                    }
                };
                $walk(0, 0);
            }
            return $this->page(['cycle_id' => $cycle ? (string) $cycle->id : '', 'nodes' => $nodes], ['cycle' => Cycle::options()]);
        });
    }
}
