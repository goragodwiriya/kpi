<?php
/**
 * @filesource modules/kpi/models/file.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Kpi\File;

use Kotchasan\File;
use Kotchasan\Http\UploadedFile;
use Kotchasan\Language;
use Kpi\Input\Model as Input;

/**
 * หลักฐานของผล — เก็บใน datas/kpi/ ที่ปิดการเปิดตรง เปิดได้ผ่าน api/kpi/download เท่านั้น
 * (nginx ไม่อ่าน .htaccess ต้องตั้ง location ปิด datas/kpi/ เอง ดู modules/kpi/README.md)
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 7.0.0
 */
class Model extends \Kotchasan\Model
{
    const TYPES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'txt', 'csv', 'jpg', 'jpeg', 'png', 'webp', 'heic', 'zip'];
    /** ขนาดสูงสุดต่อไฟล์ 10 MB */
    const MAX_BYTES = 10485760;
    /** จำนวนไฟล์ต่องวด */
    const MAX_FILES = 10;

    /**
     * โฟลเดอร์เก็บไฟล์ (ลงท้ายด้วย /) พร้อมไฟล์ป้องกัน
     *
     * @return string
     *
     * @throws \RuntimeException
     */
    protected static function dir()
    {
        $dir = ROOT_PATH.DATA_FOLDER.'kpi/';
        if (!is_dir($dir) && !File::makeDirectory($dir)) {
            throw new \RuntimeException('The folder '.DATA_FOLDER.'kpi/ is not writable.');
        }
        if (!is_file($dir.'.htaccess')) {
            @file_put_contents($dir.'.htaccess', "# Served only through api/kpi/download\nOptions -Indexes\n"
                ."<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
                ."<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n");
        }
        if (!is_file($dir.'index.html')) {
            @file_put_contents($dir.'index.html', '');
        }
        return $dir;
    }

    /**
     * ไฟล์ที่อัปโหลดมาในช่องนี้ ตรวจชนิดและขนาดแล้ว
     *
     * @param \Kotchasan\Http\Request $request
     * @param string                  $name
     *
     * @return UploadedFile[]
     *
     * @throws \InvalidArgumentException
     */
    public static function uploaded($request, $name)
    {
        $result = [];
        foreach ($request->getUploadedFiles() as $key => $file) {
            if ($key !== $name && strpos((string) $key, $name.'[') !== 0) {
                continue;
            }
            foreach (is_array($file) ? $file : [$file] as $item) {
                if (!$item instanceof UploadedFile || !$item->hasUploadFile()) {
                    if ($item instanceof UploadedFile && $item->hasError()) {
                        throw new \InvalidArgumentException(Language::get('File upload failed or no file was provided.'));
                    }
                    continue;
                }
                if ($item->hasError()) {
                    throw new \InvalidArgumentException(Language::get('File upload failed or no file was provided.'));
                }
                if (!in_array(self::extension($item->getClientFilename()), self::TYPES, true)) {
                    throw new \InvalidArgumentException(Language::get('This type of file cannot be attached.').' '.implode(', ', self::TYPES));
                }
                $size = (int) @filesize($item->getTempFileName());
                if ($size === 0 || $size > self::MAX_BYTES) {
                    throw new \InvalidArgumentException(Language::get('Each file can be up to 10 MB'));
                }
                $result[] = $item;
            }
        }
        return $result;
    }

    /**
     * @param string $name
     *
     * @return string
     */
    protected static function extension($name)
    {
        return strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
    }

    /**
     * @param int          $periodId
     * @param UploadedFile $file
     * @param int          $by
     */
    public static function add($periodId, $file, $by)
    {
        $name = bin2hex(random_bytes(16)).'.'.self::extension($file->getClientFilename());
        if (!copy($file->getTempFileName(), self::dir().$name)) {
            throw new \RuntimeException('Unable to store file.');
        }
        @chmod(self::dir().$name, 0640);
        \Kotchasan\DB::create()->insert('kpi_file', [
            'period_id' => (int) $periodId,
            'file' => $name,
            'file_name' => Input::line(basename(str_replace('\\', '/', (string) $file->getClientFilename())), 255),
            'file_size' => (int) filesize(self::dir().$name),
            'created_by' => (int) $by,
            'created_at' => date('Y-m-d H:i:s')
        ]);
    }

    /**
     * @param int[] $periodIds
     *
     * @return array period_id => [['id', 'name', 'size', 'url'], ...]
     */
    public static function of(array $periodIds)
    {
        $result = [];
        if ($periodIds) {
            foreach (\Kotchasan\DB::create()->select('kpi_file', [['period_id', 'IN', array_values($periodIds)]], ['orderBy' => ['id' => 'ASC']]) as $row) {
                $result[(int) $row->period_id][] = [
                    'id' => (int) $row->id,
                    'name' => $row->file_name,
                    'size' => \Kotchasan\Text::formatFileSize((int) $row->file_size),
                    'url' => WEB_URL.'api/kpi/download/file?id='.(int) $row->id
                ];
            }
        }
        return $result;
    }

    /**
     * @param int $id
     *
     * @return object|null
     */
    public static function get($id)
    {
        return (int) $id > 0 ? \Kotchasan\DB::create()->first('kpi_file', [['id', (int) $id]]) : null;
    }

    /**
     * path เต็มของไฟล์ (ชื่อในฐานเป็นชื่อสุ่มเท่านั้น)
     *
     * @param object $row
     *
     * @return string|null
     */
    public static function path($row)
    {
        $path = ROOT_PATH.DATA_FOLDER.'kpi/'.$row->file;
        return preg_match('/^[a-f0-9]{32}\.[a-z0-9]{2,5}$/', $row->file) && is_file($path) ? $path : null;
    }

    /**
     * @param object $row
     */
    public static function remove($row)
    {
        $path = self::path($row);
        if (\Kotchasan\DB::create()->delete('kpi_file', [['id', (int) $row->id]], 0) > 0 && $path !== null) {
            @unlink($path);
        }
    }

    /**
     * ส่งเนื้อหาเป็นไฟล์ดาวน์โหลด
     *
     * @param string $content
     * @param string $name
     * @param string $type
     *
     * @return \Kotchasan\Http\Response
     */
    public static function response($content, $name, $type = 'application/octet-stream')
    {
        $name = str_replace(["\r", "\n", '"', '\\', '/'], '', (string) $name);
        $ascii = trim(preg_replace('/[^\x20-\x7E]+/', '_', $name));
        return \Kotchasan\Http\Response::create($content, 200, [
            'Content-Type' => $type,
            'Content-Length' => (string) strlen($content),
            'Content-Disposition' => 'attachment; filename="'.($ascii === '' ? 'file' : $ascii).'"; filename*=UTF-8\'\''.rawurlencode($name),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0'
        ]);
    }
}
