<?php
/**
 * @filesource modules/kpi/models/import.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Import;

use Kotchasan\Http\UploadedFile;
use Kotchasan\Language;
use Kpi\Cycle\Model as Cycle;
use Kpi\Input\Model as Input;
use Kpi\Item\Model as Item;
use Kpi\Org\Model as Org;
use Kpi\Result\Model as Result;

/**
 * นำเข้าผังคนและผล KPI จาก Excel (.xlsx) หรือ CSV — ตรวจทุกแถวก่อน ผิดแถวเดียวไม่บันทึกเลย
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    const MAX_ROWS = 5000;

    /**
     * อ่านแถวจากไฟล์ (ตัดหัวตารางแล้ว)
     *
     * @param mixed $file
     *
     * @return array เลขแถว => [ค่า, ...]
     *
     * @throws \InvalidArgumentException
     */
    public static function read($file)
    {
        if (!$file instanceof UploadedFile || !$file->hasUploadFile() || $file->hasError()) {
            throw new \InvalidArgumentException(Language::get('File upload failed or no file was provided.'));
        }
        $path = $file->getTempFileName();
        $type = strtolower(pathinfo((string) $file->getClientFilename(), PATHINFO_EXTENSION));
        $rows = [];
        if ($type === 'xlsx') {
            try {
                foreach (\Kotchasan\Xlsx::read($path) as $row) {
                    $rows[] = array_values((array) $row);
                }
            } catch (\Throwable $e) {
                throw new \InvalidArgumentException(Language::get('The file cannot be read. Use .xlsx or .csv.'));
            }
        } elseif ($type === 'csv') {
            $text = (string) file_get_contents($path);
            if (!mb_check_encoding($text, 'UTF-8')) {
                $text = (string) iconv('CP874', 'UTF-8//IGNORE', $text);
            }
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $text));
            rewind($stream);
            while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                $rows[] = $row;
            }
            fclose($stream);
        } else {
            throw new \InvalidArgumentException(Language::get('The file cannot be read. Use .xlsx or .csv.'));
        }
        $result = [];
        foreach ($rows as $i => $row) {
            $row = array_map(function ($value) {
                return Input::line(is_scalar($value) ? (string) $value : '', 1000);
            }, $row);
            if ($i > 0 && implode('', $row) !== '') {
                $result[$i + 1] = array_pad($row, 12, '');
            }
        }
        if (!$result) {
            throw new \InvalidArgumentException(Language::get('The file has no rows below the header'));
        }
        if (count($result) > self::MAX_ROWS) {
            throw new \InvalidArgumentException(Language::get('The file has too many rows').' ('.self::MAX_ROWS.')');
        }
        return $result;
    }

    /**
     * หัวตารางของไฟล์คน
     *
     * @return array
     */
    public static function peopleHeader()
    {
        return [Language::get('Username'), Language::get('Name'), Language::get('Work unit'), Language::get('Position'), Language::get('Position group'), Language::get('Supervisor (username)'), Language::get('Head of the unit (1 = yes)')];
    }

    /**
     * ผังคนปัจจุบันเป็นแถว (ไฟล์ที่ดาวน์โหลดไปแก้แล้วนำกลับเข้ามาได้)
     *
     * @return array
     */
    public static function peopleRows()
    {
        $groups = Org::groups();
        $rows = [];
        foreach (\Kotchasan\DB::create()->select('user', [['active', 1]], ['orderBy' => ['id' => 'ASC']], ['id', 'username', 'name']) as $user) {
            $member = Org::member($user->id);
            $unit = $member ? Org::unit($member->unit_id) : null;
            $boss = $member ? Org::member($member->supervisor_id) : null;
            $rows[] = [$user->username, $user->name, $unit ? $unit->path : '', $member ? $member->position : '', $member ? ($groups[(int) $member->group_id] ?? '') : '', $boss ? $boss->username : '',
                $unit && (int) $unit->head_id === (int) $user->id ? '1' : ''];
        }
        return $rows;
    }

    /**
     * นำเข้าผังคน — หน่วยงานที่ยังไม่มีสร้างให้ตามเส้นทาง "ฝ่าย / แผนก"
     *
     * @param array $rows
     *
     * @return array [จำนวนที่บันทึก, ข้อผิดพลาด[]]
     */
    public static function people(array $rows)
    {
        $db = \Kotchasan\DB::create();
        $users = [];
        foreach ($db->select('user', [['active', 1]], [], ['id', 'username']) as $user) {
            $users[mb_strtolower((string) $user->username)] = (int) $user->id;
        }
        $groups = array_flip(array_map('mb_strtolower', Org::groups()));
        $errors = [];
        $plan = [];
        foreach ($rows as $line => $row) {
            $id = $users[mb_strtolower($row[0])] ?? 0;
            if ($id === 0) {
                $errors[] = self::error($line, Language::get('No active member with this username').': '.$row[0]);
                continue;
            }
            if ($row[2] === '') {
                continue;
            }
            $group = $row[4] === '' ? 0 : ($groups[mb_strtolower($row[4])] ?? -1);
            if ($group < 0) {
                $errors[] = self::error($line, Language::get('Unknown position group').': '.$row[4]);
            }
            $boss = $row[5] === '' ? 0 : ($users[mb_strtolower($row[5])] ?? -1);
            if ($boss < 0 || $boss === $id) {
                $errors[] = self::error($line, Language::get('Unknown supervisor').': '.$row[5]);
            }
            $plan[$id] = ['path' => array_values(array_filter(array_map('trim', preg_split('/\s+\/\s+/u', $row[2])), 'strlen')), 'position' => mb_substr($row[3], 0, 100), 'group' => $group, 'boss' => $boss, 'head' => in_array(mb_strtolower($row[6]), ['1', 'x', 'yes', 'ใช่'], true)];
        }
        if ($errors) {
            return [0, $errors];
        }
        $units = [];
        $roots = [];
        foreach (Org::units() as $id => $unit) {
            $units[mb_strtolower($unit->path)] = $id;
            if ((int) $unit->parent_id === 0) {
                $roots[] = $unit->name;
            }
        }
        foreach ($plan as $id => $data) {
            $parent = 0;
            $path = '';
            if (count($roots) === 1 && mb_strtolower($data['path'][0]) !== mb_strtolower($roots[0])) {
                // องค์กรมีหน่วยงานบนสุดหน่วยเดียว ไม่ต้องพิมพ์ชื่อองค์กรนำหน้าทุกแถว
                array_unshift($data['path'], $roots[0]);
            }
            foreach ($data['path'] as $name) {
                $name = mb_substr($name, 0, 150);
                $path .= ($path === '' ? '' : ' / ').$name;
                $key = mb_strtolower($path);
                if (!isset($units[$key])) {
                    $units[$key] = (int) $db->insert('kpi_unit', ['parent_id' => $parent, 'name' => $name]);
                }
                $parent = $units[$key];
            }
            self::saveMember($id, ['unit_id' => $parent, 'position' => $data['position'], 'group_id' => $data['group'], 'supervisor_id' => $data['boss']]);
            if ($data['head']) {
                $db->update('kpi_unit', [['id', $parent]], ['head_id' => $id]);
            }
        }
        Org::reset();
        return [count($plan), []];
    }

    /**
     * @param int   $id
     * @param array $data
     */
    public static function saveMember($id, array $data)
    {
        $db = \Kotchasan\DB::create();
        $data['updated_at'] = date('Y-m-d H:i:s');
        if ($db->exists('kpi_member', [['member_id', (int) $id]])) {
            $db->update('kpi_member', [['member_id', (int) $id]], $data);
        } else {
            $db->insert('kpi_member', $data + ['member_id' => (int) $id]);
        }
    }

    /**
     * @return array
     */
    public static function resultHeader()
    {
        return [Language::get('KPI No.'), Language::get('KPI'), Language::get('Owner'), Language::get('Period No.'), Language::get('Period'), Language::get('Result'), Language::get('Numerator'), Language::get('Denominator'), Language::get('Note')];
    }

    /**
     * แถวว่างของผลที่ผู้ใช้นี้ยังต้องส่ง
     *
     * @param object $cycle
     * @param object $login
     *
     * @return array
     */
    public static function resultRows($cycle, $login)
    {
        $rows = [];
        foreach (\Kpi\Board\Model::load($cycle)->items as $item) {
            if ($item->status !== Item::ACTIVE || $item->skip === 1 || !\Kpi\Access\Model::canRecord($login, $item)) {
                continue;
            }
            foreach (Cycle::periods($cycle, $item->freq) as $n => $period) {
                if ($period['from'] <= date('Y-m-d') && (!isset($item->rows[$n]) || $item->rows[$n]->status === Result::RETURNED)) {
                    $rows[] = [$item->id, $item->name, Item::ownerName($item->unit_id, $item->member_id), $n, $period['label'], '', '', '', ''];
                }
            }
        }
        return $rows;
    }

    /**
     * นำเข้าผลหลายรายการ (สถานะรอตรวจเหมือนส่งทีละตัว)
     *
     * @param object $cycle
     * @param array  $rows
     * @param object $login
     *
     * @return array [จำนวนที่บันทึก, ข้อผิดพลาด[], KPI ที่ส่ง[]]
     */
    public static function results($cycle, array $rows, $login)
    {
        $errors = [];
        $plan = [];
        foreach ($rows as $line => $row) {
            if ($row[5] === '' && $row[6] === '' && $row[7] === '') {
                continue;
            }
            $item = ctype_digit($row[0]) ? Item::get((int) $row[0]) : null;
            if (!$item || $item->cycle_id !== $cycle->id || $item->status !== Item::ACTIVE || !\Kpi\Access\Model::canRecord($login, $item)) {
                $errors[] = self::error($line, Language::get('You cannot send a result for this KPI').': '.$row[0]);
                continue;
            }
            try {
                $data = self::values($item, $row[5], $row[6], $row[7], $row[8]);
                self::period($cycle, $item, (int) $row[3]);
                $plan[] = [$item, (int) $row[3], $data];
            } catch (\InvalidArgumentException $e) {
                $errors[] = self::error($line, $e->getMessage());
            }
        }
        if ($errors || !$plan) {
            return [0, $errors ?: [Language::get('The file has no results to send')], []];
        }
        Item::atomic(function () use ($plan, $login) {
            foreach ($plan as $one) {
                Result::submit($one[0], $one[1], $one[2], $login->id);
            }
        });
        return [count($plan), [], array_map(function ($one) {
            return $one[0];
        }, $plan)];
    }

    /**
     * ตรวจค่าผลที่กรอก
     *
     * @param object $item
     * @param mixed  $value
     * @param mixed  $num
     * @param mixed  $den
     * @param string $note
     *
     * @return array value num den note
     *
     * @throws \InvalidArgumentException
     */
    public static function values($item, $value, $num, $den, $note)
    {
        $value = Input::number($value);
        $num = Input::number($num);
        $den = Input::number($den);
        if ($item->ratio === 1) {
            if ($num === null || $den === null || $den <= 0) {
                throw new \InvalidArgumentException(Language::get('Enter both numbers. The second must be above 0.'));
            }
            $value = null;
        } else {
            if ($value === null) {
                throw new \InvalidArgumentException(Language::get('Enter the result as a number'));
            }
            $num = $den = null;
        }
        return ['value' => $value, 'num' => $num, 'den' => $den, 'note' => Input::text($note, 1000)];
    }

    /**
     * งวดที่ส่งผลได้แล้ว
     *
     * @param object $cycle
     * @param object $item
     * @param int    $n
     *
     * @return array
     *
     * @throws \InvalidArgumentException
     */
    public static function period($cycle, $item, $n)
    {
        $periods = Cycle::periods($cycle, $item->freq);
        if (!isset($periods[$n])) {
            throw new \InvalidArgumentException(Language::get('This period does not exist'));
        }
        if ($periods[$n]['from'] > date('Y-m-d')) {
            throw new \InvalidArgumentException(Language::get('This period has not started yet'));
        }
        return $periods[$n];
    }

    /**
     * @param int    $line
     * @param string $text
     *
     * @return string
     */
    protected static function error($line, $text)
    {
        return Language::get('Row').' '.$line.': '.$text;
    }
}
