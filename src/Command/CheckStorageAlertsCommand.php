<?php
declare(strict_types=1);
namespace App\Command;
use App\Service\PlatformStorageAlerts;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
/** Requires an operator-configured host scheduler; does not install one. */
#[AsCommand(name:'app:storage:check',description:'Check backend capacity and sync deduplicated platform-only storage warnings')]
final class CheckStorageAlertsCommand extends Command
{
    public function __construct(private PlatformStorageAlerts $alerts){parent::__construct();}
    protected function execute(InputInterface $input,OutputInterface $output): int{$result=$this->alerts->check();$output->writeln(json_encode($result,JSON_THROW_ON_ERROR));return $result['report']['allVolumesMeasured']?Command::SUCCESS:Command::FAILURE;}
}
