<?php

namespace App\Http\Controllers;

use App\Services\FailedJobs;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class FailedJobsController extends Controller
{
    public function __construct(private FailedJobs $failedJobs)
    {
        parent::__construct();
    }

    public function retry(string $uuid): RedirectResponse
    {
        $this->ensureExists($uuid);

        $this->failedJobs->retry([$uuid]);

        return $this->backWith('admin.failed-job-retried');
    }

    /**
     * Retry every failed job, or only those of the queue the list is narrowed to.
     */
    public function retryAll(): RedirectResponse
    {
        request()->validate(['queue' => ['nullable', 'string', 'max:255']]);

        $this->failedJobs->retryAll(request('queue'));

        return $this->backWith('admin.failed-jobs-retried');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        $this->ensureExists($uuid);

        $this->failedJobs->forget($uuid);

        return $this->backWith('admin.failed-job-deleted');
    }

    /**
     * Discard every failed job, or only those of the queue the list is narrowed to.
     */
    public function destroyAll(): RedirectResponse
    {
        request()->validate(['queue' => ['nullable', 'string', 'max:255']]);

        $this->failedJobs->forgetAll(request('queue'));

        return $this->backWith('admin.failed-jobs-deleted');
    }

    private function ensureExists(string $uuid): void
    {
        abort_if($this->failedJobs->exists($uuid) === false, 404);
    }

    private function backWith(string $message): RedirectResponse
    {
        Inertia::flash(['message' => $message, 'color' => 'success']);

        return back();
    }
}
