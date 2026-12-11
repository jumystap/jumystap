<?php

namespace App\Console\Commands;

use App\Services\Monitoring\ActivityMonitor;
use Illuminate\Console\Command;

class CheckActivityCommand extends Command
{
    protected $signature = 'app:monitoring:check-activity';

    protected $description = 'Найти пользователей и IP с подозрительно большим числом запросов';

    public function handle(ActivityMonitor $activityMonitor): int
    {
        $this->info('Подозрительных за окно: '.$activityMonitor->checkActivity());

        return self::SUCCESS;
    }
}
