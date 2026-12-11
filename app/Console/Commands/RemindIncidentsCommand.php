<?php

namespace App\Console\Commands;

use App\Services\Monitoring\IncidentService;
use Illuminate\Console\Command;

class RemindIncidentsCommand extends Command
{
    protected $signature = 'app:monitoring:remind';

    protected $description = 'Повторно уведомить о нерешённых инцидентах';

    public function handle(IncidentService $incidentService): int
    {
        $count = $incidentService->remindUnresolved();
        $this->info("Напоминаний отправлено: {$count}");

        return self::SUCCESS;
    }
}
