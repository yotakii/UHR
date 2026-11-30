<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** رسائل UHR TALENT لصاحب الملف (تفعيل المميّز، رفض الطلب، اقتراب الانتهاء) — ثنائية اللغة بقالب الإشعار العام */
class TalentMail extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array{title: string, body: string, hint?: string, action?: string} $ar */
    public function __construct(public string $subject, public array $ar, public array $en, public string $path = '/my/passport') {}

    public function via(object $notifiable): array { return ['mail']; }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->subject)->view('mail.notice', [
            'company' => ['ar' => 'UHR TALENT', 'en' => 'UHR TALENT'], 'url' => rtrim(config('app.frontend_url'), '/').$this->path,
            'name' => method_exists($notifiable, 'displayName') ? $notifiable->displayName('ar') : '',
            'ar' => $this->ar + ['hint' => '', 'action' => 'فتح ملفي المهني'], 'en' => $this->en + ['hint' => '', 'action' => 'Open my profile'],
        ]);
    }
}
