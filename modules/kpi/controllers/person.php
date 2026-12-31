<?php
/**
 * @filesource modules/kpi/controllers/person.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Person;

use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Import\Model as Import;
use Kpi\Org\Model as Org;

/**
 * แก้คนหนึ่งคน และนำเข้าผังคนจากไฟล์
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends \Kpi\Admin\Controller
{
    /**
     * GET api/kpi/person/form?id=
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function form(Request $request)
    {
        return $this->view($request, function () use ($request) {
            $id = self::int($request->get('id'));
            if (!\Kotchasan\DB::create()->exists('user', [['id', $id], ['active', 1]])) {
                return $this->missing();
            }
            $member = Org::member($id);
            return $this->modal('person', Org::name($id), [
                'id' => $id, 'unit_id' => $member && $member->unit_id > 0 ? (string) $member->unit_id : '', 'position' => $member ? $member->position : '', 'group_id' => $member && $member->group_id > 0 ? (string) $member->group_id : '',
                'supervisor_id' => $member && $member->supervisor_id > 0 ? (string) $member->supervisor_id : ''
            ], [
                'unit_id' => self::withEmpty(Org::unitOptions(), 'Not in a unit yet'), 'group_id' => self::options(Org::groups(), 'Not specified'),
                'supervisor_id' => self::withEmpty(Org::memberOptions(array_values(array_diff(array_keys(Org::members()), [$id]))), 'Follow the unit chart')
            ]);
        });
    }

    /**
     * POST api/kpi/person/save — ไม่เลือกหน่วยงาน = เอาออกจากระบบ KPI (KPI และผลเดิมยังอยู่)
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function save(Request $request)
    {
        return $this->change($request, function ($login) use ($request) {
            $id = self::int($request->post('id'));
            $db = \Kotchasan\DB::create();
            if (!$db->exists('user', [['id', $id], ['active', 1]])) {
                return $this->missing();
            }
            $unit = self::int($request->post('unit_id'));
            if ($unit === 0) {
                $db->delete('kpi_member', [['member_id', $id]], 0);
            } elseif (!Org::unit($unit)) {
                return $this->formErrorResponse(['unit_id' => Language::get('Please select from the list')], 400);
            } else {
                $boss = self::int($request->post('supervisor_id'));
                $group = self::int($request->post('group_id'));
                Import::saveMember($id, ['unit_id' => $unit, 'position' => self::line($request->post('position'), 100), 'group_id' => isset(Org::groups()[$group]) ? $group : 0, 'supervisor_id' => $boss !== $id && Org::member($boss) ? $boss : 0]);
            }
            self::audit('Save', 'Save KPI person '.Org::name($id), $login->id, $id);
            return $this->redirectResponse('reload', Language::get('Saved successfully'), 200, 0, 'table', true);
        });
    }

    /**
     * POST api/kpi/person/import
     *
     * @param Request $request
     *
     * @return \Kotchasan\Http\Response
     */
    public function import(Request $request)
    {
        return $this->change($request, function ($login) use ($request) {
            list($count, $errors) = Import::people(Import::read($request->getUploadedFiles()['file'] ?? null));
            if ($errors) {
                return $this->errorResponse(implode("\n", array_slice($errors, 0, 10)).(count($errors) > 10 ? "\n…" : ''), 400);
            }
            self::audit('Import', 'Import '.$count.' KPI people', $login->id);
            return $this->redirectResponse('reload', Language::get('People imported').': '.$count, 200, 500);
        });
    }
}
