<?php

use CSeidl\EmailComposer\Actions\Drafts\ApproveDraft;
use CSeidl\EmailComposer\Actions\Drafts\CancelSend;
use CSeidl\EmailComposer\Actions\Drafts\QueueSends;
use CSeidl\EmailComposer\Actions\Drafts\RetryDeliveries;
use CSeidl\EmailComposer\Actions\Drafts\ReturnDraftToDraft;
use CSeidl\EmailComposer\Actions\Drafts\SendDraft;
use CSeidl\EmailComposer\Actions\Drafts\SubmitDraft;
use CSeidl\EmailComposer\Contracts\EmailSenderInterface;
use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Enums\EmailAudience;
use CSeidl\EmailComposer\Enums\EmailDeliveryStatus;
use CSeidl\EmailComposer\Enums\EmailDraftStatus;
use CSeidl\EmailComposer\Exceptions\InvalidDraftStatus;
use CSeidl\EmailComposer\Exceptions\NoRecipients;
use CSeidl\EmailComposer\Filament\Resources\EmailDrafts\Pages\EditEmailDraft;
use CSeidl\EmailComposer\Jobs\QueueSendsJob;
use CSeidl\EmailComposer\Jobs\SendEmailJob;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\Recipient;
use CSeidl\EmailComposer\Models\RecipientList;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Orchestra\Testbench\Factories\UserFactory;

use function Pest\Livewire\livewire;

beforeEach(function () {
    config()->set('email-composer.queue.connection', 'sync');
    config()->set('email-composer.queue.queue', 'emails');
});

function approvedDraftWithRecipients(int $count = 3): EmailDraft
{
    $draft = EmailDraft::factory()->approved()->create();
    $draft->recipients()->attach(Recipient::factory()->count($count)->create());

    return $draft;
}

/** @return ArrayObject<int, int> ids of the recipients the sender is called for */
function recordSends(): ArrayObject
{
    $sent = new ArrayObject;

    test()->mock(EmailSenderInterface::class)->shouldReceive('send')
        ->andReturnUsing(function (EmailDraft $draft, Recipient $recipient) use ($sent) {
            $sent[] = $recipient->id;
        });

    return $sent;
}

/**
 * @param  iterable<int, int|Recipient>  $recipients
 * @return list<int>
 */
function sortedIds(iterable $recipients): array
{
    return collect($recipients)->map(fn ($r) => $r instanceof Recipient ? $r->id : $r)->sort()->values()->all();
}

/**
 * Runs $interfere once, when the first delivery row is inserted.
 *
 * @return ArrayObject<int, string> the insert it ran after
 */
function onDeliveryInsert(Closure $interfere): ArrayObject
{
    $inserts = new ArrayObject;

    DB::listen(function (QueryExecuted $event) use ($interfere, $inserts) {
        if (count($inserts) === 0 && preg_match('/^insert into .email_composer_draft_recipient/', $event->sql)) {
            $inserts[] = $event->sql;
            $interfere();
        }
    });

    return $inserts;
}

/** @return list<int> */
function pivotIds(EmailDraft $draft): array
{
    return sortedIds($draft->recipients()->pluck('email_composer_recipients.id'));
}

it('queues one send job per recipient on the configured queue', function () {
    Queue::fake([SendEmailJob::class]);
    $draft = approvedDraftWithRecipients(3);

    app(SendDraft::class)($draft);

    Queue::assertPushedOn('emails', SendEmailJob::class);
    expect(Queue::pushed(SendEmailJob::class)->map(fn (SendEmailJob $job) => $job->recipient->id)->sort()->values()->all())
        ->toBe(pivotIds($draft))
        ->and($draft->recipients()->wherePivotNull('queued_at')->count())->toBe(0);
});

