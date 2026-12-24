<?php
declare(strict_types=1);
namespace app\cms\console;

use app\cms\database\DatabaseSettings;
use app\cms\database\TableNames;
use app\cms\maintenance\OfficialCatalog;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class OfficialCatalogCommand extends Command
{
    protected function configure(): void
    {
        $this->setDescription('核验 1.7.7 SP1 原版资料，可选导入独立空暂存库')
            ->addArgument('sql',InputArgument::REQUIRED)->addArgument('uploads',InputArgument::REQUIRED)
            ->addOption('stage',null,InputOption::VALUE_REQUIRED,'已创建的独立空库，名称以 cms_stage_ 开头');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $prefix = TableNames::cms();
        $tables = OfficialCatalog::source($input->getArgument('sql'), $prefix);
        $files = OfficialCatalog::media(rtrim($input->getArgument('uploads'),'/'));
        if (count($files) !== 114) throw new \RuntimeException('原版 uploads 应有 114 个非隐藏文件');
        $result = ['tables'=>count($tables),'files'=>count($files),'media_sha256'=>hash('sha256',serialize($files))];
        if (($stage = $input->getOption('stage')) !== null) {
            $c = DatabaseSettings::values();
            if (!preg_match('/^cms_stage_[a-z0-9_]{1,40}$/D',$stage) || !strcasecmp($stage,$c['DB_NAME'])) {
                throw new \InvalidArgumentException('需要独立的 cms_stage_ 暂存库');
            }
            $dsn = "mysql:host={$c['DB_HOST']};port={$c['DB_PORT']};dbname=$stage;charset=utf8mb4";
            $db = new \PDO($dsn,$c['DB_USER'],$c['DB_PASSWORD'],[\PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
            $result['counts'] = OfficialCatalog::stage($db,$tables,$prefix);
        }
        $output->writeln(json_encode($result,JSON_THROW_ON_ERROR));
        return Command::SUCCESS;
    }
}
