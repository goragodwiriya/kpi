<?php
/**
 * @filesource modules/kpi/models/board.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Board;

use Kpi\Cycle\Model as Cycle;
use Kpi\Item\Model as Item;
use Kpi\Org\Model as Org;
use Kpi\Result\Model as Result;
use Kpi\Score\Model as Score;

/**
 * คะแนนของรอบ: KPI ทุกตัวกับใบของเจ้าของแต่ละคน — หน้าจอ รายงาน และการปิดรอบใช้ตัวเลขจากที่นี่ที่เดียว
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model
{
    /** @var object */
    public $cycle;
    /** @var array id => KPI (มี rows count total score tone have need missing waiting เพิ่ม) */
    public $items = [];
    /** @var array owner => ใบ */
    public $owners = [];
    /** @var bool คิดแบบปิดรอบ */
    public $final;

    /**
     * @param object    $cycle
     * @param array     $where เงื่อนไขเพิ่มของ kpi_item
     * @param bool|null $final null = ตามสถานะรอบ
     *
     * @return self
     */
    public static function load($cycle, array $where = [], $final = null)
    {
        $board = new self();
        $board->cycle = $cycle;
        $board->final = $final === null ? $cycle->status >= Cycle::CLOSED : $final;
        $where[] = ['cycle_id', $cycle->id];
        $board->items = Item::find($where);
        $rows = Result::rows(array_keys($board->items));
        foreach ($board->items as $id => $item) {
            $board->measure($item, $rows[$id] ?? []);
        }
        $board->group();
        return $board;
    }

    /**
     * @param object $item
     * @param array  $rows งวด => แถว
     */
    protected function measure($item, array $rows)
    {
        $today = date('Y-m-d');
        $periods = Cycle::periods($this->cycle, $item->freq);
        $item->rows = $rows;
        $item->count = count($periods);
        $passed = array_filter($rows, function ($row) {
            return $row->status === Result::PASSED;
        });
        $live = $item->status === Item::ACTIVE && $item->skip === 0;
        $result = Score::item(Item::rule($item), $passed, $item->count, $this->cycle->cap, $live && $this->final && $this->cycle->missing === 'zero');
        $item->total = $result['total'];
        $item->score = $live ? $result['score'] : null;
        $item->tone = Score::tone($item->score);
        $item->have = count($passed);
        $item->need = 0;
        $item->missing = [];
        $item->waiting = 0;
        foreach ($rows as $row) {
            $item->waiting += $row->status === Result::WAITING ? 1 : 0;
        }
        foreach ($periods as $n => $period) {
            if ($period['to'] < $today || $this->final) {
                $item->need++;
                if ($live && (!isset($rows[$n]) || $rows[$n]->status === Result::RETURNED)) {
                    $item->missing[] = $n;
                }
            }
        }
        $last = $passed ? max(array_keys($passed)) : 0;
        $item->latest = $last ? Score::value($passed[$last]) : null;
        $item->latest_label = $last ? $periods[$last]['label'] : '';
    }

    /**
     * รวมเป็นใบของแต่ละเจ้าของ
     */
    protected function group()
    {
        $locked = [];
        if ($this->cycle->status >= Cycle::CLOSED) {
            foreach (\Kotchasan\DB::create()->select('kpi_score', [['cycle_id', $this->cycle->id]], [], ['owner', 'kpi_score', 'coverage']) as $row) {
                $locked[$row->owner] = $row;
            }
        }
        foreach ($this->items as $id => $item) {
            if (!isset($this->owners[$item->owner])) {
                $this->owners[$item->owner] = (object) ['key' => $item->owner, 'unit_id' => $item->unit_id, 'member_id' => $item->member_id, 'items' => []];
            }
            $this->owners[$item->owner]->items[$id] = $item;
        }
        foreach ($this->owners as $key => $owner) {
            $parts = [];
            $have = $need = $owner->missing = $owner->waiting = 0;
            foreach ($owner->items as $item) {
                if ($item->status !== Item::ACTIVE || $item->skip === 1) {
                    continue;
                }
                $parts[] = [$item->weight, $item->score];
                $have += min($item->have, max($item->need, $item->have > 0 ? 1 : 0));
                $need += $item->need;
                $owner->missing += count($item->missing);
                $owner->waiting += $item->waiting;
            }
            $member = $owner->member_id > 0 ? Org::member($owner->member_id) : null;
            if ($member) {
                $owner->unit_id = (int) $member->unit_id;
            }
            $owner->name = Item::ownerName($owner->unit_id, $owner->member_id);
            $owner->state = Item::cardState($owner->items);
            $owner->score = Score::weighted($parts);
            $owner->coverage = $need > 0 ? min(100, (int) round($have * 100 / $need)) : ($have > 0 ? 100 : 0);
            if (isset($locked[$key])) {
                $owner->score = $locked[$key]->kpi_score === null ? null : (float) $locked[$key]->kpi_score;
                $owner->coverage = (int) $locked[$key]->coverage;
            }
            $owner->tone = Score::tone($owner->score);
        }
    }

    /**
     * คะแนนของ KPI เฉพาะงวดเดียว
     *
     * @param object $item
     * @param int    $n
     *
     * @return float|null
     */
    public function periodScore($item, $n)
    {
        if (!isset($item->rows[$n]) || $item->rows[$n]->status !== Result::PASSED) {
            return null;
        }
        $rule = Item::rule($item);
        $value = Score::value($item->rows[$n]);
        $k = Score::expected($rule, [$n], $item->count);
        $score = Score::point($rule, $value, $k > 0 ? $k : 1, $this->cycle->cap);
        return $score === null ? null : round($score, 2);
    }

    /**
     * คะแนนของใบในเดือนหนึ่ง (KPI ที่งวดคลุมเดือนนั้นและตรวจผ่านแล้ว)
     *
     * @param object $owner
     * @param string $month วันแรกของเดือน Y-m-01
     *
     * @return float|null
     */
    public function monthScore($owner, $month)
    {
        $parts = [];
        foreach ($owner->items as $item) {
            if ($item->status === Item::ACTIVE && $item->skip === 0) {
                foreach (Cycle::periods($this->cycle, $item->freq) as $n => $period) {
                    if ($period['from'] <= $month && $period['to'] >= $month) {
                        $parts[] = [$item->weight, $this->periodScore($item, $n)];
                    }
                }
            }
        }
        return Score::weighted($parts);
    }

    /**
     * ข้อมูลของ KPI หนึ่งตัวสำหรับหน้าเว็บ
     *
     * @param object $item
     *
     * @return array
     */
    public static function toArray($item)
    {
        $statuses = Item::statuses();
        return [
            'id' => $item->id,
            'url' => '/kpi-item?id='.$item->id,
            'name' => $item->name,
            'owner' => $item->owner,
            'owner_name' => Item::ownerName($item->unit_id, $item->member_id),
            'resp_name' => $item->member_id > 0 ? '' : Org::name($item->resp_id),
            'category_text' => Item::categories()[$item->category] ?? '',
            'target_text' => Item::targetText($item),
            'total' => $item->total,
            'total_text' => $item->total === null ? '-' : Item::num($item->total).($item->unit_name === '' ? '' : ' '.$item->unit_name),
            'weight' => $item->weight,
            'score' => $item->score,
            'width' => $item->score === null ? 0 : min(100, (int) round($item->score)),
            'tone' => $item->tone,
            'skip' => $item->skip === 1,
            'status' => $item->status,
            'status_text' => $item->status === Item::ACTIVE ? '' : $statuses[$item->status],
            'change_text' => $item->proposed > 0 ? implode(' · ', Item::changes($item)) : '',
            'proposed' => $item->proposed,
            'note' => $item->note,
            'missing' => count($item->missing),
            'waiting' => $item->waiting
        ];
    }

    /**
     * ข้อมูลของใบสำหรับหน้าเว็บ
     *
     * @param object $owner
     *
     * @return array
     */
    public static function ownerArray($owner)
    {
        return [
            'key' => $owner->key,
            'name' => $owner->name,
            'is_unit' => $owner->member_id === 0,
            'unit_name' => $owner->member_id > 0 ? Org::unitName($owner->unit_id) : '',
            'score' => $owner->score,
            'width' => $owner->score === null ? 0 : min(100, (int) round($owner->score)),
            'tone' => $owner->tone,
            'coverage' => $owner->coverage,
            'state' => $owner->state,
            'missing' => $owner->missing,
            'waiting' => $owner->waiting
        ];
    }
}
