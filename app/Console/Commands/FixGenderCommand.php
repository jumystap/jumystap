<?php

namespace App\Console\Commands;

use App\Enums\Roles;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class FixGenderCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:fix-gender {arg}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $arg = $this->argument('arg');
        $this->info('Started at: ' . date('d.m.Y H:i:s'));

        $baseUri = config('services.gender.uri');
        $key = config('services.gender.key' . $arg);

        if (blank($key)) {
            $this->error("Не задан GENDER_API_KEY_{$arg} в .env");

            return self::FAILURE;
        }

        $users = User::query()
            ->where('role_id', Roles::EMPLOYEE->value)
            ->where('fixed', 0)
            ->limit(200)
            ->get();

        foreach ($users as $user) {
            $params = [
                'name' => $user->name,
                'key' => $key,
            ];
            $response = Http::get($baseUri . 'api', $params);
            $data = $response->json();

            if ($response->successful()) {
                if (!empty($data)) {
                    $gender = $data['gender'] == 'female' ? 'ж' : 'м';
                    $user->forceFill(['gender' => $gender, 'fixed' => $data['probability']])->save();
                    $this->info($user->id . ') ' . $user->name . ' - ' . $user->gender);
                }
            } else {
                if ($data['status'] === false) {
                    $this->warn($data['errmsg']);
                    break;
                }
            }
        }

        $this->info('Completed at: ' . date('d.m.Y H:i:s'));
    }
}
