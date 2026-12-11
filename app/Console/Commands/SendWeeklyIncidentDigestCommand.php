<?php

namespace App\Console\Commands;

use App\Services\Monitoring\IncidentService;
use Illuminate\Console\Command;

class SendWeeklyIncidentDigestCommand extends Command
{
    protected $signature = 'app:monitoring:weekly-digest';

    protected $description = 'Отправить в Telegram недельную сводку инцидентов';

    public function handle(IncidentService $incidentService): int
    {
        $incidentService->sendWeeklyDigest();
        $this->info('Сводка отправлена');

        return self::SUCCESS;
    }
}
