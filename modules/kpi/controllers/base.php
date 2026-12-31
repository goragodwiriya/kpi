<?php
/**
 * @filesource modules/kpi/controllers/base.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\Base;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kpi\Access\Model as Access;
use Kpi\Cycle\Model as Cycle;
use Kpi\Input\Model as Input;

/**
 * ฐานของ controller ในโมดูล kpi: ตรวจ method, CSRF, การเข้าระบบ และแปลงข้อผิดพลาดเป็นคำตอบ
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Controller extends ApiController
{
    /**
     * คำขออ่านข้อมูล (GET)
     *
     * @param Request  $request
     * @param callable $callback fn($login) → Response
     *
     * @return \Kotchasan\Http\Response
     */
    protected function read(Request $request, callable $callback)
    {
        return $this->handle($request, 'GET', $callback);
    }

    /**
     * คำขอแก้ข้อมูล (POST + CSRF + ไม่ใช่บัญชีตัวอย่าง)
     *
     * @param Request  $request
     * @param callable $callback fn($login) → Response
     *
     * @return \Kotchasan\Http\Response
     */
    protected function write(Request $request, callable $callback)
    {
        return $this->handle($request, 'POST', $callback);
    }

    /**
     * @param Request  $request
     * @param string   $method
     * @param callable $callback
     *
     * @return \Kotchasan\Http\Response
     */
    private function handle(Request $request, $method, callable $callback)
    {
        try {
            ApiController::validateMethod($request, $method);
            if ($method === 'POST') {
                $this->validateCsrfToken($request);
            }
            $this->initLanguage($request);
            $login = $this->authenticateRequest($request);
            if (!Access::isActive($login)) {
                return $this->errorResponse('Unauthorized', 401);
            }
            if ($method === 'POST' && !Access::canWrite($login)) {
                return $this->denied();
            }
            return $callback($login);
        } catch (\InvalidArgumentException $e) {
            return $this->errorResponse($e->getMessage(), 400);
        } catch (\Throwable $e) {
            // รหัสของ PDOException เป็นข้อความ เช่น 42S22 ใช้เป็นรหัส HTTP ไม่ได้
            $code = (int) $e->getCode();
            return $this->errorResponse(self::exceptionMessage($e), $code >= 400 && $code < 600 ? $code : 500, $e);
        }
    }

    /**
     * @return \Kotchasan\Http\Response
     */
    protected function denied()
    {
        return $this->errorResponse(Language::get('Permission required'), 403);
    }

    /**
     * @return \Kotchasan\Http\Response
     */
    protected function missing()
    {
        return $this->errorResponse(Language::get('Not found'), 404);
    }

    /**
     * @param array $data
     * @param array $options
     *
     * @return \Kotchasan\Http\Response
     */
    protected function page(array $data, array $options = [])
    {
        // ApiComponent ผูกข้อมูลจาก data ส่วน FormManager อ่าน options ที่ระดับบน จึงใส่ทั้งสองที่
        $data['options'] = $options;
        return $this->successResponse(['data' => $data] + $data, 'OK');
    }

    /**
     * เปิดหน้าต่างซ้อน
     *
     * @param string $template
     * @param string $title
     * @param array  $data
     * @param array  $options
     *
     * @return \Kotchasan\Http\Response
     */
    protected function modal($template, $title, array $data, array $options = [])
    {
        return $this->successResponse([
            'data' => $data,
            'options' => $options,
            'actions' => [['type' => 'modal', 'action' => 'open', 'template' => 'kpi/'.$template.'.html', 'title' => $title]]
        ], '');
    }

    /**
     * บันทึกแล้วโหลดหน้าเดิมใหม่ (ปิดหน้าต่างซ้อนถ้าเปิดอยู่)
     *
     * @param string $message
     * @param string $url
     *
     * @return \Kotchasan\Http\Response
     */
    protected function done($message = 'Saved successfully', $url = 'reload')
    {
        return $this->redirectResponse($url, Language::get($message), 200, 300, '', true);
    }

    /**
     * รอบที่หน้าเว็บเลือก
     *
     * @param Request $request
     *
     * @return object|null
     */
    protected function cycle(Request $request)
    {
        return Cycle::current(self::int($request->request('cycle')));
    }

    /**
     * @param mixed $item
     *
     * @return int
     */
    protected static function int($item)
    {
        return (int) Input::scalar($item)->toInt();
    }

    /**
     * @param mixed $item
     * @param int   $max
     *
     * @return string
     */
    protected static function line($item, $max = 255)
    {
        return Input::line((string) Input::scalar($item)->getValue(), $max);
    }

    /**
     * @param mixed $item
     * @param int   $max
     *
     * @return string
     */
    protected static function text($item, $max = 1000)
    {
        return Input::text((string) Input::scalar($item)->getValue(), $max);
    }

    /**
     * ตัวเลือกจากคู่ ค่า => ข้อความ
     *
     * @param array       $items
     * @param string|null $empty ข้อความของตัวเลือกว่าง
     *
     * @return array
     */
    protected static function options(array $items, $empty = null)
    {
        $result = $empty === null ? [] : [['value' => '', 'text' => Language::get($empty)]];
        foreach ($items as $value => $text) {
            $result[] = ['value' => (string) $value, 'text' => $text];
        }
        return $result;
    }

    /**
     * @param array  $options
     * @param string $text
     * @param string $value
     *
     * @return array
     */
    protected static function withEmpty(array $options, $text, $value = '')
    {
        array_unshift($options, ['value' => $value, 'text' => Language::get($text)]);
        return $options;
    }

    /**
     * @param string $action
     * @param string $topic
     * @param int    $by
     * @param int    $id
     */
    protected static function audit($action, $topic, $by, $id = 0)
    {
        \Index\Log\Model::add((int) $id, 'kpi', $action, $topic, (int) $by);
    }
}