it('pushes QueueSendsJob on the configured queue', function () {
    Queue::fake();
    config()->set('email-composer.queue.connection', 'database');
    $draft = approvedDraftWithRecipients(2);

    app(SendDraft::class)($draft);

    Queue::assertPushed(QueueSendsJob::class, fn (QueueSendsJob $job) => $job->draft->is($draft)
        && $job->connection === 'database'
        && $job->queue === 'emails');
});

it('pushes the send jobs in chunks of bulk.chunk_size', function () {
    config()->set('email-composer.bulk.chunk_size', 2);
    $chunks = [];
    $queue = Mockery::mock(QueueContract::class);
    $queue->shouldReceive('bulk')->andReturnUsing(function (array $jobs) use (&$chunks) {
        $chunks[] = count($jobs);
    });
    $this->mock(QueueFactory::class)->shouldReceive('connection')->with('sync')->andReturn($queue);
    $draft = approvedDraftWithRecipients(5);
    $draft->update(['status' => EmailDraftStatus::Sending]);

    app(QueueSends::class)($draft);

    expect($chunks)->toBe([2, 2, 1]);
});

it('refuses a draft that is not approved', function (EmailDraftStatus $status) {
    Queue::fake();
    $draft = EmailDraft::factory()->create(['status' => $status]);
    $draft->recipients()->attach(Recipient::factory()->create());

    expect(fn () => app(SendDraft::class)($draft))->toThrow(
        InvalidDraftStatus::class,
        "Cannot send draft #{$draft->id}: status is '{$status->label()}', expected 'Approved'.",
    );

    Queue::assertNothingPushed();
})->with([
    'draft' => EmailDraftStatus::Draft,
    'under review' => EmailDraftStatus::UnderReview,
    'already sending' => EmailDraftStatus::Sending,
    'already sent' => EmailDraftStatus::Sent,
]);

it('marks the draft sending when it is dispatched', function () {
    Queue::fake();
    $draft = approvedDraftWithRecipients(1);

    app(SendDraft::class)($draft);

    expect($draft->status)->toBe(EmailDraftStatus::Sending)
        ->and($draft->fresh()->status)->toBe(EmailDraftStatus::Sending);
});

it('refuses a second dispatch of a draft that is already sending', function () {
    Queue::fake([SendEmailJob::class]);
    $draft = approvedDraftWithRecipients(1);
    $stale = EmailDraft::find($draft->getKey());

    app(SendDraft::class)($draft);

    expect(fn () => app(SendDraft::class)($stale))
        ->toThrow(InvalidDraftStatus::class, "expected 'Approved'");

    Queue::assertPushed(SendEmailJob::class, 1);
});

it('ends sent when dispatched on the sync queue', function () {
    $draft = approvedDraftWithRecipients(1);
    $this->mock(EmailSenderInterface::class)->shouldReceive('send')->once();

    app(SendDraft::class)($draft);

    expect($draft->fresh()->status)->toBe(EmailDraftStatus::Sent);
});

it('ends cancelled when cancelled during the send and sent when not', function (bool $cancel, EmailDraftStatus $status) {
    config()->set('email-composer.bulk.chunk_size', 1);
    $draft = approvedDraftWithRecipients(3);
    $this->mock(EmailSenderInterface::class)->shouldReceive('send')
        ->andReturnUsing(fn () => $cancel ? app(CancelSend::class)($draft->fresh()) : null);

    app(SendDraft::class)($draft);

    expect($draft->fresh()->status)->toBe($status);
})->with([
    'cancelled' => [true, EmailDraftStatus::Cancelled],
    'not cancelled' => [false, EmailDraftStatus::Sent],
]);

