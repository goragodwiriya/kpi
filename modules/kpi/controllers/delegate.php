<?php
/**
 * @filesource modules/kpi/controllers/delegate.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Delegate;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Input\Model as Input;
use Kpi\Org\Model as Org;

/**
 * คนแทนของฉัน: ตรวจผลและเห็นชอบเป้าแทนในช่วงวันที่ที่ตั้งไว้ (ไม่รวมแบบประเมิน 360 องศา)
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Base\Controller
{
    /**
     * GET api/kpi/delegate/get
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function get(Request $request)
    {
        return $this->read($request, function ($login) {
            $today = date('Y-m-d');
            $lists = [];
            foreach (['mine' => ['member_id', 'delegate_id'], 'for_me' => ['delegate_id', 'member_id']] as $key => $columns) {
                $lists[$key] = array_map(function ($row) use ($columns, $today) {
                    return ['id' => (int) $row->id, 'name' => Org::name($row->{$columns[1]}), 'date_from' => $row->date_from, 'date_to' => $row->date_to, 'active' => $row->date_from <= $today];
                }, \Kotchasan\DB::create()->select('kpi_delegate', [[$columns[0], (int) $login->id], ['date_to', '>=', $today]], ['orderBy' => ['date_from' => 'ASC']]));
            }
            return $this->page($lists + ['delegate_id' => '', 'date_from' => $today, 'date_to' => $today], [
                'delegate_id' => self::withEmpty(Org::memberOptions(array_values(array_diff(array_keys(Org::members()), [(int) $login->id]))), 'Please select')
            ]);
        });
    }

    /**
     * POST api/kpi/delegate/save
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function save(Request $request)
    {
        return $this->write($request, function ($login) use ($request) {
            $id = self::int($request->post('delegate_id'));
            $from = Input::date($request->post('date_from'));
            $to = Input::date($request->post('date_to'));
            $errors = [];
            if (!Org::member($id) || $id === (int) $login->id) {
                $errors['delegate_id'] = Language::get('Please select from the list');
            }
            if ($from === null) {
                $errors['date_from'] = Language::get('Invalid date');
            }
            if ($to === null || $to < $from || $to < date('Y-m-d')) {
                $errors['date_to'] = Language::get('The last day must not be before the first day or today');
            }
            if ($errors) {
                return $this->formErrorResponse($errors, 400);
            }
            \Kotchasan\DB::create()->insert('kpi_delegate', ['member_id' => (int) $login->id, 'delegate_id' => $id, 'date_from' => $from, 'date_to' => $to, 'created_at' => date('Y-m-d H:i:s')]);
            self::audit('Save', 'Set KPI stand-in '.Org::name($id).' '.$from.' - '.$to, $login->id, $id);
            return $this->done();
        });
    }

    /**
     * POST api/kpi/delegate/cancel
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function cancel(Request $request)
    {
        return $this->write($request, function ($login) use ($request) {
            $id = self::int($request->post('id'));
            if (\Kotchasan\DB::create()->delete('kpi_delegate', [['id', $id], ['member_id', (int) $login->id]], 0) === 0) {
                return $this->missing();
            }
            self::audit('Delete', 'Cancel KPI stand-in #'.$id, $login->id, $id);
            return $this->done('Cancelled');
        });
    }
}
