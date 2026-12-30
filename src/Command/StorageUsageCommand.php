<?php
declare(strict_types=1);
namespace App\Command;
use App\Service\BackendStorageProbe;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
#[AsCommand(name:'app:storage:usage',description:'Read private backend volume capacity and 80-percent warnings as JSON')]
final class StorageUsageCommand extends Command
{
    public function __construct(private BackendStorageProbe $probe){parent::__construct();}
    protected function execute(InputInterface $input,OutputInterface $output): int{$report=$this->probe->report();$output->writeln(json_encode($report,JSON_THROW_ON_ERROR));return $report['allVolumesMeasured']?Command::SUCCESS:Command::FAILURE;}
}
