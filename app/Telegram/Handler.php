<?php

namespace App\Telegram;

use App\Enums\AnnouncementStatus;
use App\Enums\IncidentStatus;
use App\Enums\ResumeStatus;
use App\Models\Announcement;
use App\Models\Incident;
use App\Models\TelegramAdmin;
use App\Models\UserResume;
use App\Services\AnnouncementService;
use App\Services\Monitoring\IncidentService;
use DefStudio\Telegraph\Handlers\WebhookHandler;
use DefStudio\Telegraph\Models\TelegraphChat;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Keyboard\Button;
use DefStudio\Telegraph\Keyboard\Keyboard;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Stringable;

class Handler extends WebhookHandler
{
    public function start() : void
    {
        $chat = $this->chat;

//        if(false){
            if ($chat instanceof TelegraphChat) {
                Telegraph::chat($chat)
                    ->message('Добро пожаловать!')
                    ->send();

                $telegramAdmin = TelegramAdmin::where('chat_id', (string)$chat->chat_id)->first();


                if(!$telegramAdmin){
                    TelegramAdmin::create([
                        'chat_id' => (string)$chat->chat_id,
                        'name' => (string)$this->message->from()->username(),
                    ]);
                }
            } else {
                $this->reply('Чат не найден');
            }
//        } else {
//            $this->reply('Добро пожаловать');
//        }
    }

    public function help(): void
    {
        $this->reply("we can't help " . $this->chat->chat_id);
    }

    protected function handleUnknownCommand(Stringable $text): void
    {
        $this->reply('Неизвестная команда');
    }

    public function accept()
    {
        try {
            $id = $this->data->get('id');
            $chat_id = $this->data->get('chat_id');
            $announcement = Announcement::findOrFail($id);
            $announcement->status = AnnouncementStatus::ACTIVE->value;
            $announcement->published_at = now();
            $announcement->save();

            Log::info('Announcement accepted and activated.', ['announcement_id' => $announcement->id]);

            Telegraph::chat($chat_id)
                ->message("Объявление ID {$announcement->id} успешно принято и активировано.")
                ->send();

            return response()->json(['status' => 'success', 'message' => 'Announcement accepted and activated.']);
        } catch (\Exception $e) {
            Log::error('Failed to accept the announcement.', ['announcement_id' => $id, 'error' => $e->getMessage()]);
            return response()->json(['status' => 'error', 'message' => 'Failed to accept the announcement.'], 500);
        }
    }

    public function reject()
    {
        try {
            $id = $this->data->get('id');
            $chat_id = $this->data->get('chat_id');
            $announcement = Announcement::findOrFail($id);
            $announcement->status = AnnouncementStatus::BLOCKED->value;
            $announcement->save();

            Log::info('Announcement rejected and deactivated.', ['announcement_id' => $announcement->id]);

            Telegraph::chat($chat_id)
                ->message("Объявление ID {$announcement->id} отклонено и деактивировано.")
                ->send();

            return response()->json(['status' => 'success', 'message' => 'Announcement rejected and deactivated.']);
        } catch (\Exception $e) {
            Log::error('Failed to reject the announcement.', ['announcement_id' => $id, 'error' => $e->getMessage()]);
            return response()->json(['status' => 'error', 'message' => 'Failed to reject the announcement.'], 500);
        }
    }

    public function acceptResume()
    {
        try {
            $id = $this->data->get('id');
            $chat_id = $this->data->get('chat_id');
            $resume = UserResume::findOrFail($id);
            $resume->reject_reason = null;
            if (!$resume->published_at) {
                $resume->published_at = now();
            }
            $resume->changeStatus(ResumeStatus::ACTIVE);

            Log::info('Resume accepted and published.', ['resume_id' => $resume->id]);

            Telegraph::chat($chat_id)
                ->message("Резюме ID {$resume->id} принято и опубликовано.")
                ->send();

            return response()->json(['status' => 'success', 'message' => 'Resume accepted and published.']);
        } catch (\Exception $e) {
            Log::error('Failed to accept the resume.', ['resume_id' => $id ?? null, 'error' => $e->getMessage()]);
            return response()->json(['status' => 'error', 'message' => 'Failed to accept the resume.'], 500);
        }
    }