it('ends in the status its deliveries leave it in, with sent_at set only when sent', function (array $deliveries, EmailDraftStatus $status) {
    $draft = EmailDraft::factory()->sending()->create();

    foreach ($deliveries as $delivery) {
        $draft->recipients()->attach(Recipient::factory()->create(), ['delivery_status' => $delivery]);
    }

    app(QueueSends::class)($draft);

    expect($draft->refresh()->status)->toBe($status)
        ->and($draft->sent_at !== null)->toBe($status === EmailDraftStatus::Sent);
})->with([
    'every delivery failed' => [['failed', 'failed'], EmailDraftStatus::Failed],
    'one failed and the rest were skipped' => [['failed', 'skipped', 'skipped'], EmailDraftStatus::Failed],
    'one was sent and the rest failed' => [['sent', 'failed', 'failed'], EmailDraftStatus::Sent],
    'every recipient was skipped' => [['skipped', 'skipped'], EmailDraftStatus::Sent],
    'one failed and one was cancelled' => [['failed', 'cancelled'], EmailDraftStatus::Cancelled],
]);

it('ends a retry by its result, but keeps a draft that was sent before sent', function (string $state, bool $succeeds, EmailDraftStatus $status) {
    config()->set('email-composer.queue.connection', 'database');
    config()->set('email-composer.queue.queue', null);
    $draft = draftInState($state);
    $recipient = Recipient::factory()->create();
    $draft->recipients()->attach($recipient, ['delivery_status' => 'failed']);
    $this->mock(EmailSenderInterface::class)->shouldReceive('send')->times($succeeds ? 1 : 3)
        ->andReturnUsing(fn () => $succeeds ? null : throw new RuntimeException('SMTP down'));

    app(RetryDeliveries::class)($draft, [$recipient->id]);

    // One try each pass, which the job's 30 second backoff spaces.
    foreach (range(1, 3) as $try) {
        workDatabaseQueue();
        $this->travel(31)->seconds();
    }

    expect($draft->fresh()->status)->toBe(EmailDraftStatus::Sending);

    $this->artisan('email-composer:queue-sends');

    expect($draft->refresh()->status)->toBe($status)
        ->and($draft->sent_at !== null)->toBe($status === EmailDraftStatus::Sent)
        ->and($draft->recipients()->sole()->pivot->delivery_status)->toBe($succeeds ? 'sent' : 'failed');
})->with([
    'a failed draft, delivered' => ['failed', true, EmailDraftStatus::Sent],
    'a failed draft, failing again' => ['failed', false, EmailDraftStatus::Failed],
    'a sent draft, failing again' => ['sent', false, EmailDraftStatus::Sent],
]);

it('ends cancelled when a retry of a failed draft is cancelled', function () {
    Queue::fake();
    $draft = EmailDraft::factory()->failed()->create();
    [$retried, $left] = Recipient::factory()->count(2)->create()->all();
    $draft->recipients()->attach([$retried->id, $left->id], ['delivery_status' => 'failed']);

    app(RetryDeliveries::class)($draft, [$retried->id]);
    app(CancelSend::class)($draft->fresh());

    expect($draft->fresh())
        ->status->toBe(EmailDraftStatus::Cancelled)
        ->sent_at->toBeNull()
        ->and($draft->recipients()->orderBy('email_composer_recipients.id')->pluck('delivery_status')->all())
        ->toBe(['cancelled', 'failed']);
});

it('resends to every recipient after a cancelled send is edited and approved again', function () {
    Storage::fake(config('email-composer.storage.disk'));
    config()->set('email-composer.bulk.chunk_size', 1);
    $draft = approvedDraftWithRecipients(3);
    $sends = [];
    $cancel = true;
    $this->mock(EmailSenderInterface::class)->shouldReceive('send')
        ->andReturnUsing(function (EmailDraft $sent, Recipient $recipient) use (&$sends, &$cancel) {
            $sends[] = [$recipient->id, $sent->subjectFor('en')];

            if ($cancel) {
                app(CancelSend::class)($sent->fresh());
            }
        });

    app(SendDraft::class)($draft);

    expect($draft->refresh()->status)->toBe(EmailDraftStatus::Cancelled)
        ->and($draft->recipients->pluck('pivot.delivery_status')->sort()->values()->all())
        ->toBe(['cancelled', 'cancelled', 'sent']);

    app(ReturnDraftToDraft::class)($draft);
    $draft->update(['subject' => ['en' => 'Fixed', 'es' => 'Arreglado']]);
    app(SubmitDraft::class)($draft);
    app(ApproveDraft::class)($draft, UserFactory::new()->create());
    $cancel = false;
    $sends = [];

    app(SendDraft::class)($draft->refresh());

    expect($draft->refresh()->status)->toBe(EmailDraftStatus::Sent)
        ->and(sortedIds(array_column($sends, 0)))->toBe(pivotIds($draft))
        ->and(array_unique(array_column($sends, 1)))->toBe(['Fixed'])
        ->and($draft->recipients->map(fn (Recipient $r) => $r->pivot->only('delivery_status', 'attempts'))->unique()->all())
        ->toBe([['delivery_status' => 'sent', 'attempts' => 1]]);
});

