<?php
declare(strict_types=1);
require dirname(__DIR__,4).'/vendor/autoload.php';
use app\cms\maintenance\OfficialCatalog;

foreach (['wa_', 'bad-name'] as $prefix) {
    try {
        OfficialCatalog::source(__FILE__, $prefix);
        throw new LogicException('Unverified SQL accepted');
    } catch (RuntimeException) {}
}
if (isset($argv[1],$argv[2])) {
    $tables = OfficialCatalog::source($argv[1], 'test_');
    $counts = [];
    foreach ($tables as $table) $counts[substr($table['name'],5)] = iterator_count(\app\cms\database\SqlImporter::rows($table));
    if (array_diff_assoc(OfficialCatalog::COUNTS,$counts) || count(OfficialCatalog::media($argv[2])) !== 114) {
        throw new RuntimeException('Official catalog differs');
    }
}
echo "Official catalog OK\n";
