<?php

namespace App\Jobs;

use App\Models\TalentProfile;
use App\Services\Talent\CvTranslate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** ترجمة السيرة إلى الإنكليزية على طابور «ai» (النموذج المحلي نفسه الذي يقرأ السير) */
class TranslateTalentCv implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 900;

    public function __construct(public int $profileId) {}

    public function handle(CvTranslate $svc): void
    {
        if ($p = TalentProfile::find($this->profileId)) $svc->run($p);
    }

    public function failed(\Throwable $e): void
    {
        TalentProfile::whereKey($this->profileId)->whereIn('en_status', ['pending', 'running'])->update(['en_status' => 'failed', 'updated_at' => now()]);
    }
}
