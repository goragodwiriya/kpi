<?php
/**
 * @filesource modules/kpi/models/evaluation.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Evaluation;

use Kotchasan\Language;
use Kpi\Board\Model as Board;
use Kpi\Cycle\Model as Cycle;
use Kpi\Item\Model as Item;
use Kpi\Org\Model as Org;
use Kpi\Score\Model as Score;
use Kpi\Survey\Model as Survey;

/**
 * ผลสรุปของคนและหน่วยงาน: ปิดรอบ (ล็อกคะแนน) → ปรับเทียบ → ประกาศ → รับทราบ / อุทธรณ์
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    const APPEAL_WAITING = 0;
    const APPEAL_ACCEPTED = 1;
    const APPEAL_REJECTED = 2;

    /**
     * รวมคะแนน KPI กับสมรรถนะ — ขาดส่วนไหน อีกส่วนเป็นทั้งหมด
     *
     * @param object     $cycle
     * @param float|null $kpi
     * @param float|null $comp
     * @param float      $adjust
     *
     * @return float|null
     */
    public static function combine($cycle, $kpi, $comp, $adjust = 0)
    {
        $score = Score::weighted([[$cycle->kpi_weight, $kpi], [100 - $cycle->kpi_weight, $comp]]);
        return $score === null ? null : round(max(0, min(max($cycle->cap, 100), $score + $adjust)), 2);
    }

    /**
     * @param int    $cycleId
     * @param string $owner
     *
     * @return object|null
     */
    public static function row($cycleId, $owner)
    {
        $row = \Kotchasan\DB::create()->first('kpi_score', [['cycle_id', (int) $cycleId], ['owner', $owner]]);
        return $row ? self::prepare($row) : null;
    }

    /**
     * @param int $id
     *
     * @return object|null
     */
    public static function get($id)
    {
        $row = (int) $id > 0 ? \Kotchasan\DB::create()->first('kpi_score', [['id', (int) $id]]) : null;
        return $row ? self::prepare($row) : null;
    }

    /**
     * ผลที่บันทึกไว้ของรอบ owner => แถว
     *
     * @param int $cycleId
     *
     * @return array
     */
    public static function rows($cycleId)
    {
        $result = [];
        foreach (\Kotchasan\DB::create()->select('kpi_score', [['cycle_id', (int) $cycleId]]) as $row) {
            $result[$row->owner] = self::prepare($row);
        }
        return $result;
    }

    /**
     * @param object $row
     *
     * @return object
     */
    protected static function prepare($row)
    {
        foreach (['id', 'cycle_id', 'unit_id', 'member_id', 'coverage', 'comment_by'] as $name) {
            $row->$name = (int) $row->$name;
        }
        foreach (['kpi_score', 'comp_score', 'final'] as $name) {
            $row->$name = $row->$name === null ? null : (float) $row->$name;
        }
        $row->adjust = (float) $row->adjust;
        $row->detail = \Kpi\Input\Model::json($row->detail);
        return $row;
    }

    /**
     * ผลของทุกคนในรอบ: ก่อนปิดรอบคิดสด หลังปิดรอบอ่านที่ล็อกไว้
     *
     * @param object     $cycle
     * @param Board|null $board
     *
     * @return array member_id => object(member_id name unit_id kpi comp final grade coverage adjust row)
     */
    public static function people($cycle, $board = null)
    {
        $rows = self::rows($cycle->id);
        $result = [];
        if ($cycle->status >= Cycle::CLOSED) {
            foreach ($rows as $row) {
                if ($row->member_id > 0) {
                    $result[$row->member_id] = (object) [
                        'member_id' => $row->member_id, 'name' => Org::name($row->member_id), 'unit_id' => $row->unit_id, 'kpi' => $row->kpi_score, 'comp' => $row->comp_score,
                        'final' => $row->final, 'grade' => $row->grade, 'coverage' => $row->coverage, 'adjust' => $row->adjust, 'row' => $row
                    ];
                }
            }
        } else {
            $board = $board ?: Board::load($cycle);
            // ระหว่างเปิดรับประเมินไม่แสดงผล 360 — คะแนนที่ขยับทีละคนบอกได้ว่าใครให้เท่าไร
            $summaries = $cycle->survey === Survey::ENDED ? Survey::summaries($cycle) : [];
            foreach (Org::members() as $id => $member) {
                $owner = $board->owners['m'.$id] ?? null;
                $kpi = $owner ? $owner->score : null;
                $comp = $summaries[$id]['score'] ?? null;
                $final = self::combine($cycle, $kpi, $comp);
                $result[$id] = (object) [
                    'member_id' => $id, 'name' => $member->name, 'unit_id' => (int) $member->unit_id, 'kpi' => $kpi, 'comp' => $comp,
                    'final' => $final, 'grade' => Score::grade($cycle->grades, $final), 'coverage' => $owner ? $owner->coverage : 0, 'adjust' => 0.0, 'row' => $rows['m'.$id] ?? null
                ];
            }
        }
        uasort($result, function ($a, $b) {
            return strcmp($a->name, $b->name);
        });
        return $result;
    }

    /**
     * สิ่งที่ยังค้างก่อนปิดรอบ
     *
     * @param object $cycle
     *
     * @return array [['text', 'count'], ...]
     */
    public static function checklist($cycle)
    {
        $board = Board::load($cycle, [], true);
        $counts = ['cards' => 0, 'waiting' => 0, 'missing' => 0];
        foreach ($board->owners as $owner) {
            $counts['cards'] += $owner->state !== 'active' ? 1 : 0;
            $counts['waiting'] += $owner->waiting;
            $counts['missing'] += $owner->missing;
        }
        $pending = $cycle->kpi_weight < 100 ? \Kotchasan\DB::create()->count('kpi_rater', [['cycle_id', $cycle->id], ['status', '!=', Survey::DONE]]) : 0;
        $result = [];
        foreach ([
            'KPI cards not approved yet' => $counts['cards'],
            'Results waiting for review' => $counts['waiting'],
            'Periods without a result' => $counts['missing'],
            '360 reviews not sent yet' => $pending
        ] as $text => $count) {
            $result[] = ['text' => Language::get($text), 'count' => (int) $count];
        }
        return $result;
    }

    /**
     * ปิดรอบ: ล็อกคะแนนของทุกใบพร้อมรายการที่ใช้คิด
     *
     * @param object $cycle
     */
    public static function close($cycle)
    {
        Item::atomic(function () use ($cycle) {
            $db = \Kotchasan\DB::create();
            // เปลี่ยนสถานะก่อน = คำขอปิดรอบที่กดซ้อนกันตัวที่สองจะไม่ผ่าน
            if ($db->update('kpi_cycle', [['id', $cycle->id], ['status', Cycle::OPEN]], ['status' => Cycle::CLOSED, 'survey' => $cycle->survey === Survey::RUNNING ? Survey::ENDED : $cycle->survey, 'closed_at' => date('Y-m-d H:i:s')]) === 0) {
                throw new \InvalidArgumentException(Language::get('This cycle is not open'));
            }
            $board = Board::load($cycle, [], true);
            $summaries = Survey::summaries($cycle);
            $old = self::rows($cycle->id);
            $keys = [];
            foreach ($board->owners as $key => $owner) {
                $keys[$key] = [$owner->unit_id, $owner->member_id];
            }
            foreach (array_keys($summaries) as $id) {
                $member = Org::member($id);
                $keys['m'.$id] = [$member ? (int) $member->unit_id : 0, $id];
            }
            foreach ($keys as $key => $who) {
                $owner = $board->owners[$key] ?? null;
                $summary = $who[1] > 0 ? ($summaries[$who[1]] ?? null) : null;
                $member = $who[1] > 0 ? Org::member($who[1]) : null;
                $unit = Org::unit($who[0]);
                $kpi = $owner ? $owner->score : null;
                $comp = $summary ? $summary['score'] : null;
                $final = $who[1] > 0 ? self::combine($cycle, $kpi, $comp) : $kpi;
                $data = [
                    'unit_id' => $who[0],
                    'member_id' => $who[1],
                    'kpi_score' => $kpi,
                    'comp_score' => $comp,
                    'adjust' => 0,
                    'adjust_reason' => '',
                    'final' => $final,
                    'grade' => Score::grade($cycle->grades, $final),
                    'coverage' => $owner ? $owner->coverage : 0,
                    'detail' => json_encode([
                        'unit' => $unit ? $unit->path : '',
                        'position' => $member ? $member->position : '',
                        'supervisor' => $member ? Org::name(Org::supervisor($who[1])) : '',
                        'items' => $owner ? array_values(array_map([Board::class, 'toArray'], array_filter($owner->items, function ($item) {
                            return $item->status === Item::ACTIVE;
                        }))) : [],
                        'survey' => $summary
                    ], JSON_UNESCAPED_UNICODE)
                ];
                if (isset($old[$key])) {
                    $db->update('kpi_score', [['id', $old[$key]->id]], $data);
                } else {
                    $db->insert('kpi_score', $data + ['cycle_id' => $cycle->id, 'owner' => $key]);
                }
            }
        });
    }

    /**
     * เปิดรอบอีกครั้ง (ก่อนประกาศผล) — ความเห็นของหัวหน้ายังอยู่ คะแนนที่ปรับไว้ถูกล้าง
     *
     * @param object $cycle
     *
     * @return bool
     */
    public static function reopen($cycle)
    {
        $db = \Kotchasan\DB::create();
        if ($db->update('kpi_cycle', [['id', $cycle->id], ['status', Cycle::CLOSED]], ['status' => Cycle::OPEN, 'closed_at' => null]) === 0) {
            return false;
        }
        $db->update('kpi_score', [['cycle_id', $cycle->id]], ['adjust' => 0, 'adjust_reason' => '']);
        return true;
    }

    /**
     * ปรับเทียบคะแนนของคนหนึ่งคน
     *
     * @param object $cycle
     * @param object $row
     * @param float  $adjust
     * @param string $reason
     */
    public static function adjust($cycle, $row, $adjust, $reason)
    {
        $final = self::combine($cycle, $row->kpi_score, $row->comp_score, $adjust);
        \Kotchasan\DB::create()->update('kpi_score', [['id', $row->id]], ['adjust' => $adjust, 'adjust_reason' => $reason, 'final' => $final, 'grade' => Score::grade($cycle->grades, $final)]);
    }

    /**
     * ประกาศผล
     *
     * @param object $cycle
     *
     * @return bool
     */
    public static function announce($cycle)
    {
        return \Kotchasan\DB::create()->update('kpi_cycle', [['id', $cycle->id], ['status', Cycle::CLOSED]], ['status' => Cycle::ANNOUNCED, 'announced_at' => date('Y-m-d H:i:s')]) > 0;
    }

    /**
     * ความเห็นของหัวหน้า
     *
     * @param object $cycle
     * @param int    $memberId
     * @param string $comment
     * @param int    $by
     */
    public static function comment($cycle, $memberId, $comment, $by)
    {
        $db = \Kotchasan\DB::create();
        $data = ['comment' => $comment, 'comment_by' => (int) $by, 'comment_at' => date('Y-m-d H:i:s')];
        $row = self::row($cycle->id, 'm'.(int) $memberId);
        if ($row) {
            $db->update('kpi_score', [['id', $row->id]], $data);
        } else {
            $member = Org::member($memberId);
            $db->insert('kpi_score', $data + ['cycle_id' => $cycle->id, 'owner' => 'm'.(int) $memberId, 'member_id' => (int) $memberId, 'unit_id' => $member ? (int) $member->unit_id : 0]);
        }
    }

    /**
     * วันสุดท้ายที่ยื่นอุทธรณ์ได้
     *
     * @param object $cycle
     *
     * @return string|null
     */
    public static function appealUntil($cycle)
    {
        return $cycle->status === Cycle::ANNOUNCED && $cycle->announced_at ? date('Y-m-d', strtotime(substr($cycle->announced_at, 0, 10).' +'.$cycle->appeal_days.' days')) : null;
    }

    /**
     * @param int $scoreId
     *
     * @return array ล่าสุดก่อน
     */
    public static function appeals($scoreId)
    {
        return \Kotchasan\DB::create()->select('kpi_appeal', [['score_id', (int) $scoreId]], ['orderBy' => ['id' => 'DESC']]);
    }

    /**
     * อุทธรณ์ที่รอคำตอบของรอบ
     *
     * @param int $cycleId
     *
     * @return array แถวของ kpi_appeal + member_id
     */
    public static function waitingAppeals($cycleId)
    {
        return static::createQuery()
            ->select('A.id', 'A.reason', 'A.created_at', 'S.member_id')
            ->from('kpi_appeal A')
            ->join('kpi_score S', [['S.id', 'A.score_id']], 'INNER')
            ->where([['S.cycle_id', (int) $cycleId], ['A.status', self::APPEAL_WAITING]])
            ->orderBy('A.id', 'ASC')
            ->fetchAll();
    }

    /**
     * ตอบอุทธรณ์
     *
     * @param object $cycle
     * @param object $row     kpi_score
     * @param int    $id      kpi_appeal
     * @param bool   $accept
     * @param float  $adjust  คะแนนที่ปรับใหม่เมื่อรับอุทธรณ์
     * @param string $answer
     * @param int    $by
     *
     * @return bool
     */
    public static function answer($cycle, $row, $id, $accept, $adjust, $answer, $by)
    {
        return Item::atomic(function () use ($cycle, $row, $id, $accept, $adjust, $answer, $by) {
            $db = \Kotchasan\DB::create();
            if ($db->update('kpi_appeal', [['id', (int) $id], ['score_id', $row->id], ['status', self::APPEAL_WAITING]], ['status' => $accept ? self::APPEAL_ACCEPTED : self::APPEAL_REJECTED, 'answer' => $answer, 'answered_by' => (int) $by, 'answered_at' => date('Y-m-d H:i:s')]) === 0) {
                return false;
            }
            if ($accept) {
                self::adjust($cycle, $row, $adjust, $answer);
                // ผลเปลี่ยน เจ้าตัวต้องรับทราบใหม่
                $db->update('kpi_score', [['id', $row->id]], ['ack_at' => null, 'ack_note' => '']);
            }
            return true;
        });
    }

    /**
     * การกระจายเกรดเทียบโควตา
     *
     * @param object $cycle
     * @param array  $people ผลของ people()
     *
     * @return array
     */
    public static function distribution($cycle, array $people)
    {
        $counts = array_count_values(array_filter(array_map(function ($person) {
            return $person->grade;
        }, $people), 'strlen'));
        $total = array_sum($counts);
        $result = [];
        foreach ($cycle->grades as $grade) {
            $count = $counts[$grade['name']] ?? 0;
            $percent = $total > 0 ? round($count * 100 / $total, 1) : 0;
            $result[] = ['name' => $grade['name'], 'min' => $grade['min'], 'count' => $count, 'percent' => $percent, 'quota' => $grade['quota'] > 0 ? $grade['quota'] : null, 'over' => $grade['quota'] > 0 && $percent > $grade['quota']];
        }
        return $result;
    }
}