it('refuses a draft with no recipients', function () {
    Queue::fake();

    expect(fn () => app(SendDraft::class)(EmailDraft::factory()->approved()->create()))
        ->toThrow(NoRecipients::class, 'no recipients');

    Queue::assertNothingPushed();
});

it('sends to every recipient and marks the draft sent', function () {
    $draft = approvedDraftWithRecipients(2);
    $this->mock(EmailSenderInterface::class)->shouldReceive('send')->twice();

    EmailComposer::send($draft);

    expect($draft->refresh())
        ->status->toBe(EmailDraftStatus::Sent)
        ->sent_at->not->toBeNull();
    expect($draft->recipients->pluck('pivot.delivery_status')->all())->toBe(['sent', 'sent']);
});

it('marks the draft sent only after every chunk has been sent', function () {
    config()->set('email-composer.bulk.chunk_size', 1);
    $draft = approvedDraftWithRecipients(3);
    $this->mock(EmailSenderInterface::class)->shouldReceive('send')->times(3);

    EmailComposer::send($draft);

    expect($draft->refresh()->status)->toBe(EmailDraftStatus::Sent);
    expect($draft->recipients->pluck('pivot.delivery_status')->all())->toBe(['sent', 'sent', 'sent']);
});

it('sends through EmailComposer::send with the SendDraft bound in the container', function () {
    $draft = EmailDraft::factory()->approved()->create();
    $this->mock(SendDraft::class)->shouldReceive('__invoke')->once()->with($draft);

    EmailComposer::send($draft);
});

it('sends from the Filament send action', function () {
    Queue::fake([SendEmailJob::class]);
    $draft = approvedDraftWithRecipients(2);

    livewire(EditEmailDraft::class, ['record' => $draft->getRouteKey()])->callAction('send');

    Queue::assertPushed(SendEmailJob::class, 2);
});

it('sends to every recipient when the audience is all', function () {
    $recipients = Recipient::factory()->count(3)->create();
    Recipient::factory()->create()->delete();
    $draft = EmailDraft::factory()->approved()->create(['audience' => EmailAudience::All]);
    $sent = recordSends();

    app(SendDraft::class)($draft);

    expect(sortedIds($sent))->toBe(sortedIds($recipients))
        ->and(pivotIds($draft))->toBe(sortedIds($recipients));
});

it('sends to the members of the list when the audience is a list', function () {
    $members = Recipient::factory()->count(2)->create();
    Recipient::factory()->count(2)->create();
    $list = RecipientList::factory()->create();
    $list->recipients()->attach($members);
    $draft = EmailDraft::factory()->approved()->create(['audience' => EmailAudience::List, 'recipient_list_id' => $list->id]);
    $sent = recordSends();

    app(SendDraft::class)($draft);

    expect(sortedIds($sent))->toBe(sortedIds($members))
        ->and(pivotIds($draft))->toBe(sortedIds($members));
});

