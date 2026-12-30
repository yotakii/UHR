<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** إبلاغ صاحب السيرة بأن الشركة أضافت سيرته المحفوظة لديها إلى شاغر (تقرير العميل 1.14) — مع رابط متابعة الطلب أو طلب حذف البيانات */
class CvAddedToJob extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $url, public bool $activate, public string $jobAr, public string $jobEn, public string $companyAr, public string $companyEn, public string $ref) {}

    public function via(object $notifiable): array { return ['mail']; }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("سيرتك الذاتية مرشّحة لوظيفة {$this->jobAr} · Your CV is being considered for {$this->jobEn}")->view('mail.notice', [
            'company' => ['ar' => $this->companyAr, 'en' => $this->companyEn], 'url' => $this->url, 'name' => $notifiable->name,
            'ar' => ['title' => "سيرتك الذاتية مرشّحة لوظيفة {$this->jobAr}", 'body' => "أضافت {$this->companyAr} سيرتك الذاتية المحفوظة لديها إلى المرشحين لوظيفة {$this->jobAr}. رقم الطلب: {$this->ref}. من الرابط يمكنك متابعة الطلب.",
                'hint' => 'إن لم ترغب بالمتابعة، يمكنك طلب حذف بياناتك من صفحة الطلب.', 'action' => $this->activate ? 'تفعيل الحساب ومتابعة الطلب' : 'متابعة الطلب'],
            'en' => ['title' => "Your CV is being considered for {$this->jobEn}", 'body' => "{$this->companyEn} added the CV it holds for you to the candidates for {$this->jobEn}. Application number: {$this->ref}. Use the link to follow it.",
                'hint' => 'If you do not wish to continue, you can ask for your data to be erased from the application page.', 'action' => $this->activate ? 'Activate account and follow' : 'Follow the application'],
        ]);
    }
}
