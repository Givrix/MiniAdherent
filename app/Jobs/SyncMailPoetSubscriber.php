<?php

namespace App\Jobs;

use App\Models\Member;
use App\Services\MailPoet;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncMailPoetSubscriber implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * En cas d'indisponibilité du WordPress, la tâche est retentée selon backoff().
     * Une fois les tentatives épuisées, la tâche rejoint la table failed_jobs.
     */
    public int $tries = 5;

    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    public function __construct(public int $memberId)
    {
    }

    public function handle(MailPoet $mailpoet): void
    {
        $member = Member::find($this->memberId);

        if (! $mailpoet->enabled() || ! $member || blank($member->email)) {
            return;
        }

        if (filled($member->firstname)) {
            [$firstName, $lastName] = [$member->firstname, $member->lastname];
        } elseif (filled($member->pseudo)) {
            [$firstName, $lastName] = [$member->pseudo, null];
        } else {
            [$firstName, $lastName] = [null, null];
        }

        $mailpoet->subscribe($member->email, $firstName, $lastName);
    }
}
