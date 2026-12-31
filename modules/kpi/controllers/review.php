<?php
/**
 * @filesource modules/kpi/controllers/review.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Review;

use Kotchasan\Http\Request;
use Kpi\Access\Model as Access;
use Kpi\Board\Model as Board;
use Kpi\Cycle\Model as Cycle;
use Kpi\File\Model as File;
use Kpi\Item\Model as Item;
use Kpi\Org\Model as Org;
use Kpi\Result\Model as Result;
use Kpi\Score\Model as Score;

/**
 * งานที่รอฉันตรวจ: เป้าทั้งใบและผลรายงวด
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/review/get?cycle=
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function get(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $cycle = $this->cycle($request);
            $cards = $results = [];
            if ($cycle && $cycle->status < Cycle::CLOSED) {
                $board = Board::load($cycle);
                foreach ($board->owners as $owner) {
                    if ($owner->state === 'pending') {
                        $who = $owner->member_id > 0 ? $owner->member_id : Org::head($owner->unit_id);
                        if (Access::isReviewer($login, Org::cardReviewer($owner->unit_id, $owner->member_id), $who)) {
                            $cards[] = ['url' => '/kpi-card?cycle='.$cycle->id.'&owner='.$owner->key, 'count' => count($owner->items)] + Board::ownerArray($owner);
                        }
                    }
                }
                $rows = [];
                foreach ($board->items as $item) {
                    foreach ($item->rows as $row) {
                        if ($row->status === Result::WAITING && Access::canReview($login, $item, $row->submitted_by)) {
                            $rows[$row->id] = [$item, $row];
                        }
                    }
                }
                $files = File::of(array_keys($rows));
                foreach ($rows as $id => $pair) {
                    $results[] = self::row($board, $pair[0], $pair[1], $files[$id] ?? []);
                }
                usort($results, function ($a, $b) {
                    return strcmp($a['submitted_at'], $b['submitted_at']);
                });
            }
            return $this->page(['cycle_id' => $cycle ? (string) $cycle->id : '', 'cards' => $cards, 'results' => $results, 'empty' => !$cards && !$results], ['cycle' => Cycle::options()]);
        });
    }

    /**
     * @param Board  $board
     * @param object $item
     * @param object $row
     * @param array  $files
     *
     * @return array
     */
    protected static function row($board, $item, $row, array $files)
    {
        $rule = Item::rule($item);
        $k = Score::expected($rule, [$row->period], $item->count);
        $score = Score::point($rule, Score::value($row), $k > 0 ? $k : 1, $board->cycle->cap);
        $before = null;
        foreach ($item->rows as $n => $old) {
            if ($n < $row->period && $old->status === Result::PASSED) {
                $before = $old;
            }
        }
        $now = Score::value($row);
        $last = $before ? Score::value($before) : null;
        $change = $last !== null && $last != 0 && $now !== null ? round(($now - $last) * 100 / abs($last), 1) : null;
        return [
            'id' => $row->id,
            'item_url' => '/kpi-item?id='.$item->id,
            'name' => $item->name,
            'owner_name' => Item::ownerName($item->unit_id, $item->member_id),
            'by' => Org::name($row->submitted_by),
            'period' => Cycle::periods($board->cycle, $item->freq)[$row->period]['label'] ?? '',
            'result' => Result::text($item, $row),
            'target' => isset($item->targets[$row->period]) ? Item::num($item->targets[$row->period]).' '.$item->unit_name : ($k < 1 && $item->target !== null ? Item::num($item->target * $k).' '.$item->unit_name : Item::targetText($item)),
            'before' => $before ? Result::text($item, $before) : '',
            'change' => $change,
            'jump' => $change !== null && abs($change) >= 50,
            'score' => $score === null ? null : round($score, 2),
            'tone' => Score::tone($score),
            'width' => $score === null ? 0 : min(100, (int) round($score)),
            'note' => (string) $row->note,
            'files' => $files,
            'submitted_at' => substr((string) $row->submitted_at, 0, 19)
        ];
    }
}
