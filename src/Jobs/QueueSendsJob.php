<?php

namespace CSeidl\EmailComposer\Jobs;

use CSeidl\EmailComposer\Actions\Drafts\QueueSends;
use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Models\EmailDraft;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Runs QueueSends for a draft outside the request that sent or retried it.
 *
 * @internal
 */
class QueueSendsJob implements ShouldQueue
{
    use Queueable;

    /** The scheduled email-composer:queue-sends picks up what a failed run left. */
    public int $tries = 1;

    public function __construct(public EmailDraft $draft)
    {
        $this->onConnection(EmailComposer::config()->queueConnection())
            ->onQueue(EmailComposer::config()->queueName());
    }

    public function handle(QueueSends $queueSends): void
    {
        $queueSends($this->draft);
    }
}
