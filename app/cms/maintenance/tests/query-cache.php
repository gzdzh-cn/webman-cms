<?php
declare(strict_types=1);
use app\cms\CmsContext;
use app\cms\compat\Query;
require dirname(__DIR__,4).'/vendor/autoload.php';

$builder = new class {
    public int $reads = 0;
    public array $options = [];
    public function getConnection() { return $this; }
    public function getTable() { return 'wa_arctype'; }
    public function getOption($k) { return $this->options[$k] ?? null; }
    public function getOptions() { return $this->options; }
    public function getBind($clear) { return []; }
    public function removeOption() { $this->options = []; }
    public function find($id) { $this->reads++; return null; }
    public function update($data) { return 1; }
};
$q = new Query($builder);
$context = fn() => (new ReflectionClass(CmsContext::class))->newInstanceWithoutConstructor();
CmsContext::set($context());
$read = fn(int $id) => $q->cache(true,60,'arctype')->find($id);
$read(1);
$read(1);
$read(2);
if ($builder->reads !== 2) throw new RuntimeException('Terminal keys or null results');
$q->update(['name'=>'test']);
$read(1);
$q->find(1);
if ($builder->reads !== 4) throw new RuntimeException('Write invalidation or option consumption');
$builder->options['lock'] = true;
$read(1);
CmsContext::set($context());
$read(1);
if ($builder->reads !== 6) throw new RuntimeException('Lock or request isolation');
echo "Request query cache OK\n";
