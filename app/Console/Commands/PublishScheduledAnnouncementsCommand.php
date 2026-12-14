<?php

namespace App\Console\Commands;

use App\Services\AnnouncementService;
use Illuminate\Console\Command;

class PublishScheduledAnnouncementsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:announcements:publish-scheduled';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Publish moderated announcements whose scheduled publication time has come';

    public function __construct(private AnnouncementService $announcementService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $count = $this->announcementService->publishScheduledAnnouncements();

        $this->info("Published announcements: {$count}");

        return self::SUCCESS;
    }
}
