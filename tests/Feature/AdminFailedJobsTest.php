<?php

use App\Jobs\RecalculateAura;
use App\Notifications\QueueJobFailed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\travel;

beforeEach(function (): void {
    // Components live under resources/js/components, not Inertia's default Pages directory.
    config(['inertia.testing.ensure_pages_exist' => false]);
});

/**
 * Record a failed job the way a queue worker does, returning its UUID.
 *
 * @param  array<string, mixed>  $payload
 */
function createFailedJob(string $queue = 'default', string $exception = 'RuntimeException: Boom in /app/Job.php:10', array $payload = []): string
{
    $uuid = (string) Str::uuid();

    app('queue.failer')->log('database', $queue, json_encode([
        'uuid' => $uuid,
        'displayName' => 'App\\Jobs\\RecalculateAura',
        'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
        'data' => ['commandName' => RecalculateAura::class, 'command' => serialize(new RecalculateAura)],
        ...$payload,
    ], JSON_THROW_ON_ERROR), new RuntimeException($exception));

    return $uuid;
}

function jobFailedEvent(): JobFailed
{
    $payload = json_encode(['job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'displayName' => 'App\\Jobs\\RecalculateAura'], JSON_THROW_ON_ERROR);

    return new JobFailed('database', new SyncJob(app(), $payload, 'database', 'default'), new RuntimeException('Boom'));
}

describe('the admin failed jobs page', function (): void {
    it('renders with the queues that have failed jobs', function (): void {
        // Given
        $admin = actingAsAdmin();
        createFailedJob('mail');
        createFailedJob('default');
        createFailedJob('default');

        // When
        $response = actingAs($admin)->get(route('admin.failed-jobs'));

        // Then
        $response->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/PoAdminFailedJobs')
                ->where('queues', ['default', 'mail']));
    });

    it('forbids non-admins', function (): void {
        // When
        $response = actingAs(createUser())->get(route('admin.failed-jobs'));

        // Then
        $response->assertForbidden();
    });
});

describe('the admin failed jobs list', function (): void {
    it('returns the job summary and exception but never the payload', function (): void {
        // Given
        $admin = actingAsAdmin();
        $secret = fake()->numerify('code-######');
        $uuid = createFailedJob(payload: ['secret' => $secret]);

        // When
        $response = actingAs($admin)->getJson(route('admin.failed-jobs'));

        // Then
        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $uuid)
            ->assertJsonPath('data.0.name', 'App\\Jobs\\RecalculateAura')
            ->assertJsonPath('data.0.queue', 'default')
            ->assertJsonPath('data.0.message', fn (string $message): bool => str_contains($message, 'Boom'))
            ->assertJsonMissingPath('data.0.payload');
        expect($response->getContent())->not->toContain($secret);
    });

    it('narrows the list to one queue and to jobs matching the search', function (): void {
        // Given
        $admin = actingAsAdmin();
        $expected = createFailedJob('mail', 'Connection refused by the mail server');
        createFailedJob('mail', 'Timeout');
        createFailedJob('default', 'Connection refused by the mail server');

        // When
        $response = actingAs($admin)->getJson(route('admin.failed-jobs', ['queue' => 'mail', 'search' => 'refused']));

        // Then
        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $expected);
    });

    it('matches the search against the job name', function (): void {
        // Given
        $admin = actingAsAdmin();
        $expected = createFailedJob(payload: ['displayName' => 'App\\Notifications\\WritingLiked']);
        createFailedJob();

        // When
        $response = actingAs($admin)->getJson(route('admin.failed-jobs', ['search' => 'WritingLiked']));

        // Then
        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $expected);
    });
});

