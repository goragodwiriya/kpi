<?php
/**
 * @filesource modules/kpi/models/report.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Report;

use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Board\Model as Board;
use Kpi\Cycle\Model as Cycle;
use Kpi\Evaluation\Model as Evaluation;
use Kpi\Item\Model as Item;
use Kpi\Org\Model as Org;
use Kpi\Result\Model as Result;
use Kpi\Survey\Model as Survey;

/**
 * รายงานทั้งหมด — ทุกแบบคืนรูปเดียวกัน (คอลัมน์ + แถวข้อมูลดิบ) หน้าเว็บ Excel CSV และหน้าพิมพ์จึงตรงกันเสมอ
 *
 * คอลัมน์: key, label, type (text number score percent grade date)
 * แถว: ค่าตาม key · url = ลิงก์ของคอลัมน์แรก · tone = สีของแถว
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    /**
     * รายงานที่ผู้ใช้นี้เปิดได้ key => [ชื่อ, คำถามที่ตอบ]
     *
     * @param object $login
     *
     * @return array
     */
    public static function types($login)
    {
        $result = [
            'overview' => ['Overview', 'Will we reach the targets, and what is at risk?'],
            'unit' => ['Unit scorecard', 'How is each unit doing, and from which KPIs?'],
            'person' => ['Individual scores', 'What score and grade does each person have?'],
            'history' => ['Results by period', 'How does each KPI move from period to period?'],
            'compare' => ['Compare units', 'Which unit does well or badly, and in which month?'],
            'under' => ['Below target', 'What fell short, who is fixing it, and by when?'],
            'progress' => ['Sending progress', 'Who has not sent results, and what waits for review?'],
            'complete' => ['Target completeness', 'Whose weights are not 100, and which goals have no owner?']
        ];
        if (Access::canViewAll($login)) {
            $result += [
                'grades' => ['Grade distribution', 'How are the grades spread, and are they within the quota?'],
                'gap' => ['360 results by group', 'Where do people see themselves differently from others?'],
                'trend' => ['Compare cycles', 'Is each unit better or worse than in earlier cycles?']
            ];
        }
        return array_map(function ($pair) {
            return [Language::get($pair[0]), Language::get($pair[1])];
        }, $result);
    }

    /**
     * @param object $login
     * @param object $cycle
     * @param string $type
     * @param int    $unitId   0 = ทุกหน่วยงานที่เห็นได้
     * @param string $category '' = ทุกกลุ่ม
     *
     * @return array [title, question, columns, rows, cards, notes]
     */
    public static function get($login, $cycle, $type, $unitId, $category)
    {
        $types = self::types($login);
        if (!isset($types[$type])) {
            $type = 'overview';
        }
        $scope = Access::units($login);
        if ($unitId > 0) {
            $scope = array_values(array_intersect(Org::under($unitId), Access::canSeeUnit($login, $unitId) ? array_merge($scope, [$unitId]) : $scope));
        }
        $where = $category !== '' && in_array($category, Item::CATEGORIES, true) ? [['category', $category]] : [];
        $board = Board::load($cycle, $where);
        // ตัดทุกอย่างที่ผู้ใช้ไม่มีสิทธิ์เห็นออกก่อนคิดรายงานใด ๆ
        foreach ($board->owners as $key => $owner) {
            $visible = $owner->member_id > 0 ? Access::canSeeMember($login, $owner->member_id) : Access::canSeeUnit($login, $owner->unit_id);
            $inside = $unitId > 0 ? in_array($owner->unit_id, $scope, true) : true;
            if (!$visible || !$inside) {
                foreach ($owner->items as $id => $item) {
                    unset($board->items[$id]);
                }
                unset($board->owners[$key]);
            }
        }
        $order = array_flip(array_keys(Org::units()));
        uasort($board->owners, function ($a, $b) use ($order) {
            return [$order[$a->unit_id] ?? 9999, $a->member_id > 0 ? 1 : 0, $a->name] <=> [$order[$b->unit_id] ?? 9999, $b->member_id > 0 ? 1 : 0, $b->name];
        });
        $people = [];
        if (in_array($type, ['overview', 'person', 'grades', 'gap'], true) && $category === '') {
            foreach (Evaluation::people($cycle, $board) as $id => $person) {
                if (Access::canSeeMember($login, $id) && ($unitId === 0 || in_array($person->unit_id, $scope, true))) {
                    $people[$id] = $person;
                }
            }
        }
        $method = $type.'Report';
        return self::$method($cycle, $board, $people, $login) + ['type' => $type, 'title' => $types[$type][0], 'question' => $types[$type][1], 'cards' => [], 'notes' => []];
    }

    /**
     * @param string $key
     * @param string $label
     * @param string $type
     *
     * @return array
     */
    protected static function col($key, $label, $type = 'text')
    {
        return ['key' => $key, 'label' => Language::get($label), 'type' => $type];
    }

    /**
     * @param Board $board
     *
     * @return array KPI ที่ใช้อยู่และวัดในรอบนี้
     */
    protected static function active($board)
    {
        return array_filter($board->items, function ($item) {
            return $item->status === Item::ACTIVE && $item->skip === 0;
        });
    }

    protected static function overviewReport($cycle, $board, $people)
    {
        $items = self::active($board);
        $tones = ['good' => 0, 'watch' => 0, 'low' => 0, 'none' => 0];
        $have = $need = 0;
        foreach ($items as $item) {
            $tones[$item->tone]++;
            $have += min($item->have, $item->need);
            $need += $item->need;
        }
        $top = null;
        $rows = [];
        foreach ($board->owners as $owner) {
            if ($owner->member_id > 0) {
                continue;
            }
            $unit = Org::unit($owner->unit_id);
            if ($unit && $unit->parent_id === 0 && $top === null) {
                $top = $owner->score;
            }
            $low = array_filter($owner->items, function ($item) {
                return $item->tone === 'low';
            });
            $rows[] = [
                'name' => ($unit ? str_repeat('— ', $unit->depth) : '').$owner->name, 'score' => $owner->score, 'coverage' => $owner->coverage, 'count' => count($owner->items),
                'low' => implode(', ', array_map(function ($item) {
                    return $item->name;
                }, $low)),
                'url' => '/kpi-card?cycle='.$cycle->id.'&owner='.$owner->key, 'tone' => $owner->tone
            ];
        }
        return [
            'cards' => [
                ['label' => Language::get('Organization score'), 'value' => $top, 'type' => 'score', 'tone' => \Kpi\Score\Model::tone($top)],
                ['label' => Language::get('KPIs on target'), 'value' => $tones['good'], 'type' => 'number', 'tone' => 'good'],
                ['label' => Language::get('KPIs to watch'), 'value' => $tones['watch'], 'type' => 'number', 'tone' => 'watch'],
                ['label' => Language::get('KPIs below target'), 'value' => $tones['low'], 'type' => 'number', 'tone' => 'low'],
                ['label' => Language::get('KPIs without a score'), 'value' => $tones['none'], 'type' => 'number', 'tone' => 'none'],
                ['label' => Language::get('Results in so far'), 'value' => $need > 0 ? round($have * 100 / $need) : null, 'type' => 'percent', 'tone' => 'none']
            ],
            'columns' => [self::col('name', 'Work unit'), self::col('score', 'Score', 'score'), self::col('coverage', 'Results in', 'percent'), self::col('count', 'KPIs', 'number'), self::col('low', 'KPIs below target')],
            'rows' => $rows,
            'notes' => [Language::get('Scores use only results that passed review. "Results in" shows how much of the data due so far is in.')]
        ];
    }

    protected static function unitReport($cycle, $board)
    {
        $rows = [];
        foreach ($board->owners as $owner) {
            if ($owner->member_id === 0) {
                foreach ($owner->items as $item) {
                    if ($item->status === Item::ACTIVE) {
                        $rows[] = self::itemRow($item, $owner->name);
                    }
                }
                $rows[] = ['owner' => $owner->name, 'name' => Language::get('Total score'), 'weight' => array_sum(array_map(function ($item) {
                    return $item->status === Item::ACTIVE ? $item->weight : 0;
                }, $owner->items)), 'score' => $owner->score, 'coverage' => $owner->coverage, 'tone' => $owner->tone, 'is_total' => true];
            }
        }
        return ['columns' => self::itemColumns(), 'rows' => $rows];
    }

    /**
     * @return array
     */
    protected static function itemColumns()
    {
        return [
            self::col('owner', 'Owner'), self::col('name', 'KPI'), self::col('category', 'Group'), self::col('weight', 'Weight', 'number'), self::col('target', 'Target'),
            self::col('total', 'Result so far'), self::col('score', 'Score', 'score'), self::col('weighted', 'Score × weight', 'number'), self::col('coverage', 'Results in', 'percent')
        ];
    }

    /**
     * @param object $item
     * @param string $owner
     *
     * @return array
     */
    protected static function itemRow($item, $owner)
    {
        return [
            'owner' => $owner, 'name' => $item->name, 'category' => Item::categories()[$item->category] ?? '', 'weight' => $item->weight, 'target' => Item::targetText($item),
            'total' => $item->skip === 1 ? Language::get('Not measured') : ($item->total === null ? '' : Item::num($item->total).($item->unit_name === '' ? '' : ' '.$item->unit_name)),
            'score' => $item->score, 'weighted' => $item->score === null ? null : round($item->score * $item->weight / 100, 2),
            'coverage' => $item->need > 0 ? min(100, round($item->have * 100 / $item->need)) : ($item->have > 0 ? 100 : 0),
            'url' => '/kpi-item?id='.$item->id, 'tone' => $item->tone
        ];
    }

    protected static function personReport($cycle, $board, $people)
    {
        $rows = [];
        foreach ($people as $person) {
            if ($person->kpi === null && $person->comp === null && !isset($board->owners['m'.$person->member_id])) {
                continue;
            }
            $member = Org::member($person->member_id);
            $rows[] = [
                'name' => $person->name, 'unit' => Org::unitName($person->unit_id), 'position' => $member ? $member->position : '', 'kpi' => $person->kpi, 'comp' => $person->comp,
                'adjust' => $person->adjust == 0 ? null : $person->adjust, 'final' => $person->final, 'grade' => $person->grade, 'coverage' => $person->coverage,
                'url' => '/kpi-result?cycle='.$cycle->id.'&member='.$person->member_id, 'tone' => \Kpi\Score\Model::tone($person->final)
            ];
        }
        $columns = [self::col('name', 'Name'), self::col('unit', 'Work unit'), self::col('position', 'Position'), self::col('kpi', 'KPI', 'score')];
        if ($cycle->kpi_weight < 100) {
            $columns[] = self::col('comp', 'Competency', 'score');
        }
        array_push($columns, self::col('adjust', 'Adjusted', 'number'), self::col('final', 'Total', 'score'), self::col('grade', 'Grade', 'grade'), self::col('coverage', 'Results in', 'percent'));
        return ['columns' => $columns, 'rows' => $rows, 'notes' => $cycle->status < Cycle::CLOSED ? [Language::get('The cycle is still open, so these scores can change')] : []];
    }

    protected static function historyReport($cycle, $board)
    {
        $columns = [self::col('owner', 'Owner'), self::col('name', 'KPI'), self::col('target', 'Target')];
        $months = Cycle::periods($cycle, 1);
        foreach ($months as $n => $month) {
            $columns[] = ['key' => 'p'.$n, 'label' => $month['label'], 'type' => 'number'];
        }
        array_push($columns, self::col('total', 'Result so far'), self::col('score', 'Score', 'score'));
        $rows = [];
        foreach ($board->owners as $owner) {
            foreach ($owner->items as $item) {
                if ($item->status !== Item::ACTIVE) {
                    continue;
                }
                $row = self::itemRow($item, $owner->name);
                foreach (Cycle::periods($cycle, $item->freq) as $n => $period) {
                    if (isset($item->rows[$n]) && $item->rows[$n]->status === Result::PASSED) {
                        // งวดหลายเดือนลงในช่องของเดือนสุดท้าย
                        foreach ($months as $m => $month) {
                            if ($month['to'] === $period['to']) {
                                $row['p'.$m] = round((float) \Kpi\Score\Model::value($item->rows[$n]), 2);
                            }
                        }
                    }
                }
                $rows[] = $row;
            }
        }
        return ['columns' => $columns, 'rows' => $rows, 'notes' => [Language::get('Only results that passed review. A KPI measured every few months shows in the last month of its period.')]];
    }

    protected static function compareReport($cycle, $board)
    {
        $columns = [self::col('name', 'Work unit')];
        $months = Cycle::periods($cycle, 1);
        foreach ($months as $n => $month) {
            $columns[] = ['key' => 'p'.$n, 'label' => $month['label'], 'type' => 'score'];
        }
        $columns[] = self::col('score', 'Whole cycle', 'score');
        $rows = [];
        foreach ($board->owners as $owner) {
            if ($owner->member_id === 0) {
                $unit = Org::unit($owner->unit_id);
                $row = ['name' => ($unit ? str_repeat('— ', $unit->depth) : '').$owner->name, 'score' => $owner->score, 'url' => '/kpi-card?cycle='.$cycle->id.'&owner='.$owner->key];
                foreach ($months as $n => $month) {
                    $row['p'.$n] = $board->monthScore($owner, $month['from']);
                }
                $rows[] = $row;
            }
        }
        return ['columns' => $columns, 'rows' => $rows];
    }

    protected static function underReport($cycle, $board)
    {
        $plans = [];
        foreach (\Kpi\Plan\Model::find([['cycle_id', $cycle->id], ['item_id', '>', 0]]) as $plan) {
            $plans[$plan['item_id']][] = $plan;
        }
        $rows = [];
        foreach (self::active($board) as $id => $item) {
            if ($item->tone !== 'low' && $item->tone !== 'watch') {
                continue;
            }
            $base = self::itemRow($item, Item::ownerName($item->unit_id, $item->member_id)) + ['plan' => '', 'who' => '', 'due' => null, 'state' => Language::get('No plan yet')];
            foreach ($plans[$id] ?? [null] as $plan) {
                $rows[] = $plan ? ['plan' => $plan['topic'], 'who' => $plan['owner_name'], 'due' => $plan['due'], 'state' => Language::get($plan['done'] ? 'Done' : ($plan['late'] ? 'Overdue' : 'In progress'))] + $base : $base;
            }
        }
        usort($rows, function ($a, $b) {
            return $a['score'] <=> $b['score'];
        });
        return [
            'columns' => [self::col('name', 'KPI'), self::col('owner', 'Owner'), self::col('target', 'Target'), self::col('total', 'Result so far'), self::col('score', 'Score', 'score'),
                self::col('plan', 'Improvement plan'), self::col('who', 'Person'), self::col('due', 'Due', 'date'), self::col('state', 'Status')],
            'rows' => $rows
        ];
    }

    protected static function progressReport($cycle, $board)
    {
        $people = [];
        foreach (self::active($board) as $item) {
            $who = $item->recorder_id > 0 ? $item->recorder_id : ($item->member_id > 0 ? $item->member_id : $item->resp_id);
            $people[$who] = ($people[$who] ?? []) + ['need' => 0, 'passed' => 0, 'waiting' => 0, 'returned' => 0, 'missing' => 0];
            $people[$who]['need'] += $item->need;
            foreach ($item->rows as $row) {
                $people[$who][$row->status === Result::PASSED ? 'passed' : ($row->status === Result::WAITING ? 'waiting' : 'returned')]++;
            }
            foreach ($item->missing as $n) {
                $people[$who]['missing'] += isset($item->rows[$n]) ? 0 : 1;
            }
        }
        $rows = [];
        foreach ($people as $id => $row) {
            $member = Org::member($id);
            $late = $row['missing'] + $row['returned'];
            $rows[] = ['name' => $id > 0 ? Org::name($id) : Language::get('Not specified'), 'unit' => $member ? Org::unitName($member->unit_id) : '', 'tone' => $late > 0 ? 'low' : ($row['waiting'] > 0 ? 'watch' : 'good')] + $row;
        }
        usort($rows, function ($a, $b) {
            return [$b['missing'] + $b['returned'], $a['name']] <=> [$a['missing'] + $a['returned'], $b['name']];
        });
        return [
            'columns' => [self::col('name', 'Person'), self::col('unit', 'Work unit'), self::col('need', 'Due so far', 'number'), self::col('passed', 'Passed', 'number'), self::col('waiting', 'Waiting for review', 'number'),
                self::col('returned', 'Returned', 'number'), self::col('missing', 'Not sent', 'number')],
            'rows' => $rows,
            'can_remind' => $cycle->status === Cycle::OPEN
        ];
    }

    protected static function completeReport($cycle, $board, $people, $login)
    {
        $linked = [];
        foreach ($board->items as $item) {
            $linked[$item->parent_id] = true;
        }
        $rows = [];
        $states = ['pending' => 'Waiting for Approval', 'returned' => 'Returned', 'draft' => 'Not sent for approval', 'active' => 'In use'];
        foreach ($board->owners as $owner) {
            $sum = Item::weightSum($owner->items);
            $notes = [];
            if ($sum !== 100.0) {
                $notes[] = Language::get('The weights do not add up to 100');
            }
            $notes = array_merge($notes, Item::advice($owner->items));
            $unit = $owner->member_id === 0 ? Org::unit($owner->unit_id) : null;
            if ($unit && $unit->parent_id === 0) {
                $alone = array_filter($owner->items, function ($item) use ($linked) {
                    return $item->status === Item::ACTIVE && !isset($linked[$item->id]);
                });
                if ($alone) {
                    $notes[] = Language::get('No unit or person supports').': '.implode(', ', array_map(function ($item) {
                        return $item->name;
                    }, $alone));
                }
            }
            $rows[] = ['name' => $owner->name, 'unit' => $owner->member_id > 0 ? Org::unitName($owner->unit_id) : '', 'count' => count(Item::planned($owner->items)), 'weight' => $sum, 'state' => Language::get($states[$owner->state] ?? ''),
                'note' => implode(' · ', $notes), 'url' => '/kpi-card?cycle='.$cycle->id.'&owner='.$owner->key, 'tone' => $sum !== 100.0 || $owner->state !== 'active' ? 'low' : ($notes ? 'watch' : 'good')];
        }
        foreach (Org::members() as $id => $member) {
            if (!isset($board->owners['m'.$id]) && Access::canSeeMember($login, $id)) {
                $rows[] = ['name' => $member->name, 'unit' => Org::unitName($member->unit_id), 'count' => 0, 'weight' => 0, 'state' => Language::get('No KPIs yet'), 'note' => '', 'url' => '/kpi-card?cycle='.$cycle->id.'&owner=m'.$id, 'tone' => 'low'];
            }
        }
        usort($rows, function ($a, $b) {
            $order = ['low' => 0, 'watch' => 1, 'good' => 2];
            return $order[$a['tone']] <=> $order[$b['tone']];
        });
        return [
            'columns' => [self::col('name', 'Owner'), self::col('unit', 'Work unit'), self::col('count', 'KPIs', 'number'), self::col('weight', 'Total weight', 'number'), self::col('state', 'Status'), self::col('note', 'To check')],
            'rows' => $rows
        ];
    }

    protected static function gradesReport($cycle, $board, $people)
    {
        $columns = [self::col('name', 'Work unit')];
        foreach ($cycle->grades as $i => $grade) {
            $columns[] = ['key' => 'g'.$i, 'label' => $grade['name'], 'type' => 'number'];
        }
        array_push($columns, self::col('count', 'People', 'number'), self::col('average', 'Average', 'score'));
        $units = [];
        foreach ($people as $person) {
            if ($person->final !== null) {
                $units[$person->unit_id][] = $person;
            }
        }
        $line = function ($name, array $list) use ($cycle) {
            $row = ['name' => $name, 'count' => count($list), 'average' => $list ? round(array_sum(array_map(function ($person) {
                return $person->final;
            }, $list)) / count($list), 2) : null];
            foreach (Evaluation::distribution($cycle, $list) as $i => $grade) {
                $row['g'.$i] = $grade['count'];
            }
            return $row;
        };
        $rows = [];
        foreach (Org::units() as $id => $unit) {
            if (isset($units[$id])) {
                $rows[] = $line($unit->path, $units[$id]);
            }
        }
        $all = $units ? array_merge(...array_values($units)) : [];
        $rows[] = $line(Language::get('Total'), $all) + ['is_total' => true];
        $percent = ['name' => Language::get('Percent')];
        $quota = ['name' => Language::get('Quota (%)')];
        $over = [];
        foreach (Evaluation::distribution($cycle, $all) as $i => $grade) {
            $percent['g'.$i] = $grade['percent'];
            $quota['g'.$i] = $grade['quota'];
            if ($grade['over']) {
                $over[] = $grade['name'];
            }
        }
        $rows[] = $percent + ['is_total' => true];
        if (array_filter($quota, 'is_numeric')) {
            $rows[] = $quota + ['is_total' => true];
        }
        return ['columns' => $columns, 'rows' => $rows, 'notes' => $over ? [Language::get('Over the quota').': '.implode(', ', $over)] : []];
    }

    protected static function gapReport($cycle, $board, $people)
    {
        $columns = [self::col('name', 'Name'), self::col('unit', 'Work unit'), self::col('self', 'Self', 'number'), self::col('supervisor', 'Supervisor', 'number'), self::col('peer', 'Peers', 'number'), self::col('subordinate', 'Team members', 'number'),
            self::col('others', 'Peers and team members', 'number'), self::col('gap', 'Self minus others', 'number'), self::col('comp', 'Competency', 'score')];
        if ($cycle->survey !== Survey::ENDED && $cycle->status < Cycle::CLOSED) {
            return ['columns' => $columns, 'rows' => [], 'notes' => [Language::get('360 results show after the review period ends, so that no one can tell who gave which score')]];
        }
        $rows = [];
        foreach (Survey::summaries($cycle, array_keys($people)) as $id => $summary) {
            $row = ['name' => $people[$id]->name, 'unit' => Org::unitName($people[$id]->unit_id), 'comp' => $summary['score'], 'url' => '/kpi-result?cycle='.$cycle->id.'&member='.$id];
            $others = [];
            foreach (array_keys($summary['groups']) as $relation) {
                $values = array_filter(array_map(function ($one) use ($relation) {
                    return $one['cells'][$relation] ?? null;
                }, $summary['rows']), 'is_numeric');
                $row[$relation] = $values ? round(array_sum($values) / count($values), 2) : null;
                if ($relation !== 'self' && $values) {
                    $others[] = $row[$relation];
                }
            }
            $row['gap'] = isset($row['self']) && $others ? round($row['self'] - array_sum($others) / count($others), 2) : null;
            $rows[] = $row;
        }
        return ['columns' => $columns, 'rows' => $rows, 'notes' => [Language::get('Average level out of 5. Groups with too few answers are merged or left empty.')]];
    }

    protected static function trendReport($cycle, $board, $people, $login)
    {
        $cycles = array_reverse(array_slice(array_values(array_filter(Cycle::all(), function ($row) use ($cycle) {
            return $row->status !== Cycle::SETUP && $row->date_from <= $cycle->date_from;
        })), 0, 6));
        $columns = [self::col('name', 'Work unit')];
        $scores = [];
        foreach ($cycles as $row) {
            $columns[] = ['key' => 'c'.$row->id, 'label' => $row->name, 'type' => 'score'];
            foreach (Board::load($row, [['member_id', 0]])->owners as $owner) {
                $scores[$owner->unit_id]['c'.$row->id] = $owner->score;
            }
        }
        $columns[] = self::col('change', 'Change from the cycle before', 'number');
        $rows = [];
        foreach (Org::units() as $id => $unit) {
            if (isset($scores[$id])) {
                $values = array_values(array_map(function ($row) use ($scores, $id) {
                    return $scores[$id]['c'.$row->id] ?? null;
                }, $cycles));
                $n = count($values);
                $rows[] = ['name' => str_repeat('— ', $unit->depth).$unit->name, 'change' => $n > 1 && $values[$n - 1] !== null && $values[$n - 2] !== null ? round($values[$n - 1] - $values[$n - 2], 2) : null] + $scores[$id];
            }
        }
        return ['columns' => $columns, 'rows' => $rows];
    }
}
