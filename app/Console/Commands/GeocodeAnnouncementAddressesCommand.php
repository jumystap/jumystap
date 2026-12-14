<?php

namespace App\Console\Commands;

use App\Models\AnnouncementAdress;
use App\Services\AnnouncementAddressGeocoder;
use App\Services\Monitoring\SiteMonitor;
use Illuminate\Console\Command;

class GeocodeAnnouncementAddressesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:announcement-addresses:geocode
        {--limit=100 : Max addresses (= geocoder requests) per run}
        {--dry-run : Show what would change without writing}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Set map points for addresses of active vacancies created before the point became required, so they show up in the "nearby" filter';

    public function __construct(private AnnouncementAddressGeocoder $addressGeocoder)
    {
        parent::__construct();
    }

    public function handle(SiteMonitor $siteMonitor): int
    {
        $addresses = $this->addressGeocoder->pending((int) $this->option('limit'));

        // Обычное состояние, когда старые адреса разобраны: геокодер не вызывается вовсе.
        if ($addresses->isEmpty()) {
            $this->info('Nothing to geocode.');

            return self::SUCCESS;
        }

        $located = 0;

        $completed = $this->addressGeocoder->geocode(
            $addresses,
            (bool) $this->option('dry-run'),
            function (AnnouncementAdress $address, ?array $result, ?string $reason) use (&$located) {
                if ($result) {
                    $located++;
                    $this->line("#{$address->id} {$address->adress} → {$result['latitude']}, {$result['longitude']} ({$result['full']})");
                } else {
                    $this->line("#{$address->id} {$address->adress}: пропущен, {$reason}");
                }
            },
        );

        $this->info("Located: {$located} of {$addresses->count()}".($this->option('dry-run') ? ' (dry run, nothing saved)' : ''));

        if (! $completed) {
            $this->error('Geocoder stopped answering (quota or key). The rest will be tried on the next run.');
            // Иначе ночной сбой никто бы не заметил: вывод schedule:run уходит в /dev/null.
            $siteMonitor->geocoderUnavailable();

            return self::FAILURE;
        }

        $siteMonitor->geocoderAnswered();

        return self::SUCCESS;
    }
}