describe('retrying failed jobs', function (): void {
    it('pushes one job back onto its queue', function (): void {
        // Given
        Queue::fake();
        $admin = actingAsAdmin();
        $retried = createFailedJob('mail');
        $kept = createFailedJob('mail');

        // When
        $response = actingAs($admin)->post(route('admin.failed-jobs.retry', $retried));

        // Then
        $response->assertRedirect();
        assertDatabaseMissing('failed_jobs', ['uuid' => $retried]);
        assertDatabaseHas('failed_jobs', ['uuid' => $kept]);
        expect(Queue::pushedRaw(fn (string $payload, ?string $queue): bool => $queue === 'mail'))->toHaveCount(1);
    });

    it('pushes back every job of the chosen queue', function (): void {
        // Given
        Queue::fake();
        $admin = actingAsAdmin();
        createFailedJob('mail');
        createFailedJob('mail');
        $kept = createFailedJob('default');

        // When
        actingAs($admin)->post(route('admin.failed-jobs.retry-all', ['queue' => 'mail']))->assertRedirect();

        // Then
        assertDatabaseCount('failed_jobs', 1);
        assertDatabaseHas('failed_jobs', ['uuid' => $kept]);
        expect(Queue::rawPushes())->toHaveCount(2);
    });

    it('pushes back every job when no queue is chosen', function (): void {
        // Given
        Queue::fake();
        $admin = actingAsAdmin();
        createFailedJob('mail');
        createFailedJob('default');

        // When
        actingAs($admin)->post(route('admin.failed-jobs.retry-all'))->assertRedirect();

        // Then
        assertDatabaseCount('failed_jobs', 0);
        expect(Queue::rawPushes())->toHaveCount(2);
    });

    it('answers not found for an unknown job', function (): void {
        // When
        $response = actingAs(actingAsAdmin())->post(route('admin.failed-jobs.retry', (string) Str::uuid()));

        // Then
        $response->assertNotFound();
    });
});

describe('deleting failed jobs', function (): void {
    it('deletes one job', function (): void {
        // Given
        $admin = actingAsAdmin();
        $deleted = createFailedJob();
        $kept = createFailedJob();

        // When
        actingAs($admin)->delete(route('admin.failed-jobs.destroy', $deleted))->assertRedirect();

        // Then
        assertDatabaseMissing('failed_jobs', ['uuid' => $deleted]);
        assertDatabaseHas('failed_jobs', ['uuid' => $kept]);
    });

    it('deletes every job of the chosen queue', function (): void {
        // Given
        $admin = actingAsAdmin();
        createFailedJob('mail');
        $kept = createFailedJob('default');

        // When
        actingAs($admin)->delete(route('admin.failed-jobs.destroy-all', ['queue' => 'mail']))->assertRedirect();

        // Then
        assertDatabaseCount('failed_jobs', 1);
        assertDatabaseHas('failed_jobs', ['uuid' => $kept]);
    });

    it('deletes every job when no queue is chosen', function (): void {
        // Given
        $admin = actingAsAdmin();
        createFailedJob('mail');
        createFailedJob('default');

        // When
        actingAs($admin)->delete(route('admin.failed-jobs.destroy-all'))->assertRedirect();

        // Then
        assertDatabaseCount('failed_jobs', 0);
    });

    it('answers not found for an unknown job', function (): void {
        // When
        $response = actingAs(actingAsAdmin())->delete(route('admin.failed-jobs.destroy', (string) Str::uuid()));

        // Then
        $response->assertNotFound();
    });
});

describe('the admin summary', function (): void {
    it('counts the failed jobs', function (): void {
        // Given
        $admin = actingAsAdmin();
        createFailedJob();
        createFailedJob();

        // When
        $response = actingAs($admin)->get(route('admin.index'));

        // Then
        $response->assertInertia(fn ($page) => $page->where('counters.failed_jobs.count', 2));
    });
});

describe('the failed job alert', function (): void {
    it('emails the admins once an hour however many jobs fail', function (): void {
        // Given
        Notification::fake();
        config(['poetainos.emails.admin' => 'admin@example.com']);

        // When
        event(jobFailedEvent());
        event(jobFailedEvent());
        travel(61)->minutes();
        event(jobFailedEvent());

        // Then
        Notification::assertSentOnDemandTimes(QueueJobFailed::class, 2);
    });

    it('stays quiet when no admin email is configured', function (): void {
        // Given
        Notification::fake();
        config(['poetainos.emails.admin' => null]);

        // When
        event(jobFailedEvent());

        // Then
        Notification::assertNothingSent();
    });
});

it('prunes failed jobs older than thirty days every day', function (): void {
    // Given
    $events = collect(app(Schedule::class)->events());

    // When
    $prune = $events->first(fn ($event): bool => $event->command !== null && str_contains($event->command, 'queue:prune-failed'));

    // Then
    expect($prune)->not->toBeNull()
        ->and($prune?->command)->toContain('--hours=720');
});
