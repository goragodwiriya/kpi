<?php
/**
 * @filesource modules/kpi/controllers/edit.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Edit;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Cycle\Model as Cycle;
use Kpi\Input\Model as Input;
use Kpi\Item\Model as Item;
use Kpi\Org\Model as Org;
use Kpi\Score\Model as Score;

/**
 * ตั้งหรือแก้ KPI หนึ่งตัว
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/edit/get?id= | ?cycle=&owner=[&measure=]
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function get(Request $request)
    {
        return $this->read($request, function ($login) use ($request) {
            $item = Item::get(self::int($request->get('id')));
            $cycle = $item ? Cycle::get($item->cycle_id) : $this->cycle($request);
            list($unitId, $memberId) = $item ? [$item->unit_id, $item->member_id] : Item::parseOwner(self::line($request->get('owner'), 12) ?: 'm'.(int) $login->id);
            if (!$cycle || (!$item && self::int($request->get('id')) > 0) || ($memberId > 0 ? !Org::member($memberId) : !Org::unit($unitId))) {
                return $this->missing();
            }
            if (!Access::canEditCard($login, $unitId, $memberId)) {
                return $this->denied();
            }
            $source = $item ? Item::after($item) : self::blank($cycle, $unitId, $memberId, \Kpi\Library\Model::get(self::int($request->get('measure'))));
            $params = $source->params;
            $periods = Cycle::periods($cycle, $source->freq);
            $measures = [];
            foreach (\Kpi\Library\Model::all() as $row) {
                $measures[] = ['value' => (string) $row->id, 'text' => ($row->field === '' ? '' : $row->field.': ').$row->name];
            }
            return $this->page([
                'id' => $item ? $item->id : 0,
                'is_new' => !$item,
                'in_use' => $item && $item->status === Item::ACTIVE,
                'cycle' => $cycle->id,
                'cap' => $cycle->cap,
                'owner' => Item::ownerKey($unitId, $memberId),
                'owner_name' => Item::ownerName($unitId, $memberId),
                'is_unit' => $memberId === 0,
                'card_url' => '/kpi-card?cycle='.$cycle->id.'&owner='.Item::ownerKey($unitId, $memberId),
                'measure' => '',
                'name' => $source->name,
                'unit_name' => $source->unit_name,
                'target' => self::plain($source->target),
                'resp_id' => (string) $source->resp_id,
                'recorder_id' => $source->recorder_id > 0 ? (string) $source->recorder_id : '',
                'mode' => $source->mode,
                'worst' => self::plain($params['worst'] ?? null),
                'low' => self::plain($params['low'] ?? null),
                'high' => self::plain($params['high'] ?? null),
                'levels' => implode(', ', array_map([self::class, 'plain'], $params['values'] ?? [])),
                'scores' => implode(', ', array_map([self::class, 'plain'], $params['scores'] ?? self::defaultScores($cycle))),
                'smooth' => !empty($params['smooth']),
                'agg' => $source->agg,
                'ratio' => $source->ratio === 1,
                'freq' => (string) $source->freq,
                'locked_shape' => $item && \Kpi\Result\Model::rows([$item->id]) !== [],
                'weight' => $item ? self::plain($source->weight) : '',
                'category' => $source->category,
                'parent_id' => $source->parent_id > 0 ? (string) $source->parent_id : '',
                'definition' => (string) $source->definition,
                'source' => $source->source,
                'use_targets' => $source->targets !== [],
                'periods' => array_values(array_map(function ($period) use ($source) {
                    return ['n' => $period['n'], 'label' => $period['label'], 'name' => 'targets['.$period['n'].']', 'value' => self::plain($source->targets[$period['n']] ?? null)];
                }, $periods))
            ], [
                'measure' => self::withEmpty($measures, 'Start from blank'),
                'mode' => self::options(Item::modes()),
                'agg' => self::options(Item::aggs()),
                'freq' => self::options(array_combine(Cycle::FREQS, array_map([Item::class, 'freqText'], Cycle::FREQS))),
                'category' => self::options(Item::categories(), 'Not specified'),
                'resp_id' => self::withEmpty(Org::memberOptions(), 'Please select'),
                'recorder_id' => self::withEmpty(Org::memberOptions(), 'The person responsible'),
                'parent_id' => self::withEmpty(self::parents($cycle, $unitId, $memberId, $item ? $item->id : 0), 'Not linked')
            ]);
        });
    }

    /**
     * ตัวเลขแบบพิมพ์แก้ต่อได้ (ไม่มีจุลภาค)
     *
     * @param mixed $value
     *
     * @return string
     */
    protected static function plain($value)
    {
        return $value === null || $value === '' ? '' : rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');
    }

    /**
     * คะแนนของแต่ละระดับที่เสนอให้
     *
     * @param object $cycle
     *
     * @return array
     */
    protected static function defaultScores($cycle)
    {
        return [20, 40, 60, 80, 100];
    }

    /**
     * ค่าตั้งต้นของ KPI ใหม่ (จากคลังถ้าเลือก)
     *
     * @param object      $cycle
     * @param int         $unitId
     * @param int         $memberId
     * @param object|null $measure
     *
     * @return object
     */
    protected static function blank($cycle, $unitId, $memberId, $measure)
    {
        $item = (object) [
            'name' => '', 'unit_name' => '', 'target' => null, 'mode' => 'up', 'params' => [], 'agg' => 'sum', 'ratio' => 0, 'freq' => $cycle->freq, 'weight' => 0, 'category' => '', 'parent_id' => 0,
            'definition' => '', 'source' => '', 'targets' => [], 'resp_id' => $memberId > 0 ? $memberId : Org::head($unitId), 'recorder_id' => 0
        ];
        if ($measure) {
            foreach (['name', 'unit_name', 'mode', 'params', 'agg', 'ratio', 'category', 'definition', 'source'] as $name) {
                $item->$name = $measure->$name;
            }
        }
        return $item;
    }

    /**
     * KPI ชั้นบนที่ผูกได้: ของหน่วยงานตัวเอง (สำหรับ KPI รายคน) และของหน่วยงานชั้นบน
     *
     * @param object $cycle
     * @param int    $unitId
     * @param int    $memberId
     * @param int    $except
     *
     * @return array
     */
    protected static function parents($cycle, $unitId, $memberId, $except)
    {
        $units = Org::above($unitId);
        if ($memberId === 0) {
            array_shift($units);
        }
        $result = [];
        foreach ($units as $id) {
            foreach (Item::card($cycle->id, $id, 0) as $item) {
                if ($item->id !== $except) {
                    $result[] = ['value' => (string) $item->id, 'text' => Org::unitName($id).': '.$item->name];
                }
            }
        }
        return $result;
    }

    /**
     * ค่าจากฟอร์ม
     *
     * @param Request $request
     * @param array   $errors
     *
     * @return array
     */
    protected static function posted(Request $request, array &$errors)
    {
        $mode = self::line($request->post('mode'), 10);
        $target = Input::number($request->post('target'));
        $params = [];
        if ($mode === 'down') {
            $worst = Input::number($request->post('worst'));
            // ไม่ได้กรอกค่าแย่สุด = สองเท่าของเป้า
            $params['worst'] = $worst === null && $target !== null && self::line($request->post('worst')) === '' ? ($target > 0 ? $target * 2 : 1) : $worst;
        } elseif ($mode === 'range') {
            $params = array_filter(['low' => Input::number($request->post('low')), 'high' => Input::number($request->post('high'))], 'is_float');
            $target = null;
        } elseif ($mode === 'levels') {
            $lists = [];
            foreach (['levels' => 'values', 'scores' => 'scores'] as $field => $name) {
                $lists[$name] = [];
                foreach (preg_split('/[;,\/\s]+/', self::line($request->post($field), 255), -1, PREG_SPLIT_NO_EMPTY) as $part) {
                    $number = Input::number($part);
                    if ($number === null) {
                        $errors[$field] = Language::get('Enter numbers separated by commas');
                        break;
                    }
                    $lists[$name][] = $number;
                }
            }
            if (!$lists['scores'] && $lists['values']) {
                // ไม่ได้กรอกคะแนน = แบ่งเท่ากันถึง 100 เช่น 5 ระดับ = 20 40 60 80 100
                $n = count($lists['values']);
                for ($i = 1; $i <= $n; $i++) {
                    $lists['scores'][] = round($i * 100 / $n, 2);
                }
            }
            $params = $lists + ['smooth' => self::int($request->post('smooth')) === 1 ? 1 : 0];
            $target = $lists['values'] ? end($lists['values']) : null;
        }
        $data = [
            'mode' => in_array($mode, Score::MODES, true) ? $mode : 'up',
            'target' => $target,
            'params' => $params,
            'agg' => in_array(self::line($request->post('agg')), Score::AGGS, true) ? self::line($request->post('agg')) : 'sum',
            'ratio' => self::int($request->post('ratio')) === 1 ? 1 : 0,
            'freq' => in_array(self::int($request->post('freq')), Cycle::FREQS, true) ? self::int($request->post('freq')) : 1,
            'targets' => []
        ];
        if ($data['ratio'] === 1 && ($data['agg'] === 'sum' || $data['agg'] === 'max')) {
            $data['agg'] = 'avg';
        }
        if ($data['mode'] === 'range' && $data['agg'] === 'sum') {
            $data['agg'] = 'avg';
        }
        return $data;
    }

    /**
     * POST api/kpi/edit/preview ตัวอย่างคะแนนตามที่กรอกอยู่ (ไม่บันทึก)
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function preview(Request $request)
    {
        return $this->write($request, function () use ($request) {
            $cycle = $this->cycle($request);
            $errors = [];
            $data = self::posted($request, $errors);
            $errors += Item::check($data);
            $cap = $cycle ? $cycle->cap : 100;
            $rows = [];
            if (!$errors) {
                $rule = $data;
                $unit = self::line($request->post('unit_name'), 30);
                $try = Input::number($request->post('try'));
                foreach ($try === null ? self::samples($data) : [$try] as $value) {
                    $score = Score::point($rule, $value, 1, $cap);
                    $rows[] = ['value' => Item::num($value).($unit === '' ? '' : ' '.$unit), 'score' => $score === null ? null : round($score, 2), 'tone' => Score::tone($score), 'width' => $score === null ? 0 : min(100, (int) round($score))];
                }
            }
            return $this->successResponse(['rows' => $rows, 'message' => $errors ? '' : self::explain($data)], '');
        });
    }

    /**
     * ค่าตัวอย่างที่น่าดู
     *
     * @param array $data
     *
     * @return array
     */
    protected static function samples(array $data)
    {
        $target = $data['target'];
        switch ($data['mode']) {
            case 'down':
                $worst = $data['params']['worst'];
                return [$target, round(($target + $worst) / 2, 2), $worst];
            case 'range':
                return [$data['params']['low'], $data['params']['high'], round($data['params']['high'] + max(1, $data['params']['high'] - $data['params']['low']) / 2, 2)];
            case 'levels':
                return $data['params']['values'];
            case 'step':
                return array_values(array_unique([ceil($target / 3), ceil($target * 2 / 3), $target]));
        }
        return [$target, round($target * 0.9, 2), round($target * 0.5, 2)];
    }

    /**
     * วิธีคิดเป็นประโยค
     *
     * @param array $data
     *
     * @return string
     */
    protected static function explain(array $data)
    {
        $texts = [
            'up' => 'The score grows with the result until it reaches the target',
            'down' => 'At or below the target gives 100. The worst value gives 0.',
            'range' => 'Each period inside the range gives 100, outside gives 0',
            'levels' => !empty($data['params']['smooth']) ? 'Between two levels the score grows in proportion. Below the first level gives 0.' : 'The highest level reached gives the score. Below the first level gives 0.',
            'step' => 'Steps done divided by all steps'
        ];
        return Language::get($texts[$data['mode']]);
    }

    /**
     * POST api/kpi/edit/save
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function save(Request $request)
    {
        return $this->write($request, function ($login) use ($request) {
            $id = self::int($request->post('id'));
            $item = Item::get($id);
            $cycle = $item ? Cycle::get($item->cycle_id) : $this->cycle($request);
            list($unitId, $memberId) = $item ? [$item->unit_id, $item->member_id] : Item::parseOwner(self::line($request->post('owner'), 12));
            if (!$cycle || ($id > 0 && !$item) || ($memberId > 0 ? !Org::member($memberId) : !Org::unit($unitId))) {
                return $this->missing();
            }
            if (!Access::canEditCard($login, $unitId, $memberId)) {
                return $this->denied();
            }
            if ($cycle->status >= Cycle::CLOSED) {
                return $this->errorResponse(Language::get('This cycle is closed'), 400);
            }
            $errors = [];
            $data = self::posted($request, $errors);
            $data['name'] = self::line($request->post('name'), 200);
            if ($data['name'] === '') {
                $errors['name'] = Language::get('Please fill in');
            }
            $data['unit_name'] = self::line($request->post('unit_name'), 30);
            $errors += Item::check($data);
            if ($item && $item->status === Item::ACTIVE && ($item->freq !== $data['freq'] || $item->ratio !== $data['ratio']) && \Kpi\Result\Model::rows([$item->id])) {
                $errors['freq'] = Language::get('Results were already sent, so how often and the ratio setting cannot change');
            }
            if (self::int($request->post('use_targets')) === 1 && !$errors) {
                $data['targets'] = self::targets($request, $cycle, $data, $errors);
            }
            $people = Org::members();
            if ($memberId > 0) {
                $data['resp_id'] = $memberId;
            } else {
                $data['resp_id'] = self::int($request->post('resp_id'));
                if (!isset($people[$data['resp_id']])) {
                    $errors['resp_id'] = Language::get('Please select from the list');
                }
            }
            $recorder = self::int($request->post('recorder_id'));
            $data['recorder_id'] = isset($people[$recorder]) && $recorder !== $data['resp_id'] ? $recorder : 0;
            $parent = self::int($request->post('parent_id'));
            $data['parent_id'] = in_array((string) $parent, array_column(self::parents($cycle, $unitId, $memberId, $id), 'value'), true) ? $parent : 0;
            $category = self::line($request->post('category'), 20);
            $data['category'] = in_array($category, Item::CATEGORIES, true) ? $category : '';
            $data['definition'] = self::text($request->post('definition'), 2000);
            $data['source'] = self::line($request->post('source'), 150);
            $weightText = self::line($request->post('weight'));
            $weight = Input::number($weightText);
            if ($weightText !== '' && ($weight === null || $weight < 0 || $weight > 100)) {
                $errors['weight'] = Language::get('Enter a number from 0 to 100');
            }
            if ($errors) {
                return $this->formErrorResponse($errors, 400);
            }
            Item::atomic(function () use ($item, $data, $weight, $cycle, $unitId, $memberId, $login) {
                if ($item || $weight !== null) {
                    $data['weight'] = $weight === null ? Item::after($item)->weight : round($weight, 2);
                }
                $newId = Item::save($item, $data + ($item ? [] : ['cycle_id' => $cycle->id, 'unit_id' => $unitId, 'member_id' => $memberId]), $login->id);
                if (!$item && $weight === null) {
                    Item::spread(Item::card($cycle->id, $unitId, $memberId), $login->id, $newId);
                }
            });
            return $this->done('Saved successfully', '/kpi-card?cycle='.$cycle->id.'&owner='.Item::ownerKey($unitId, $memberId));
        });
    }

    /**
     * เป้ารายงวด
     *
     * @param Request $request
     * @param object  $cycle
     * @param array   $data
     * @param array   $errors
     *
     * @return array
     */
    protected static function targets(Request $request, $cycle, array $data, array &$errors)
    {
        if (!in_array($data['mode'], ['up', 'down'], true)) {
            return [];
        }
        $posted = $request->post('targets', []);
        $posted = $posted instanceof \Kotchasan\Http\Inputs ? $posted->toString() : [];
        $result = [];
        foreach (array_keys(Cycle::periods($cycle, $data['freq'])) as $n) {
            $value = Input::number($posted[$n] ?? '');
            if ($value === null) {
                $errors['targets'] = Language::get('Fill in the target of every period');
                return [];
            }
            $result[$n] = $value;
        }
        if ($data['agg'] === 'sum' && $data['ratio'] === 0 && abs(array_sum($result) - $data['target']) > 0.01) {
            $errors['targets'] = Language::get('The period targets add up to').' '.Item::num(array_sum($result)).' '.Language::get('but the target is').' '.Item::num($data['target']);
        }
        return $result;
    }

    /**
     * งานกับ KPI ตัวเดียวที่ไม่ต้องใช้ฟอร์ม
     *
     * @param Request  $request
     * @param callable $callback fn($login, $item)
     *
     * @return \Kotchasan\Http\Response
     */
    protected function onItem(Request $request, callable $callback)
    {
        return $this->write($request, function ($login) use ($request, $callback) {
            $item = Item::get(self::int($request->post('id')));
            if (!$item || $item->status === Item::CANCELLED) {
                return $this->missing();
            }
            if (!Access::canEditCard($login, $item->unit_id, $item->member_id)) {
                return $this->denied();
            }
            if (Cycle::get($item->cycle_id)->status >= Cycle::CLOSED) {
                return $this->errorResponse(Language::get('This cycle is closed'), 400);
            }
            return $callback($login, $item);
        });
    }

    /**
     * POST api/kpi/edit/remove ลบร่าง หรือเสนอเลิกใช้
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function remove(Request $request)
    {
        return $this->onItem($request, function ($login, $item) {
            Item::remove($item, $login->id);
            return $this->done($item->status === Item::ACTIVE ? 'Marked to stop. Send the card for approval.' : 'Deleted', '/kpi-card?cycle='.$item->cycle_id.'&owner='.$item->owner);
        });
    }

    /**
     * POST api/kpi/edit/skip เสนอไม่วัดในรอบนี้ / กลับมาวัด
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function skip(Request $request)
    {
        return $this->onItem($request, function ($login, $item) {
            if ($item->status !== Item::ACTIVE) {
                return $this->errorResponse(Language::get('Only a KPI in use can be skipped'), 400);
            }
            Item::save($item, ['skip' => Item::after($item)->skip ? 0 : 1], $login->id);
            return $this->done('Changed. Send the card for approval.', '/kpi-card?cycle='.$item->cycle_id.'&owner='.$item->owner);
        });
    }

    /**
     * POST api/kpi/edit/discard ยกเลิกการแก้ที่ยังไม่ผ่าน
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function discard(Request $request)
    {
        return $this->onItem($request, function ($login, $item) {
            Item::discard($item);
            return $this->done('Changes discarded');
        });
    }
}
