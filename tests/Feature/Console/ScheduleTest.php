<?php

use Illuminate\Console\Scheduling\Schedule;

// На сервере в crontab одна строка schedule:run — всё остальное расписание живёт в routes/console.php.
// Задача, пропавшая отсюда, на проде молча перестанет выполняться.

function scheduledCommands(): array
{
    return collect(app(Schedule::class)->events())
        ->mapWithKeys(fn ($event) => [trim(preg_replace("/^.*artisan'? /", '', $event->command)) => $event->expression])
        ->all();
}

test('every production job is scheduled at its time', function (string $command, string $expression) {
    expect(scheduledCommands())->toHaveKey($command)
        ->and(scheduledCommands()[$command])->toBe($expression);
})->with([
    ['app:get-certificates work', '1 0 * * *'],
    ['app:get-certificates digital', '1 1 * * *'],
    ['app:delete-certificates work', '1 2 * * *'],
    ['app:delete-certificates digital', '1 3 * * *'],
    ['app:announcements:archive-old', '10 0 * * *'],
    ['app:fix-gender 1', '45 12 * * *'],
    ['app:fix-gender 2', '45 13 * * *'],
    ['app:fix-gender 3', '35 14 * * *'],
    ['app:announcements:republish', '0 7 * * *'],
    ['app:announcements:publish-scheduled', '* * * * *'],
    ['app:announcement-addresses:geocode --limit=100', '0 4 * * *'],
    ['app:monitoring:remind', '*/10 * * * *'],
    ['app:monitoring:check-activity', '*/5 * * * *'],
    ['app:monitoring:check-sections', '*/5 * * * *'],
    ['app:monitoring:check-applications', '0 10 * * *'],
    ['app:monitoring:weekly-digest', '0 9 * * 1'],
]);

test('each job is scheduled once', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command);

    expect($commands->duplicates())->toBeEmpty();
});
