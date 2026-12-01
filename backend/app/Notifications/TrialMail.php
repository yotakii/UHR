<?php

namespace App\Notifications;

use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** رسائل الفترة التجريبية لمدير الشركة: تذكير، انتهاء، قفل، تمديد، تفعيل الاشتراك */
class TrialMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Company $company, public string $ar, public string $en) {}

    public function via(object $notifiable): array { return ['mail']; }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('UHR — '.$this->company->name_ar)->view('mail.notice', [
            'company' => ['ar' => $this->company->name_ar, 'en' => $this->company->name_en], 'url' => rtrim(config('app.frontend_url'), '/').'/',
            'name' => method_exists($notifiable, 'displayName') ? $notifiable->displayName('ar') : '',
            'ar' => ['title' => 'الفترة التجريبية', 'body' => $this->ar, 'hint' => '', 'action' => 'فتح النظام'],
            'en' => ['title' => 'Your trial', 'body' => $this->en, 'hint' => '', 'action' => 'Open UHR'],
        ]);
    }
}