it('sends to the attached recipients when the audience is selected', function () {
    $chosen = Recipient::factory()->count(2)->create();
    Recipient::factory()->count(2)->create();
    $draft = EmailDraft::factory()->approved()->create(['audience' => EmailAudience::Selected]);
    $draft->recipients()->attach($chosen);
    $sent = recordSends();

    app(SendDraft::class)($draft);

    expect(sortedIds($sent))->toBe(sortedIds($chosen))
        ->and(pivotIds($draft))->toBe(sortedIds($chosen));
});

it('refuses a list draft whose list was deleted', function (bool $force) {
    Queue::fake();
    $list = RecipientList::factory()->create();
    $list->recipients()->attach(Recipient::factory()->create());
    $draft = EmailDraft::factory()->approved()->create(['audience' => EmailAudience::List, 'recipient_list_id' => $list->id]);

    $force ? $list->forceDelete() : $list->delete();

    expect(fn () => app(SendDraft::class)($draft->fresh()))
        ->toThrow(NoRecipients::class, 'recipient list no longer exists');

    Queue::assertNothingPushed();
    expect($draft->fresh()->status)->toBe(EmailDraftStatus::Approved);
})->with([
    'soft deleted' => false,
    'force deleted' => true,
]);

it('refuses an all draft when there are no recipients', function () {
    Queue::fake();
    $draft = EmailDraft::factory()->approved()->create(['audience' => EmailAudience::All]);

    expect(fn () => app(SendDraft::class)($draft))
        ->toThrow(NoRecipients::class, 'no recipients');

    Queue::assertNothingPushed();
});

it('does not send to a recipient added to the list after dispatch', function () {
    Queue::fake();
    $member = Recipient::factory()->create();
    $list = RecipientList::factory()->create();
    $list->recipients()->attach($member);
    $draft = EmailDraft::factory()->approved()->create(['audience' => EmailAudience::List, 'recipient_list_id' => $list->id]);

    app(SendDraft::class)($draft);
    $list->recipients()->attach(Recipient::factory()->create());

    expect(pivotIds($draft))->toBe([$member->id]);
});

it('queues only what the rate limit has room for, and the rest on later scheduled runs', function () {
    config()->set('email-composer.queue.connection', 'database');
    config()->set('email-composer.queue.queue', null);
    config(['email-composer.queue.rate_limit_per_minute' => 2]);
    $sent = recordSends();
    $draft = approvedDraftWithRecipients(5);

    app(SendDraft::class)($draft);
    workDatabaseQueue();

    expect($sent)->toHaveCount(2)
        ->and(DB::table('jobs')->count())->toBe(0);

    $this->artisan('email-composer:queue-sends');
    workDatabaseQueue();

    expect($sent)->toHaveCount(2);

    foreach ([4, 5] as $count) {
        $this->travel(61)->seconds();
        $this->artisan('email-composer:queue-sends');
        workDatabaseQueue();

        expect($sent)->toHaveCount($count);
    }

    expect($draft->fresh()->status)->toBe(EmailDraftStatus::Sending);

    $this->artisan('email-composer:queue-sends');

    expect(sortedIds($sent))->toBe(pivotIds($draft))
        ->and($draft->fresh()->status)->toBe(EmailDraftStatus::Sent);
});

it('queues a row again once its job has been gone longer than a job may retry', function () {
    Queue::fake([SendEmailJob::class]);
    $draft = approvedDraftWithRecipients(1);

    app(SendDraft::class)($draft);
    $this->artisan('email-composer:queue-sends');

    Queue::assertPushed(SendEmailJob::class, 1);

    $this->travel(1)->day();
    $this->travel(1)->second();
    $this->artisan('email-composer:queue-sends');

    Queue::assertPushed(SendEmailJob::class, 2);
});

