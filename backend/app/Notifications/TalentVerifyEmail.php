<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** رابط تأكيد بريد حساب الملف المهني (UHR TALENT) — لا يدخل الحساب قبل فتحه */
class TalentVerifyEmail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $path, public int $hours) {}

    public function via(object $notifiable): array { return ['mail']; }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('تأكيد بريدك الإلكتروني · Confirm your email — UHR TALENT')->view('mail.notice', [
            'company' => ['ar' => 'UHR TALENT', 'en' => 'UHR TALENT'], 'url' => rtrim(config('app.frontend_url'), '/').$this->path,
            'name' => method_exists($notifiable, 'displayName') ? $notifiable->displayName('ar') : '',
            'ar' => ['title' => 'أكّد بريدك لتفعيل حسابك', 'body' => "أنشأت حساباً في UHR TALENT بهذا البريد. اضغط الزر لتأكيده وبدء ملفك المهني. صلاحية الرابط {$this->hours} ساعة، ولا يعمل الحساب قبل التأكيد.",
                'hint' => 'إن لم تنشئ هذا الحساب فتجاهل الرسالة؛ يُحذف الحساب غير المؤكد تلقائياً.', 'action' => 'تأكيد البريد'],
            'en' => ['title' => 'Confirm your email to activate your account', 'body' => "You created a UHR TALENT account with this email. Press the button to confirm it and start your profile. The link is valid for {$this->hours} hours; the account cannot be used before confirmation.",
                'hint' => 'If you did not create this account, ignore this message — unconfirmed accounts are deleted automatically.', 'action' => 'Confirm email'],
        ]);
    }
}
