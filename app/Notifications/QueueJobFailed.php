<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent right away rather than queued: it reports that the queue is failing,
 * so it must not depend on the queue to be delivered.
 */
class QueueJobFailed extends Notification
{
    public function __construct(private string $jobName) {}

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array<int, string>
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        $site = getSiteConfig('name');

        return (new MailMessage)
            ->subject(__('[:site] Action required: a background job failed.', ['site' => $site]))
            ->greeting(__('Hello!'))
            ->line(__('Your action is required.').' '
                .__('The background job :job failed at :site and will not be retried on its own.', ['job' => $this->jobName, 'site' => $site]))
            ->line(__('Other jobs that fail within the next hour will not be emailed. Please login to the admin panel or click the link below to review, retry or discard all failed jobs.'))
            ->action(__('Manage Failed Jobs'), route('admin.failed-jobs'));
    }
}
