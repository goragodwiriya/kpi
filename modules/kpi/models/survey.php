<?php
/**
 * @filesource modules/kpi/models/survey.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Survey;

use Kotchasan\Language;
use Kpi\Competency\Model as Competency;
use Kpi\Cycle\Model as Cycle;
use Kpi\Item\Model as Item;
use Kpi\Org\Model as Org;

/**
 * ประเมินสมรรถนะ 360 องศา: ตนเอง หัวหน้า เพื่อนร่วมงาน ลูกน้อง
 *
 * คำตอบของเพื่อนร่วมงานและลูกน้องไม่บอกชื่อ — แสดงและคิดคะแนนเฉพาะกลุ่มที่มีผู้ตอบครบจำนวนขั้นต่ำ
 * กลุ่มที่คนไม่พอรวมสองกลุ่มเข้าด้วยกัน ถ้ายังไม่พอไม่นำมาคิดและไม่แสดง (น้ำหนักไปอยู่กับกลุ่มอื่นตามสัดส่วน)
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    /** สถานะของรอบประเมิน (kpi_cycle.survey) */
    const NOT_STARTED = 0;
    const RUNNING = 1;
    const ENDED = 2;

    /** สถานะของผู้ประเมิน */
    const PROPOSED = 0;
    const INVITED = 1;
    const DONE = 2;

    const ANONYMOUS = ['peer', 'subordinate'];

    /**
     * @return array
     */
    public static function relations()
    {
        return [
            'self' => Language::get('Self'),
            'supervisor' => Language::get('Supervisor'),
            'peer' => Language::get('Peers'),
            'subordinate' => Language::get('Team members'),
            'others' => Language::get('Peers and team members')
        ];
    }

    /**
     * เปิดรับประเมิน: จับคู่ผู้ประเมินของทุกคนจากผังหน่วยงาน (กดซ้ำได้ เติมเฉพาะคู่ที่ขาด)
     *
     * @param object $cycle
     * @param string $until
     *
     * @return int จำนวนคู่ที่เพิ่ม
     */
    public static function start($cycle, $until)
    {
        $added = self::pair($cycle);
        \Kotchasan\DB::create()->update('kpi_cycle', [['id', $cycle->id]], ['survey' => self::RUNNING, 'survey_to' => $until]);
        return $added;
    }

    /**
     * @param object $cycle
     *
     * @return int
     */
    protected static function pair($cycle)
    {
        return Item::atomic(function () use ($cycle) {
            $db = \Kotchasan\DB::create();
            $exists = [];
            foreach ($db->select('kpi_rater', [['cycle_id', $cycle->id]], [], ['subject_id', 'rater_id']) as $row) {
                $exists[$row->subject_id.'/'.$row->rater_id] = true;
            }
            $added = 0;
            $add = function ($subject, $rater, $relation) use ($db, $cycle, &$exists, &$added) {
                if ($rater > 0 && !isset($exists[$subject.'/'.$rater]) && ($relation === 'self' || $cycle->rater_weights[$relation] > 0)) {
                    $db->insert('kpi_rater', ['cycle_id' => $cycle->id, 'subject_id' => $subject, 'rater_id' => $rater, 'relation' => $relation, 'status' => self::INVITED]);
                    $exists[$subject.'/'.$rater] = true;
                    $added++;
                }
            };
            $boss = [];
            foreach (array_keys(Org::members()) as $id) {
                $boss[$id] = Org::supervisor($id);
            }
            foreach (Org::members() as $id => $member) {
                $add($id, $id, 'self');
                $add($id, $boss[$id], 'supervisor');
                $peers = [];
                foreach (Org::members() as $other => $row) {
                    if ($other === $id || $other === $boss[$id]) {
                        continue;
                    }
                    if ($boss[$other] === $id) {
                        $add($id, $other, 'subordinate');
                    } elseif ($boss[$other] === $boss[$id] && $boss[$id] > 0) {
                        $peers[] = $other;
                    }
                }
                if ($cycle->peer_mode === 'auto') {
                    // หมุนรายชื่อตามลำดับของคนที่ถูกประเมิน เพื่อนที่มีหลายคนจึงได้งานใกล้เคียงกัน
                    sort($peers);
                    $start = 0;
                    foreach ($peers as $i => $peer) {
                        if ($peer > $id) {
                            $start = $i;
                            break;
                        }
                    }
                    foreach (array_slice(array_merge(array_slice($peers, $start), array_slice($peers, 0, $start)), 0, $cycle->peer_max) as $peer) {
                        $add($id, $peer, 'peer');
                    }
                }
            }
            return $added;
        });
    }

    /**
     * @param int $id
     *
     * @return object|null
     */
    public static function get($id)
    {
        $row = (int) $id > 0 ? \Kotchasan\DB::create()->first('kpi_rater', [['id', (int) $id]]) : null;
        return $row ? self::prepare($row) : null;
    }

    /**
     * @param object $row
     *
     * @return object
     */
    protected static function prepare($row)
    {
        foreach (['id', 'cycle_id', 'subject_id', 'rater_id', 'status'] as $name) {
            $row->$name = (int) $row->$name;
        }
        return $row;
    }

    /**
     * @param array $where
     *
     * @return array
     */
    public static function find(array $where)
    {
        return array_map([self::class, 'prepare'], \Kotchasan\DB::create()->select('kpi_rater', $where, ['orderBy' => ['id' => 'ASC']]));
    }

    /**
     * ยังส่ง/แก้แบบประเมินได้
     *
     * @param object|null $cycle
     *
     * @return bool
     */
    public static function isOpen($cycle)
    {
        return $cycle && $cycle->survey === self::RUNNING && $cycle->status === Cycle::OPEN;
    }

    /**
     * คะแนนที่ให้ไว้
     *
     * @param int $raterRow
     *
     * @return array competency_id => int|null
     */
    public static function ratings($raterRow)
    {
        $result = [];
        foreach (\Kotchasan\DB::create()->select('kpi_rating', [['rater_row', (int) $raterRow]]) as $row) {
            $result[(int) $row->competency_id] = $row->score === null ? null : (int) $row->score;
        }
        return $result;
    }

    /**
     * บันทึกแบบประเมิน
     *
     * @param object $rater
     * @param array  $scores competency_id => int|null
     * @param string $strength
     * @param string $improve
     */
    public static function save($rater, array $scores, $strength, $improve)
    {
        Item::atomic(function () use ($rater, $scores, $strength, $improve) {
            $db = \Kotchasan\DB::create();
            // อัปเดตแถวผู้ประเมินก่อน = ล็อกไว้ ส่งซ้อนกันสองหน้าต่างไม่ได้คะแนนปนกัน
            $db->update('kpi_rater', [['id', $rater->id]], ['status' => self::DONE, 'strength' => $strength, 'improve' => $improve, 'submitted_at' => date('Y-m-d H:i:s')]);
            $db->delete('kpi_rating', [['rater_row', $rater->id]], 0);
            foreach ($scores as $id => $score) {
                $db->insert('kpi_rating', ['rater_row' => $rater->id, 'competency_id' => (int) $id, 'score' => $score]);
            }
        });
    }

    /**
     * เพิ่มผู้ประเมินด้วยมือ
     *
     * @param object $cycle
     * @param int    $subject
     * @param int    $rater
     * @param string $relation
     * @param int    $status
     *
     * @return bool false = มีอยู่แล้ว
     */
    public static function add($cycle, $subject, $rater, $relation, $status)
    {
        $db = \Kotchasan\DB::create();
        if ($db->exists('kpi_rater', [['cycle_id', $cycle->id], ['subject_id', (int) $subject], ['rater_id', (int) $rater]])) {
            return false;
        }
        $db->insert('kpi_rater', ['cycle_id' => $cycle->id, 'subject_id' => (int) $subject, 'rater_id' => (int) $rater, 'relation' => $relation, 'status' => (int) $status]);
        return true;
    }

    /**
     * เอาผู้ประเมินที่ยังไม่ส่งออก
     *
     * @param int $id
     *
     * @return bool
     */
    public static function remove($id)
    {
        return \Kotchasan\DB::create()->delete('kpi_rater', [['id', (int) $id], ['status', '!=', self::DONE]], 0) > 0;
    }

    /**
     * สรุปผลของคนหลายคน (อ่านครั้งเดียว)
     *
     * @param object     $cycle
     * @param int[]|null $subjects null = ทุกคน
     *
     * @return array subject_id => ผลของ summarize()
     */
    public static function summaries($cycle, $subjects = null)
    {
        $where = [['cycle_id', $cycle->id], ['status', self::DONE]];
        if ($subjects !== null) {
            if (!$subjects) {
                return [];
            }
            $where[] = ['subject_id', 'IN', $subjects];
        }
        $raters = [];
        $owner = [];
        foreach (self::find($where) as $row) {
            $row->scores = [];
            $raters[$row->subject_id][$row->id] = $row;
            $owner[$row->id] = $row;
        }
        foreach (array_chunk(array_keys($owner), 500) as $ids) {
            foreach (\Kotchasan\DB::create()->select('kpi_rating', [['rater_row', 'IN', $ids]]) as $rating) {
                if ($rating->score !== null) {
                    $owner[(int) $rating->rater_row]->scores[(int) $rating->competency_id] = (int) $rating->score;
                }
            }
        }
        $competencies = Competency::all(false);
        $result = [];
        foreach ($raters as $subject => $rows) {
            $member = Org::member($subject);
            $result[$subject] = self::summarize($cycle, $rows, $competencies, $member ? (int) $member->group_id : 0);
        }
        return $result;
    }

    /**
     * สรุปผลของหนึ่งคน (คณิตศาสตร์ล้วน)
     *
     * @param object $cycle        rater_weights anon_min comp_method
     * @param array  $raters       แถวที่ส่งแล้ว มี relation scores strength improve
     * @param array  $competencies id => แถว
     * @param int    $groupId      กลุ่มตำแหน่ง
     *
     * @return array score, groups, rows, comments
     */
    public static function summarize($cycle, array $raters, array $competencies, $groupId)
    {
        $groups = [];
        foreach ($raters as $rater) {
            $groups[$rater->relation]['raters'][] = $rater;
        }
        foreach ($groups as $relation => $group) {
            $groups[$relation] = ['n' => count($group['raters']), 'weight' => $cycle->rater_weights[$relation] ?? 0, 'raters' => $group['raters'], 'hidden' => false];
        }
        $min = max(1, (int) $cycle->anon_min);
        $small = array_filter(self::ANONYMOUS, function ($relation) use ($groups, $min) {
            return isset($groups[$relation]) && $groups[$relation]['n'] < $min;
        });
        if ($small) {
            $merged = ['n' => 0, 'weight' => 0, 'raters' => [], 'hidden' => false];
            foreach (self::ANONYMOUS as $relation) {
                if (isset($groups[$relation])) {
                    $merged['n'] += $groups[$relation]['n'];
                    $merged['weight'] += $groups[$relation]['weight'];
                    $merged['raters'] = array_merge($merged['raters'], $groups[$relation]['raters']);
                    unset($groups[$relation]);
                }
            }
            $merged['hidden'] = $merged['n'] < $min;
            $groups['others'] = $merged;
        }
        $order = ['self', 'supervisor', 'peer', 'subordinate', 'others'];
        uksort($groups, function ($a, $b) use ($order) {
            return array_search($a, $order) <=> array_search($b, $order);
        });

        $rows = [];
        $parts = [];
        foreach ($competencies as $id => $competency) {
            $cells = [];
            $used = false;
            $others = false;
            $average = [];
            foreach ($groups as $relation => $group) {
                $scores = [];
                foreach ($group['raters'] as $rater) {
                    if (isset($rater->scores[$id])) {
                        $scores[] = $rater->scores[$id];
                    }
                }
                $used = $used || $scores;
                $anonymous = !in_array($relation, ['self', 'supervisor'], true);
                $value = !$scores || $group['hidden'] || ($anonymous && count($scores) < $min) ? null : array_sum($scores) / count($scores);
                $cells[$relation] = $value === null ? null : round($value, 2);
                $average[] = [$group['weight'], $value];
                $others = $others || ($relation !== 'self' && $value !== null && $group['weight'] > 0);
            }
            if (!$used) {
                continue;
            }
            // มีแต่คำตอบของเจ้าตัว = ยังไม่มีคะแนน ให้คะแนนตัวเองล้วน ๆ ไม่ได้
            $score = $others ? \Kpi\Score\Model::weighted($average) : null;
            $expected = (float) ($competency->expected[$groupId] ?? 0);
            $percent = $score === null ? null : ($cycle->comp_method === 'expected' && $expected > 0 ? min(100, $score / $expected * 100) : $score / Competency::LEVELS * 100);
            $rows[] = ['id' => $id, 'name' => $competency->name, 'cells' => $cells, 'average' => $score, 'expected' => $expected > 0 ? $expected : null, 'percent' => $percent === null ? null : round($percent, 2)];
            $parts[] = [$competency->weight, $percent];
        }

        $comments = ['strength' => [], 'improve' => []];
        foreach ($groups as $relation => $group) {
            if ($group['hidden']) {
                continue;
            }
            $anonymous = !in_array($relation, ['self', 'supervisor'], true);
            foreach (['strength', 'improve'] as $kind) {
                $texts = array_values(array_filter(array_map(function ($rater) use ($kind) {
                    return (string) $rater->$kind;
                }, $group['raters']), 'strlen'));
                if ($anonymous) {
                    // เรียงตามค่าแฮช ลำดับจึงไม่บอกว่าใครส่งก่อนหลัง
                    usort($texts, function ($a, $b) {
                        return strcmp(md5($a), md5($b));
                    });
                }
                foreach ($texts as $text) {
                    $comments[$kind][] = ['from' => $anonymous ? 'others' : $relation, 'text' => $text];
                }
            }
        }
        foreach ($groups as $relation => $group) {
            unset($groups[$relation]['raters']);
        }
        return ['score' => \Kpi\Score\Model::weighted($parts), 'groups' => $groups, 'rows' => $rows, 'comments' => $comments];
    }
}
