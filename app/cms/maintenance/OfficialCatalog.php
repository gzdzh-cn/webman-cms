<?php
declare(strict_types=1);
namespace app\cms\maintenance;

use app\cms\database\SqlImporter;
use PDO;
use RuntimeException;

/** Rehearse the original 1.7.7 SP1 catalog in an empty, dedicated schema. */
final class OfficialCatalog
{
    public const SHA256 = '5803d03040bd6a1cc056c0c81103b8f5506cb04a9c6ab0df421f5416f123d8fe';
    public const COUNTS = [
        'language'=>1, 'arctype'=>22, 'archives'=>42, 'article_content'=>27,
        'product_content'=>12, 'product_img'=>21, 'ad'=>4, 'ad_position'=>2,
        'tagindex'=>21, 'taglist'=>20, 'links'=>5, 'form'=>1,
        'guestbook_attribute'=>4, 'download_file'=>9,
    ];

    public static function source(string $sql, string $prefix): array
    {
        if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,39}$/D', $prefix)
            || !is_file($sql) || is_link($sql) || hash_file('sha256', $sql) !== self::SHA256) {
            throw new RuntimeException('请提供原版 EyouCMS 1.7.7 SP1 安装 SQL 及合法前缀');
        }
        $tables = SqlImporter::tables($sql, 'ey_', $prefix, true, true);
        if (count($tables) !== 157 || hash_file('sha256', $sql) !== self::SHA256) {
            throw new RuntimeException('原版数据结构或文件已变化');
        }
        return $tables;
    }

    public static function media(string $root): array
    {
        if (is_link($root) || !is_dir($root)) throw new RuntimeException('资源目录无效');
        $files = [];
        $walk = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($walk as $entry) {
            $name = substr($entry->getPathname(), strlen($root)+1);
            if (preg_match('~(^|/)\.~', $name)) continue;
            if ($entry->isLink() || !$entry->isFile() || !($hash = hash_file('sha256', $entry->getPathname()))) {
                throw new RuntimeException('资源文件无效');
            }
            $files[$name] = $hash;
        }
        ksort($files);
        return $files;
    }

    public static function stage(PDO $db, array $tables, string $prefix): array
    {
        if ($db->query('SHOW TABLES')->fetchColumn() !== false) throw new RuntimeException('暂存库必须为空');
        $result = SqlImporter::import($db, $tables, false);
        if ($result['preserved_existing'] || count($result['created']) !== count($tables)) throw new RuntimeException('暂存表发生冲突');
        $counts = [];
        foreach ($tables as $table) {
            $name = $table['name'];
            $suffix = substr($name, strlen($prefix));
            $count = (int)$db->query("SELECT COUNT(*) FROM `$name`")->fetchColumn();
            if ($count !== iterator_count(SqlImporter::rows($table)) || $count !== (self::COUNTS[$suffix] ?? $count)) {
                throw new RuntimeException('数据行数不符 '.$suffix);
            }
            $counts[$suffix] = $count;
        }
        if (array_diff_key(self::COUNTS,$counts)) throw new RuntimeException('核心表不完整');
        return $counts;
    }
}
