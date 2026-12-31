<?php
/**
 * @filesource modules/kpi/controllers/unit.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Unit;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Org\Model as Org;

/**
 * หน่วยงาน หัวหน้า และกลุ่มตำแหน่ง
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Admin\Controller
{
    /**
     * GET api/kpi/unit/all
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function all(Request $request)
    {
        return $this->view($request, function () {
            $counts = array_count_values(array_map(function ($member) {
                return (int) $member->unit_id;
            }, Org::members()));
            $units = [];
            foreach (Org::units() as $id => $unit) {
                $head = Org::head($id);
                $units[] = ['id' => $id, 'name' => $unit->name, 'depth' => 'kpi-depth'.min(4, $unit->depth), 'head' => $head > 0 ? Org::name($head) : '', 'count' => $counts[$id] ?? 0];
            }
            $groups = [];
            foreach (Org::groups() as $id => $name) {
                $groups[] = ['id' => $id, 'name' => $name];
            }
            return $this->page(['units' => $units, 'groups' => $groups]);
        });
    }

    /**
     * GET api/kpi/unit/form?id=[&parent=] หน้าต่างเพิ่ม/แก้หน่วยงาน
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function form(Request $request)
    {
        return $this->view($request, function () use ($request) {
            $unit = Org::unit(self::int($request->get('id')));
            $below = $unit ? Org::under($unit->id) : [];
            return $this->modal('unit', $unit ? '{LNG_Edit unit}' : '{LNG_Add unit}', [
                'id' => $unit ? (int) $unit->id : 0, 'name' => $unit ? $unit->name : '', 'parent_id' => (string) ($unit ? $unit->parent_id : self::int($request->get('parent'))), 'head_id' => $unit && $unit->head_id > 0 ? (string) $unit->head_id : '', 'sort_order' => $unit ? (int) $unit->sort_order : 0
            ], ['parent_id' => self::withEmpty(Org::unitOptions(array_values(array_diff(array_keys(Org::units()), $below))), 'Top level', '0'), 'head_id' => self::withEmpty(Org::memberOptions(), 'Not specified')]);
        });
    }

    /**
     * POST api/kpi/unit/save
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function save(Request $request)
    {
        return $this->change($request, function ($login) use ($request) {
            $id = self::int($request->post('id'));
            $parent = self::int($request->post('parent_id'));
            $head = self::int($request->post('head_id'));
            $name = self::line($request->post('name'), 150);
            if ($id > 0 && !Org::unit($id)) {
                return $this->missing();
            }
            $errors = [];
            if ($name === '') {
                $errors['name'] = Language::get('Please fill in');
            }
            if ($parent > 0 && (!Org::unit($parent) || ($id > 0 && in_array($parent, Org::under($id), true)))) {
                $errors['parent_id'] = Language::get('A unit cannot be under itself');
            }
            if ($errors) {
                return $this->formErrorResponse($errors, 400);
            }
            $data = ['name' => $name, 'parent_id' => $parent, 'head_id' => Org::member($head) ? $head : 0, 'sort_order' => max(0, min(9999, self::int($request->post('sort_order'))))];
            $db = \Kotchasan\DB::create();
            if ($id > 0) {
                $db->update('kpi_unit', [['id', $id]], $data);
            } else {
                $id = (int) $db->insert('kpi_unit', $data);
            }
            self::audit('Save', 'Save KPI unit '.$name, $login->id, $id);
            return $this->done();
        });
    }

    /**
     * POST api/kpi/unit/remove ลบหน่วยงานที่ไม่มีคน ไม่มีชั้นล่าง และไม่มี KPI
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function remove(Request $request)
    {
        return $this->change($request, function ($login) use ($request) {
            $id = self::int($request->post('id'));
            $unit = Org::unit($id);
            if (!$unit) {
                return $this->missing();
            }
            $db = \Kotchasan\DB::create();
            if (count(Org::under($id)) > 1 || $db->exists('kpi_member', [['unit_id', $id]]) || $db->exists('kpi_item', [['unit_id', $id]])) {
                return $this->errorResponse(Language::get('Move the people, units below, and KPIs out of this unit first'), 400);
            }
            $db->delete('kpi_unit', [['id', $id]], 0);
            self::audit('Delete', 'Delete KPI unit '.$unit->name, $login->id, $id);
            return $this->done('Deleted');
        });
    }

    /**
     * POST api/kpi/unit/group เพิ่มกลุ่มตำแหน่ง
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function group(Request $request)
    {
        return $this->change($request, function () use ($request) {
            $name = self::line($request->post('group_name'), 100);
            if ($name === '' || in_array($name, Org::groups(), true)) {
                return $this->formErrorResponse(['group_name' => Language::get($name === '' ? 'Please fill in' : 'This name already exists')], 400);
            }
            \Kotchasan\DB::create()->insert('kpi_group', ['name' => $name]);
            return $this->done();
        });
    }

    /**
     * POST api/kpi/unit/groupremove
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function groupremove(Request $request)
    {
        return $this->change($request, function () use ($request) {
            $id = self::int($request->post('id'));
            $db = \Kotchasan\DB::create();
            if ($db->exists('kpi_member', [['group_id', $id]])) {
                return $this->errorResponse(Language::get('Some people are still in this position group'), 400);
            }
            $db->delete('kpi_group', [['id', $id]], 0);
            return $this->done('Deleted');
        });
    }
}
