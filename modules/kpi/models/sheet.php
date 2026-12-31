<?php
/**
 * @filesource modules/kpi/models/sheet.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Sheet;

use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Board\Model as Board;
use Kpi\Cycle\Model as Cycle;
use Kpi\Evaluation\Model as Evaluation;
use Kpi\Org\Model as Org;
use Kpi\Score\Model as Score;
use Kpi\Survey\Model as Survey;

/**
 * เนื้อหาใบผลประเมินรายบุคคล — หน้าเว็บและหน้าพิมพ์ใช้ชุดเดียวกัน
 *
 * เจ้าตัวเห็นคะแนน KPI ได้ตลอด ส่วนสมรรถนะ เกรด การปรับ และความเห็นหัวหน้าเห็นเมื่อประกาศผล
 * หัวหน้าและผู้ดูแลเห็นผล 360 เมื่อปิดรับประเมินแล้ว
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model
{
    /**
     * @param object $login
     * @param object $cycle
     * @param int    $id
     *
     * @return array
     */
    public static function get($login, $cycle, $id)
    {
        $closed = $cycle->status >= Cycle::CLOSED;
        $full = (int) $login->id !== (int) $id || $cycle->status === Cycle::ANNOUNCED;
        $row = Evaluation::row($cycle->id, 'm'.(int) $id);
        $member = Org::member($id);
        if ($closed) {
            $detail = $row ? $row->detail : [];
            $items = $detail['items'] ?? [];
            $summary = $detail['survey'] ?? null;
            $kpi = $row ? $row->kpi_score : null;
            $comp = $row ? $row->comp_score : null;
            $final = $row ? $row->final : null;
            $grade = $row ? $row->grade : '';
            $coverage = $row ? $row->coverage : 0;
            $who = ['unit' => $detail['unit'] ?? '', 'position' => $detail['position'] ?? '', 'supervisor' => $detail['supervisor'] ?? ''];
        } else {
            $owner = Board::load($cycle, [['member_id', (int) $id]])->owners['m'.(int) $id] ?? null;
            $items = $owner ? array_values(array_map([Board::class, 'toArray'], array_filter($owner->items, function ($item) {
                return $item->status === \Kpi\Item\Model::ACTIVE;
            }))) : [];
            $summary = $cycle->survey === Survey::ENDED ? (Survey::summaries($cycle, [(int) $id])[(int) $id] ?? null) : null;
            $kpi = $owner ? $owner->score : null;
            $comp = $summary ? $summary['score'] : null;
            $final = Evaluation::combine($cycle, $kpi, $comp);
            $grade = Score::grade($cycle->grades, $final);
            $coverage = $owner ? $owner->coverage : 0;
            $unit = $member ? Org::unit($member->unit_id) : null;
            $who = ['unit' => $unit ? $unit->path : '', 'position' => $member ? $member->position : '', 'supervisor' => Org::name(Org::supervisor($id))];
        }
        if (!$full) {
            $summary = $comp = $final = null;
            $grade = '';
        }
        $relations = Survey::relations();
        $groups = [];
        foreach ($summary['groups'] ?? [] as $relation => $group) {
            $groups[] = ['key' => $relation, 'name' => $relations[$relation], 'n' => $group['n'], 'weight' => $group['weight'], 'hidden' => $group['hidden']];
        }
        $rows = [];
        foreach ($summary['rows'] ?? [] as $one) {
            $rows[] = [
                'name' => $one['name'], 'average' => $one['average'], 'expected' => $one['expected'], 'percent' => $one['percent'], 'tone' => Score::tone($one['percent']),
                'cells' => array_map(function ($group) use ($one) {
                    $value = $one['cells'][$group['key']] ?? null;
                    return ['name' => $group['name'], 'value' => $value, 'width' => $value === null ? 0 : (int) round($value * 20)];
                }, $groups)
            ];
        }
        $comments = [];
        foreach (['strength' => 'What this person does well', 'improve' => 'What this person could improve'] as $kind => $title) {
            foreach ($summary['comments'][$kind] ?? [] as $comment) {
                $comments[] = ['title' => Language::get($title), 'from' => $relations[$comment['from']] ?? '', 'text' => $comment['text']];
            }
        }
        $adjust = $full && $row && $closed ? $row->adjust : 0.0;
        return [
            'row' => $row,
            'name' => Org::name($id), 'unit' => $who['unit'], 'position' => $who['position'], 'supervisor' => $who['supervisor'],
            'cycle_id' => (string) $cycle->id, 'cycle_name' => $cycle->name, 'cycle_status' => Cycle::statuses()[$cycle->status], 'date_from' => $cycle->date_from, 'date_to' => $cycle->date_to, 'closed' => $closed, 'full' => $full,
            'items' => $items, 'has_items' => $items !== [], 'kpi' => $kpi, 'comp' => $comp, 'kpi_weight' => $cycle->kpi_weight, 'comp_weight' => 100 - $cycle->kpi_weight, 'has_comp' => $cycle->kpi_weight < 100,
            'adjust' => $adjust, 'adjust_reason' => $adjust != 0 ? $row->adjust_reason : '', 'final' => $final, 'grade' => $grade, 'tone' => Score::tone($final), 'coverage' => $coverage,
            'groups' => $groups, 'has_survey' => $rows !== [], 'survey_rows' => $rows, 'comments' => $comments, 'has_comments' => $comments !== [], 'hidden_groups' => count(array_filter($groups, function ($group) {
                return $group['hidden'];
            })) > 0,
            'anon_min' => $cycle->anon_min, 'comment' => $full && $row ? (string) $row->comment : '', 'comment_by' => $full && $row ? Org::name($row->comment_by) : ''
        ];
    }
}
