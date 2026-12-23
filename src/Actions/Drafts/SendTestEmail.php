<?php

namespace CSeidl\EmailComposer\Actions\Drafts;

use CSeidl\EmailComposer\Contracts\EmailSenderInterface;
use CSeidl\EmailComposer\Exceptions\EmailComposerException;
use CSeidl\EmailComposer\Exceptions\InvalidTestAddresses;
use CSeidl\EmailComposer\Exceptions\TestEmailNotSent;
use CSeidl\EmailComposer\Models\EmailDraft;
use CSeidl\EmailComposer\Models\Recipient;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Sends the draft to the given addresses, outside its audience and its
 * delivery records.
 *
 * @final
 */
class SendTestEmail
{
    public const MAX_EMAILS = 10;

    /** @internal */
    public function __construct(protected EmailSenderInterface $sender) {}

    /**
     * @param  array<int, string>  $emails
     *
     * @throws InvalidTestAddresses when the addresses fail validation
     * @throws TestEmailNotSent when the sender fails; later addresses are not tried
     */
    public function __invoke(EmailDraft $draft, array $emails, string $locale): void
    {
        $validator = Validator::make(
            ['emails' => $emails],
            [
                'emails' => ['required', 'array', 'between:1,'.self::MAX_EMAILS],
                'emails.*' => ['email'],
            ],
            ['emails.*.email' => __('email-composer::drafts.notifications.invalid_email')],
            ['emails' => __('email-composer::drafts.notifications.addresses')],
        );

        if ($validator->fails()) {
            throw InvalidTestAddresses::for($validator);
        }

        foreach ($emails as $email) {
            try {
                $this->sender->send($draft, Recipient::forTestSend($email, $locale), $locale);
            } catch (EmailComposerException $e) {
                throw $e;
            } catch (Throwable $e) {
                report($e);

                throw TestEmailNotSent::for($email, $e);
            }
        }
    }
}