    public function rejectResume()
    {
        try {
            $id = $this->data->get('id');
            $chat_id = $this->data->get('chat_id');
            $resume = UserResume::findOrFail($id);
            $resume->reject_reason = 'Отклонено модератором.';
            $resume->changeStatus(ResumeStatus::REJECTED, 'Отклонено модератором.');

            Log::info('Resume rejected.', ['resume_id' => $resume->id]);

            Telegraph::chat($chat_id)
                ->message("Резюме ID {$resume->id} отклонено.")
                ->send();

            return response()->json(['status' => 'success', 'message' => 'Resume rejected.']);
        } catch (\Exception $e) {
            Log::error('Failed to reject the resume.', ['resume_id' => $id ?? null, 'error' => $e->getMessage()]);
            return response()->json(['status' => 'error', 'message' => 'Failed to reject the resume.'], 500);
        }
    }

    /** Кнопка «Принять, выложить в 9:00» под новой вакансией: публикация в ближайшие 9 утра. */
    public function acceptMorning(): void
    {
        // Только нажатие кнопки и только в чате модерации вакансий (туда их шлёт notifyAdmin).
        if (! $this->callbackQuery) {
            return;
        }

        $moderationChatId = (string) TelegramAdmin::query()->orderBy('id')->value('chat_id');
        $chatId = (string) $this->callbackQuery->message()?->chat()?->id();

        if ($moderationChatId === '' || $chatId !== $moderationChatId) {
            $this->reply('Недоступно в этом чате');

            return;
        }

        $announcement = Announcement::find((int) $this->data->get('id'));

        if (! $announcement) {
            $this->reply('Вакансия не найдена');

            return;
        }

        if ($announcement->status !== AnnouncementStatus::ON_MODERATION) {
            $this->reply('Уже: '.$announcement->status->getLabel());

            return;
        }

        $service = app(AnnouncementService::class);
        $publishAt = $service->nextMorningPublication();
        $service->schedulePublication($announcement, $publishAt);

        Log::info('Announcement scheduled for publication.', ['announcement_id' => $announcement->id, 'publish_at' => $publishAt]);

        $this->reply('Будет опубликована '.$publishAt->format('d.m в H:i'));
        Telegraph::chat($chatId)
            ->message("Объявление ID {$announcement->id} принято и будет опубликовано {$publishAt->format('d.m.Y в H:i')}.")
            ->send();
    }

    /** Кнопка «🛠 В работу» под сообщением бота мониторинга. */
    public function incidentProgress(): void
    {
        $this->changeIncidentStatus(IncidentStatus::IN_PROGRESS);
    }

    /** Кнопка «✅ Устранено» под сообщением бота мониторинга. */
    public function incidentResolve(): void
    {
        $this->changeIncidentStatus(IncidentStatus::RESOLVED);
    }

    private function changeIncidentStatus(IncidentStatus $status): void
    {
        // Только нажатие кнопки — не текстовая команда /incidentResolve в чате.
        if (! $this->callbackQuery) {
            return;
        }

        // Колбэки из незнакомых чатов telegraph пропускает (allow_callback_queries_from_unknown_chats),
        // поэтому статус меняем только из группы ответственных.
        $alertsChatId = (string) config('monitoring.alerts_chat_id');
        $chatId = (string) $this->callbackQuery->message()?->chat()?->id();

        if ($alertsChatId === '' || $chatId !== $alertsChatId) {
            $this->reply('Недоступно в этом чате');

            return;
        }

        $incident = Incident::find((int) $this->data->get('id'));

        if (! $incident) {
            $this->reply('Инцидент не найден');

            return;
        }

        $from = $this->callbackQuery->from();
        $who = $from->username() !== '' ? '@'.$from->username() : $from->firstName();

        if (! app(IncidentService::class)->changeStatus($incident, $status, $who.' (Telegram)')) {
            $this->reply('Уже: '.$incident->status->label());

            return;
        }

        $this->reply('Статус: '.$status->label());
    }
}
