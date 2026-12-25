<?php
declare(strict_types=1);
/** Release gate. Compare tracked, staged and new files to the designated public baseline. */
$root = dirname(__DIR__,4);
$paths = ['app/cms/compat','app/cms/template','template','app/view/cms','app/cms/service/HtmltextProvenanceService.php'];
foreach ([['diff','--exit-code','--name-only','v1.0.76','--'],['ls-files','--others','--exclude-standard','--']] as $args) {
    $p = proc_open(['git','--no-optional-locks',...$args,...$paths],[1=>['pipe','w'],2=>STDERR],$pipes,$root);
    if (!$p) throw new RuntimeException('Git unavailable');
    $files = stream_get_contents($pipes[1]); fclose($pipes[1]);
    if (proc_close($p)!==0 || $files!=='') throw new RuntimeException('Protected public paths differ from v1.0.76: '.$files);
}
echo "Protected templates and tag code match v1.0.76\n";
