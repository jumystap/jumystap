<?php

namespace App\Console\Commands;

use App\Services\Monitoring\ActivityMonitor;
use Illuminate\Console\Command;

class CheckSectionsCommand extends Command
{
    protected $signature = 'app:monitoring:check-sections';

    protected $description = 'Проверить, что основные разделы сайта открываются';

    public function handle(ActivityMonitor $activityMonitor): int
    {
        foreach ($activityMonitor->checkSections() as $path => $result) {
            $this->line($path.': '.$result);
        }

        return self::SUCCESS;
    }
}
