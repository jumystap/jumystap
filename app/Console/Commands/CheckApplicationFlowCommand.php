<?php

namespace App\Console\Commands;

use App\Services\Monitoring\SiteMonitor;
use Illuminate\Console\Command;

class CheckApplicationFlowCommand extends Command
{
    protected $signature = 'app:monitoring:check-applications';

    protected $description = 'Проверить, что заявки на курсы и ответы опроса продолжают поступать';

    public function handle(SiteMonitor $siteMonitor): int
    {
        $siteMonitor->checkApplicationFlow();
        $this->info('Поток заявок проверен');

        return self::SUCCESS;
    }
}
