<?php

namespace App\Services;

use App\Notifications\QueueJobFailed;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Emails the admins when a queued job fails, at most once an hour: a broken
 * mailer or API can fail hundreds of jobs in minutes, and the admin panel
 * lists them all anyway.
 */
class FailedJobAlerter
{
    private const ALERT_LOCK_KEY = 'failed-jobs:alerted';

    private const ALERT_ONCE_PER_SECONDS = 3600;

    public function handle(JobFailed $event): void
    {
        $recipients = getSiteConfig('emails.admin');

        if (empty($recipients) === true) {
            return;
        }

        // cache()->add() only stores the key when it is missing, so only the first failure of the hour gets through
        if (cache()->add(self::ALERT_LOCK_KEY, true, self::ALERT_ONCE_PER_SECONDS) === false) {
            return;
        }

        try {
            Notification::route('mail', $recipients)->notifyNow(new QueueJobFailed($event->job->resolveName()));
        } catch (Throwable $exception) {
            // The worker is already handling one failure; a mail error must not interrupt it
            report($exception);
        }
    }
}
