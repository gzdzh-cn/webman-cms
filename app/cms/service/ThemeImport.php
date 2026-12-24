<?php
declare(strict_types=1);
namespace app\cms\service;

use app\cms\Paths;
use app\cms\secure\ThemeInspection;
use app\cms\support\EmbeddedResources;
use app\cms\ThemeCatalog;
use InvalidArgumentException;
use ZipArchive;

/** A preview never leaves an upload on disk. Confirmation rechecks the same bytes. */
final class ThemeImport
{
    public static function limit(): int
    {
        return min(32 * 1048576, (int)config('server.max_package_size',10485760) - 65536);
    }

    public function process(string $zip, array $input, object $session): array
    {
        if (EmbeddedResources::has('template')) throw new InvalidArgumentException('内置主题只读');
        if (!class_exists(ZipArchive::class)) throw new InvalidArgumentException('请启用 PHP zip 扩展');
        $name = $input['theme'] ?? null;
        $lang = $input['lang'] ?? null;
        if (!is_string($lang) || !is_string($name) || !preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $name)
            || strtolower($name) === 'official' || ThemeCatalog::canonical($name) !== $name) {
            throw new InvalidArgumentException('请填写有效的主题目录名');
        }
        if (filesize($zip) > self::limit()) throw new InvalidArgumentException('压缩包超过上传限制');
        $this->available($name);
        $confirm = ($input['step'] ?? '') === 'confirm';
        $signature = hash('sha256', serialize([$name,$lang,hash_file('sha256',$zip)]));
        if ($confirm) {
            $proof = $session->get('theme_import');
            if (!is_array($proof) || $proof['expires'] < time() || $proof['signature'] !== $signature
                || !is_string($input['token'] ?? null) || !hash_equals($proof['token'], $input['token'])) {
                throw new InvalidArgumentException('预检已过期或文件已变更，请重新预检');
            }
        }
        $stage = Paths::runtime('theme-import-'.bin2hex(random_bytes(16)));
        Paths::ensureDirectory($stage,0700);
        try {
            $count = $this->unpack($zip,$stage);
            $report = ThemeInspection::inspect($stage,'template/'.$name)
                + (new ThemeService())->preflight($stage,$lang) + ['files'=>$count];
            $report['allowed'] = !$report['blocking_issues'] && $report['mode_compatible'];
            if (!$confirm) {
                if ($report['allowed']) {
                    $report['token'] = bin2hex(random_bytes(20));
                    $session->set('theme_import',['token'=>$report['token'],'signature'=>$signature,'expires'=>time()+600]);
                }
                return $report;
            }
            if (!$report['allowed']) throw new InvalidArgumentException('主题兼容检查未通过');
            $lock = fopen(Paths::runtime('theme-import.lock'),'c');
            if (!$lock) throw new \RuntimeException('无法锁定模板目录');
            try {
                if (!flock($lock, LOCK_EX)) throw new \RuntimeException('无法锁定模板目录');
                $this->available($name);
                if (stat($stage)['dev'] !== stat(Paths::templates())['dev']
                    || !rename($stage,Paths::templates($name))) throw new \RuntimeException('无法原子导入模板');
            } finally { fclose($lock); }
            $session->delete('theme_import');
            return ['theme'=>$name,'files'=>$count];
        } finally {
            if (is_dir($stage)) {
                $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($stage,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($files as $file) {
                    if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());
                    else unlink($file->getPathname());
                }
                rmdir($stage);
            }
        }
    }

    private function available(string $name): void
    {
        clearstatcache(true);
        $root = Paths::templates();
        if (is_link($root) || !is_dir($root) || !is_writable($root)) throw new InvalidArgumentException('模板目录不可写');
        foreach (scandir($root) as $item) {
            if (strcasecmp($item,$name) === 0) throw new InvalidArgumentException('同名主题已存在，请更换目录名');
        }
    }

    private function unpack(string $path, string $root): int
    {
        $archive = new ZipArchive();
        if ($archive->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) throw new InvalidArgumentException('ZIP 文件无效');
        try {
            if ($archive->numFiles > 4096) throw new InvalidArgumentException('文件数量超过 4096');
            $entries = [];
            $prefix = null;
            $total = 0;
            for ($i=0; $i<$archive->numFiles; $i++) {
                $stat = $archive->statIndex($i);
                $file = $stat['name'] ?? '';
                $dir = str_ends_with($file,'/');
                if (strlen($file)>420 || substr_count($file,'/')>16
                    || !preg_match('~^(?:[\pL\pN_-][\pL\pN_ .@+-]*/)*[\pL\pN_-][\pL\pN_ .@+-]*/?$~uD',$file)
                    || preg_match('~[. ](?:/|$)~',$file) || str_contains($file,'..')
                    || !$archive->getExternalAttributesIndex($i,$os,$attr)
                    || !in_array(($attr>>16)&0170000,[0,$dir?0040000:0100000],true)
                    || ($stat['encryption_method'] ?? 0) !== 0) throw new InvalidArgumentException('ZIP 包含非法路径、链接或加密文件');
                if ($dir) continue;
                $size = $stat['size'];
                $total += $size;
                if ($size<0 || $size>8388608 || $total>67108864) throw new InvalidArgumentException('主题解压大小超过限制');
                if (preg_match('~^((?:[^/]+/){0,2}?)(?:pc|mobile)/index\.htm$~D',$file,$match)) {
                    if ($prefix !== null && $prefix !== $match[1]) throw new InvalidArgumentException('请一次导入一个主题');
                    $prefix = $match[1];
                }
                $entries[$i] = [$file,$size,$stat['crc']];
            }
            if ($prefix === null) throw new InvalidArgumentException('缺少 pc/index.htm 或 mobile/index.htm');
            $seen = [];
            foreach ($entries as $i=>[$file,$size,$crc]) {
                if (!str_starts_with($file,$prefix)) throw new InvalidArgumentException('主题目录不统一');
                $file = substr($file,strlen($prefix));
                $key = mb_strtolower($file);
                if (isset($seen[$key]) || preg_match('/\.(?:php\d*|phtml|phar|cgi|shtml)(?:[.\/]|$)/i',$file)
                    || ($file !== 'theme.json' && !preg_match('~^(?:(?:pc|mobile)/.+\.(?:htm|html|css|js|txt|woff2?|ttf|eot|otf|svg|png|jpe?g|gif|webp|ico|avif)|(?:preview|thumbnail|theme|litpic)\.(?:png|jpe?g|webp))$~iD',$file))) {
                    throw new InvalidArgumentException('重复或不支持的主题文件：'.$file);
                }
                $seen[$key] = true;
                $data = $archive->getFromIndex($i,$size+1);
                if (!is_string($data) || strlen($data)!==$size || crc32($data)!==$crc) throw new InvalidArgumentException('文件校验失败');
                $target = $root.'/'.$file;
                $dir = dirname($target);
                if (!is_dir($dir) && !mkdir($dir,0700,true)) throw new \RuntimeException('创建模板目录失败');
                if (file_exists($target) || file_put_contents($target,$data)!==$size) throw new \RuntimeException('写入模板失败');
            }
            return count($entries);
        } finally { $archive->close(); }
    }
}