it('stops a run whose time is up, and the next run continues', function () {
    Queue::fake([SendEmailJob::class]);
    config()->set('email-composer.bulk.chunk_size', 1);
    $draft = approvedDraftWithRecipients(3);
    $stamps = 0;
    DB::listen(function (QueryExecuted $event) use (&$stamps) {
        if (preg_match('/^update .email_composer_draft_recipient. set .queued_at/', $event->sql) && ++$stamps === 1) {
            $this->travel(QueueSends::RUN_SECONDS + 1)->seconds();
        }
    });

    app(SendDraft::class)($draft);

    Queue::assertPushed(SendEmailJob::class, 1);
    expect($draft->fresh()->status)->toBe(EmailDraftStatus::Sending);

    $this->artisan('email-composer:queue-sends');

    expect(sortedIds(Queue::pushed(SendEmailJob::class)->map(fn (SendEmailJob $job) => $job->recipient->id)))
        ->toBe(pivotIds($draft));
});

it('queues each recipient once when a second run starts after the first run\'s lock expired', function () {
    Queue::fake([SendEmailJob::class]);
    $draft = approvedDraftWithRecipients(3);
    $draft->update(['status' => EmailDraftStatus::Sending]);
    $reads = 0;
    DB::listen(function (QueryExecuted $event) use ($draft, &$reads) {
        if (preg_match('/^select .* from .email_composer_draft_recipient. .* order by .recipient_id. asc limit/', $event->sql) && ++$reads === 1) {
            Cache::lock("email-composer:queue-sends:{$draft->id}")->forceRelease();
            app(QueueSends::class)($draft->fresh());
        }
    });

    app(QueueSends::class)($draft);

    expect($reads)->toBeGreaterThan(0)
        ->and(sortedIds(Queue::pushed(SendEmailJob::class)->map(fn (SendEmailJob $job) => $job->recipient->id)))
        ->toBe(pivotIds($draft));
});

it('cancels every recipient not sent yet at once', function () {
    config()->set('email-composer.queue.connection', 'database');
    config()->set('email-composer.queue.queue', null);
    config(['email-composer.queue.rate_limit_per_minute' => 1]);
    recordSends();
    $draft = approvedDraftWithRecipients(3);

    app(SendDraft::class)($draft);
    workDatabaseQueue();
    app(CancelSend::class)($draft->fresh());

    expect($draft->recipients()->orderBy('email_composer_recipients.id')->pluck('delivery_status')->all())->toBe(['sent', 'cancelled', 'cancelled'])
        ->and($draft->fresh()->status)->toBe(EmailDraftStatus::Cancelled);
});

it('queues no more sends than the rate limit has room for, counting those still queued', function () {
    Queue::fake([SendEmailJob::class]);
    config(['email-composer.queue.rate_limit_per_minute' => 2]);
    $draft = approvedDraftWithRecipients(5);

    app(SendDraft::class)($draft);
    $this->artisan('email-composer:queue-sends');

    Queue::assertPushed(SendEmailJob::class, 2);
});

it('leaves the draft and its delivery rows unchanged when writing the rows fails', function () {
    Queue::fake();
    [$sent, $left] = Recipient::factory()->count(2)->create();
    Recipient::factory()->count(2)->create();
    $draft = EmailDraft::factory()->approved()->create(['audience' => EmailAudience::All]);
    $draft->recipients()->attach([$sent->id, $left->id], ['delivery_status' => 'sent', 'locale' => 'en', 'attempts' => 1]);
    $left->delete();
    $rows = fn () => DB::table('email_composer_draft_recipient')->orderBy('id')->get()->all();
    $before = $rows();
    onDeliveryInsert(fn () => throw new RuntimeException('connection lost'));

    expect(fn () => app(SendDraft::class)($draft))->toThrow(RuntimeException::class, 'connection lost');

    expect($draft->fresh()->status)->toBe(EmailDraftStatus::Approved)
        ->and($draft->status)->toBe(EmailDraftStatus::Approved)
        ->and($rows())->toEqual($before);
    Queue::assertNothingPushed();
});

