<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The queue jobs that ran out of attempts, for admins to review, retry or
 * discard from the admin panel. Their payloads never leave this class: they
 * can carry what the job was handed (verification codes, email addresses),
 * so admins get the job's name and the exception it failed with, not its data.
 */
class FailedJobs
{
    public function __construct(private FailedJobProviderInterface $failer) {}

    /**
     * One page of failed jobs, newest first, optionally limited to one queue
     * and to the jobs whose name or exception contains the search text.
     *
     * @return Paginator<int, array{uuid: string, name: string|null, connection: string, queue: string, failed_at: Carbon, message: string, details: string}>
     */
    public function page(?string $queue, ?string $search, int $perPage): Paginator
    {
        $currentPage = Paginator::resolveCurrentPage();

        // One row past the page tells the paginator whether another page follows
        $jobs = $this->query($queue)
            ->when($search !== null, fn (Builder $query) => $query->where(
                fn (Builder $matches) => $matches->whereLike('exception', '%'.$search.'%')
                    ->orWhereLike('payload->displayName', '%'.$search.'%'),
            ))
            ->orderByDesc('failed_at')
            ->orderByDesc('id')
            ->offset(($currentPage - 1) * $perPage)
            ->limit($perPage + 1)
            ->get()
            ->map($this->summary(...));

        return (new Paginator($jobs, $perPage, $currentPage, ['path' => Paginator::resolveCurrentPath()]))
            ->withQueryString();
    }

    public function count(): int
    {
        return $this->query(null)->count();
    }

    /**
     * The queues that have failed jobs, so the list can be narrowed to one.
     *
     * @return array<int, string>
     */
    public function queues(): array
    {
        return $this->query(null)->distinct()->orderBy('queue')->pluck('queue')->map(strval(...))->values()->all();
    }

    public function exists(string $uuid): bool
    {
        return $this->failer->find($uuid) !== null;
    }

    /**
     * Push the given failed jobs back onto their queues, leaving the list.
     *
     * @param  list<int|string>  $uuids
     */
    public function retry(array $uuids): void
    {
        if ($uuids === []) {
            return;
        }

        // queue:retry refreshes what a retry needs (the retry deadline, encrypted commands) before pushing
        Artisan::call('queue:retry', ['id' => $uuids]);
    }

    /**
     * Push every failed job of the given queue, or of all queues, back onto its queue.
     */
    public function retryAll(?string $queue): void
    {
        $this->retry($this->failer->ids($queue));
    }

    public function forget(string $uuid): void
    {
        $this->failer->forget($uuid);
    }

    /**
     * Discard every failed job of the given queue, or of all queues.
     */
    public function forgetAll(?string $queue): void
    {
        if ($queue === null) {
            $this->failer->flush();

            return;
        }

        foreach ($this->failer->ids($queue) as $uuid) {
            $this->failer->forget($uuid);
        }
    }

    private function query(?string $queue): Builder
    {
        return DB::connection(config('queue.failed.database'))
            ->table(config('queue.failed.table'))
            ->when($queue !== null, fn (Builder $query) => $query->where('queue', $queue));
    }

    /**
     * What the admin panel shows of a failed job: the exception's first line
     * as its message and the rest (the stack trace) as its details.
     *
     * @return array{uuid: string, name: string|null, connection: string, queue: string, failed_at: Carbon, message: string, details: string}
     */
    private function summary(stdClass $job): array
    {
        $payload = json_decode($job->payload, true);
        [$message, $details] = array_pad(explode("\n", trim($job->exception), 2), 2, '');

        return [
            'uuid' => $job->uuid,
            'name' => is_array($payload) === true ? ($payload['displayName'] ?? null) : null,
            'connection' => $job->connection,
            'queue' => $job->queue,
            'failed_at' => Carbon::parse($job->failed_at),
            'message' => $message,
            'details' => $details,
        ];
    }
}
