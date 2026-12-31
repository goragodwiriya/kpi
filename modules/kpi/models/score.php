<?php
/**
 * @filesource modules/kpi/models/score.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Score;

/**
 * ตัวคิดคะแนน — คณิตศาสตร์ล้วน ไม่แตะฐานข้อมูล
 *
 * กติกา (array): mode, target, params, agg, ratio, targets
 *   up      ยิ่งมากยิ่งดี      คะแนน = ผล ÷ เป้า × 100
 *   down    ยิ่งน้อยยิ่งดี     เป้า = 100 คะแนน · params.worst = 0 คะแนน ไล่ตามสัดส่วน
 *   range   อยู่ในช่วง        params.low ถึง params.high = 100 นอกนั้น 0
 *   levels  ตามเกณฑ์          params.values กับ params.scores · smooth = ไล่คะแนนระหว่างระดับ
 *                              ต่ำกว่าระดับแรก = 0
 *   step    ขั้นความสำเร็จ     ผล ÷ จำนวนขั้น × 100 ไม่เกิน 100
 *
 * ยังไม่มีผล = null ไม่ใช่ 0 ทุกที่
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model
{
    const MODES = ['up', 'down', 'range', 'levels', 'step'];
    const AGGS = ['sum', 'avg', 'last', 'max'];

    /** เส้นแบ่งสี: ตามเป้า / น่าห่วง / ต่ำกว่าเป้า */
    const GOOD = 90;
    const WATCH = 70;

    /**
     * คะแนนของผลหนึ่งค่า
     *
     * @param array      $rule
     * @param float|null $value
     * @param float      $k     สัดส่วนของเป้าที่ควรทำได้ถึงตอนนี้ (รวมสะสมครึ่งทาง = 0.5)
     * @param float      $cap   เพดานคะแนน
     *
     * @return float|null
     */
    public static function point(array $rule, $value, $k = 1, $cap = 100)
    {
        if ($value === null || !is_finite((float) $value)) {
            return null;
        }
        $value = (float) $value;
        $params = $rule['params'];
        $target = $rule['target'] === null ? null : (float) $rule['target'] * $k;
        switch ($rule['mode']) {
            case 'up':
                return $target > 0 ? self::clamp($value / $target * 100, $cap) : null;
            case 'step':
                return $target > 0 ? self::clamp($value / $target * 100, 100) : null;
            case 'down':
                $worst = isset($params['worst']) ? (float) $params['worst'] * $k : null;
                if ($target === null || $worst === null || $worst <= $target) {
                    return null;
                }
                return self::clamp(($worst - $value) / ($worst - $target) * 100, $cap);
            case 'range':
                if (!isset($params['low'], $params['high'])) {
                    return null;
                }
                return $value >= $params['low'] && $value <= $params['high'] ? 100.0 : 0.0;
            case 'levels':
                return self::levels($params, $value, $k, $cap);
        }
        return null;
    }

    /**
     * @param array $params
     * @param float $value
     * @param float $k
     * @param float $cap
     *
     * @return float|null
     */
    protected static function levels(array $params, $value, $k, $cap)
    {
        $values = array_values($params['values'] ?? []);
        $scores = array_values($params['scores'] ?? []);
        $n = count($values);
        if ($n === 0 || $n !== count($scores)) {
            return null;
        }
        $up = $values[$n - 1] >= $values[0];
        $hit = -1;
        foreach ($values as $i => $level) {
            $level *= $k;
            if ($up ? $value >= $level : $value <= $level) {
                $hit = $i;
            }
        }
        if ($hit < 0) {
            return 0.0;
        }
        $score = (float) $scores[$hit];
        if (!empty($params['smooth']) && $hit < $n - 1) {
            $from = $values[$hit] * $k;
            $to = $values[$hit + 1] * $k;
            $score += ($scores[$hit + 1] - $scores[$hit]) * ($to == $from ? 0 : ($value - $from) / ($to - $from));
        }
        return self::clamp($score, $cap);
    }

    /**
     * @param float $score
     * @param float $cap
     *
     * @return float
     */
    protected static function clamp($score, $cap)
    {
        return max(0.0, min((float) $cap, (float) $score));
    }

    /**
     * ผลของหนึ่งงวด (ตัวเลขร้อยละ = ตัวตั้ง ÷ ตัวหาร × 100)
     *
     * @param object $row value num den
     *
     * @return float|null
     */
    public static function value($row)
    {
        if ($row->den !== null) {
            return (float) $row->den == 0.0 ? null : (float) $row->num / (float) $row->den * 100;
        }
        return $row->value === null ? null : (float) $row->value;
    }

    /**
     * รวมผลหลายงวด — ร้อยละรวมตัวตั้งและตัวหารก่อนหาร
     *
     * @param array $rule
     * @param array $rows งวด => แถว
     *
     * @return float|null
     */
    public static function total(array $rule, array $rows)
    {
        if (!$rows) {
            return null;
        }
        ksort($rows);
        if (!empty($rule['ratio']) && ($rule['agg'] === 'avg' || $rule['agg'] === 'sum')) {
            $num = $den = 0;
            foreach ($rows as $row) {
                $num += (float) $row->num;
                $den += (float) $row->den;
            }
            return $den == 0 ? null : $num / $den * 100;
        }
        $values = array_filter(array_map([self::class, 'value'], $rows), function ($v) {
            return $v !== null;
        });
        if (!$values) {
            return null;
        }
        switch ($rule['agg']) {
            case 'sum':
                return array_sum($values);
            case 'last':
                return end($values);
            case 'max':
                return max($values);
        }
        return array_sum($values) / count($values);
    }

    /**
     * สัดส่วนของเป้าทั้งรอบที่ควรทำได้จากงวดที่มีผลแล้ว
     *
     * @param array $rule
     * @param int[] $periods งวดที่มีผล
     * @param int   $count   จำนวนงวดทั้งรอบ
     *
     * @return float
     */
    public static function expected(array $rule, array $periods, $count)
    {
        $targets = isset($rule['targets']) ? $rule['targets'] : [];
        $target = (float) $rule['target'];
        if ($targets && $target != 0 && $periods) {
            $picked = array_filter(array_map(function ($n) use ($targets) {
                return $targets[$n] ?? null;
            }, $periods), 'is_numeric');
            if (count($picked) === count($periods)) {
                if ($rule['agg'] === 'sum') {
                    return array_sum($picked) / $target;
                }
                return $rule['agg'] === 'avg' ? array_sum($picked) / count($picked) / $target : $targets[max($periods)] / $target;
            }
        }
        return $rule['agg'] === 'sum' && empty($rule['ratio']) ? count($periods) / max(1, $count) : 1;
    }

    /**
     * คะแนนของ KPI หนึ่งตัวจากงวดที่ตรวจผ่านแล้ว
     *
     * @param array $rule
     * @param array $rows  งวด => แถวที่ตรวจผ่านแล้ว
     * @param int   $count จำนวนงวดทั้งรอบ
     * @param float $cap
     * @param bool  $final ปิดรอบแบบงวดที่ขาดได้ 0
     *
     * @return array ['total' => ผลรวม, 'score' => คะแนน]
     */
    public static function item(array $rule, array $rows, $count, $cap = 100, $final = false)
    {
        $total = self::total($rule, $rows);
        if ($total === null) {
            return ['total' => null, 'score' => $final ? 0.0 : null];
        }
        $k = self::expected($rule, array_keys($rows), $count);
        if ($rule['mode'] === 'range') {
            // อยู่ในช่วงต้องดูทีละงวด — ค่าเฉลี่ยของงวดที่หลุดบนกับหลุดล่างอาจอยู่ในช่วงพอดี
            $points = [];
            foreach ($rows as $row) {
                $points[] = self::point($rule, self::value($row), 1, $cap);
            }
            $points = array_filter($points, 'is_numeric');
            $score = $points ? array_sum($points) / count($points) : null;
        } else {
            $score = self::point($rule, $total, $k > 0 ? $k : 1, $cap);
        }
        if ($final && $score !== null && count($rows) < $count) {
            $part = $score * count($rows) / max(1, $count);
            // ยอดสะสมหรือค่าสูงสุดที่ทำได้แล้ว ไม่ลดลงเพราะงวดที่ขาด
            $score = in_array($rule['agg'], ['sum', 'max'], true) && empty($rule['ratio']) && self::rising($rule) ? max($part, (float) self::point($rule, $total, 1, $cap)) : $part;
        }
        return ['total' => round($total, 4), 'score' => $score === null ? null : round($score, 2)];
    }

    /**
     * ผลมากขึ้นคะแนนไม่ลดลง
     *
     * @param array $rule
     *
     * @return bool
     */
    protected static function rising(array $rule)
    {
        if ($rule['mode'] === 'levels') {
            $values = array_values($rule['params']['values'] ?? []);
            return $values && end($values) >= $values[0];
        }
        return $rule['mode'] === 'up' || $rule['mode'] === 'step';
    }

    /**
     * คะแนนรวมถ่วงน้ำหนัก ข้ามรายการที่ยังไม่มีคะแนน (น้ำหนักที่เหลือขยายตามสัดส่วน)
     *
     * @param array $parts [[น้ำหนัก, คะแนน|null], ...]
     *
     * @return float|null
     */
    public static function weighted(array $parts)
    {
        $weight = $sum = 0;
        foreach ($parts as $part) {
            if ($part[1] !== null && $part[0] > 0) {
                $weight += $part[0];
                $sum += $part[0] * $part[1];
            }
        }
        return $weight > 0 ? round($sum / $weight, 2) : null;
    }

    /**
     * @param array      $grades [['name', 'min', 'quota'], ...] เรียงจากสูงลงต่ำ
     * @param float|null $score
     *
     * @return string
     */
    public static function grade(array $grades, $score)
    {
        if ($score === null) {
            return '';
        }
        foreach ($grades as $grade) {
            if (round($score, 2) >= $grade['min']) {
                return $grade['name'];
            }
        }
        $last = end($grades);
        return $last ? $last['name'] : '';
    }

    /**
     * สีของคะแนน
     *
     * @param float|null $score
     *
     * @return string good | watch | low | none
     */
    public static function tone($score)
    {
        return $score === null ? 'none' : ($score >= self::GOOD ? 'good' : ($score >= self::WATCH ? 'watch' : 'low'));
    }

    /**
     * แบ่งน้ำหนักให้รวม 100 พอดี ตามสัดส่วนเดิม (เศษให้ตัวที่เศษมากที่สุดก่อน)
     *
     * @param array $weights key => น้ำหนัก
     * @param int   $sum
     *
     * @return array key => int
     */
    public static function spread(array $weights, $sum = 100)
    {
        if (!$weights) {
            return [];
        }
        $total = array_sum($weights);
        $exact = [];
        foreach ($weights as $key => $weight) {
            $exact[$key] = $total > 0 ? $weight * $sum / $total : $sum / count($weights);
        }
        $result = array_map('intval', array_map('floor', $exact));
        $left = $sum - array_sum($result);
        $order = array_keys($exact);
        usort($order, function ($a, $b) use ($exact, $result) {
            return ($exact[$b] - $result[$b]) <=> ($exact[$a] - $result[$a]);
        });
        foreach ($order as $key) {
            if ($left-- <= 0) {
                break;
            }
            $result[$key]++;
        }
        return $result;
    }
}