it('sends once to each recipient when the scheduled run comes while the delivery rows are written', function () {
    $recipients = Recipient::factory()->count(3)->create();
    $draft = EmailDraft::factory()->approved()->create(['audience' => EmailAudience::All]);
    $sent = recordSends();
    $sentWhileWriting = null;
    onDeliveryInsert(function () use ($sent, &$sentWhileWriting) {
        Artisan::call('email-composer:queue-sends');
        $sentWhileWriting = count($sent);
    });

    app(SendDraft::class)($draft);

    expect($sentWhileWriting)->toBe(0)
        ->and(sortedIds($sent))->toBe(sortedIds($recipients))
        ->and($draft->fresh()->status)->toBe(EmailDraftStatus::Sent);
});

it('sends once to each recipient when the scheduled run comes as the draft is marked sending', function () {
    $recipients = Recipient::factory()->count(3)->create();
    $draft = EmailDraft::factory()->approved()->create(['audience' => EmailAudience::All]);
    $sent = recordSends();
    $marks = 0;
    DB::listen(function (QueryExecuted $event) use (&$marks) {
        if (preg_match('/^update .email_composer_drafts. set .status/', $event->sql) && ++$marks === 1) {
            Artisan::call('email-composer:queue-sends');
        }
    });

    app(SendDraft::class)($draft);

    expect($marks)->toBeGreaterThan(0)
        ->and(sortedIds($sent))->toBe(sortedIds($recipients))
        ->and($draft->fresh()->status)->toBe(EmailDraftStatus::Sent);
});

it('leaves no pending row on a cancelled draft when a cancel comes while the delivery rows are written', function () {
    Queue::fake([SendEmailJob::class]);
    Recipient::factory()->count(3)->create();
    $draft = EmailDraft::factory()->approved()->create(['audience' => EmailAudience::All]);
    $inserts = onDeliveryInsert(fn () => rescue(fn () => app(CancelSend::class)(EmailDraft::find($draft->id)), report: false));

    app(SendDraft::class)($draft);

    expect($inserts)->toHaveCount(1)
        ->and($draft->fresh()->status)->toBe(EmailDraftStatus::Sending)
        ->and($draft->deliveries()->pluck('delivery_status')->unique()->all())->toBe([EmailDeliveryStatus::Pending]);
    Queue::assertPushed(SendEmailJob::class, 3);
});

it('sends to the audience the draft has now, not the one it was loaded with', function () {
    Queue::fake();
    $draft = approvedDraftWithRecipients(1);
    Recipient::factory()->count(2)->create();
    $stale = EmailDraft::find($draft->id);
    $draft->update(['audience' => EmailAudience::All]);

    app(SendDraft::class)($stale);

    expect(pivotIds($draft))->toBe(sortedIds(Recipient::all()));
});

it('deletes delivery rows 1,000 at a time and inserts them 400 at a time', function () {
    Queue::fake();
    $draft = EmailDraft::factory()->approved()->create(['audience' => EmailAudience::All]);
    $newRecipientIds = function (string $prefix, int $count, ?Carbon $deletedAt = null): array {
        Recipient::insert(array_map(fn (int $i) => [
            'name' => $prefix,
            'email' => "{$prefix}{$i}@example.com",
            'deleted_at' => $deletedAt,
        ], range(1, $count)));

        return Recipient::withTrashed()->where('name', $prefix)->pluck('id')->all();
    };
    $draft->recipients()->attach($newRecipientIds('left', 1001, now()));
    $added = $newRecipientIds('added', 401);
    $queries = ['delete' => 0, 'insert' => 0];
    DB::listen(function (QueryExecuted $event) use (&$queries) {
        if (preg_match('/^(delete from|insert into) .email_composer_draft_recipient/', $event->sql, $match)) {
            $queries[strtok($match[1], ' ')]++;
        }
    });

    app(SendDraft::class)($draft);

    expect($queries)->toBe(['delete' => 2, 'insert' => 2])
        ->and($draft->deliveries()->pluck('recipient_id')->sort()->values()->all())->toBe(sortedIds($added))
        ->and($draft->deliveries()->where(fn ($query) => $query->whereNull('created_at')->orWhereNull('updated_at'))->exists())->toBeFalse();
});
