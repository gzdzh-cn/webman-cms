<?php
declare(strict_types=1);
require dirname(__DIR__,4).'/vendor/autoload.php';
use app\cms\cache\FileStorage;

$dir = sys_get_temp_dir().'/cms-partition-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
$read = new ReflectionMethod(FileStorage::class,'lockedHeader');
try {
    $path = "$dir/entry";
    file_put_contents($path,"2111111111 1777777777.123456\nbody");
    $expected = lstat($path);
    $header = $read->invoke(null,$path,$expected);
    if ($header !== ['expires'=>2111111111,'written'=>'1777777777.123456']) throw new LogicException('Invalid header');
    rename($path,"$dir/original");
    file_put_contents($path,"invalid\n");
    if ($read->invoke(null,$path,lstat($path)) !== null) throw new LogicException('Invalid data accepted');
    try {
        $read->invoke(null,$path,$expected);
        throw new LogicException('Replaced inode accepted');
    } catch (RuntimeException) {}
    link($path,"$dir/alias");
    try {
        $read->invoke(null,$path,lstat($path));
        throw new LogicException('Hard link accepted');
    } catch (RuntimeException) {}
} finally {
    foreach (glob("$dir/*") as $file) unlink($file);
    rmdir($dir);
}
echo "Partition file identity and headers OK\n";
