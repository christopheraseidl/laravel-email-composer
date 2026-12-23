<?php

namespace CSeidl\EmailComposer\Policies;

use CSeidl\EmailComposer\EmailComposer;
use CSeidl\EmailComposer\Models\EmailDraft;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * @internal
 */
class EmailDraftPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(Authenticatable $user): bool
    {
        return EmailComposer::userCan($user, 'view-any-draft')
            || EmailComposer::userCan($user, 'view-draft');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(Authenticatable $user, EmailDraft $draft): bool
    {
        if (EmailComposer::userCan($user, 'view-any-draft')) {
            return true;
        }

        return EmailComposer::userCan($user, 'view-draft', $draft);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(Authenticatable $user): bool
    {
        return EmailComposer::userCan($user, 'create-draft');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(Authenticatable $user, EmailDraft $draft): bool
    {
        return $draft->canBeEdited() && EmailComposer::userCan($user, 'update-draft', $draft);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(Authenticatable $user, EmailDraft $draft): bool
    {
        return $draft->canBeDeleted() && EmailComposer::userCan($user, 'delete-draft', $draft);
    }

    /**
     * Determine whether the user can delete any models.
     */
    public function deleteAny(Authenticatable $user): bool
    {
        return EmailComposer::userCan($user, 'delete-draft');
    }

    /**
     * Determine whether the user can submit the draft for review.
     */
    public function submit(Authenticatable $user, EmailDraft $draft): bool
    {
        return $draft->canBeSubmitted() && EmailComposer::userCan($user, 'submit-draft', $draft);
    }

    /**
     * Determine whether the user can approve the draft for sending.
     */
    public function approve(Authenticatable $user, EmailDraft $draft): bool
    {
        return $draft->canBeApproved() && EmailComposer::userCan($user, 'approve-draft', $draft);
    }

    /**
     * Determine whether the user can return the draft to draft.
     */
    public function returnToDraft(Authenticatable $user, EmailDraft $draft): bool
    {
        return $draft->canReturnToDraft() && EmailComposer::userCan($user, 'approve-draft', $draft);
    }

    /**
     * Determine whether the user can share the draft's review link.
     */
    public function share(Authenticatable $user, EmailDraft $draft): bool
    {
        return $draft->canBeReviewed() && EmailComposer::userCan($user, 'share-draft', $draft);
    }

    /**
     * Determine whether the user can send the draft to test addresses.
     */
    public function sendTest(Authenticatable $user, EmailDraft $draft): bool
    {
        return $draft->canBeTested() && EmailComposer::userCan($user, 'test-draft', $draft);
    }

    /**
     * Determine whether the user can send the draft.
     */
    public function send(Authenticatable $user, EmailDraft $draft): bool
    {
        return $draft->canBeSent() && EmailComposer::userCan($user, 'send-draft', $draft);
    }

    /**
     * Determine whether the user can cancel the draft's send.
     */
    public function cancel(Authenticatable $user, EmailDraft $draft): bool
    {
        return $draft->canBeCancelled() && EmailComposer::userCan($user, 'send-draft', $draft);
    }

    /**
     * Determine whether the user can send the draft's failed deliveries again.
     */
    public function retry(Authenticatable $user, EmailDraft $draft): bool
    {
        return $draft->canBeRetried() && EmailComposer::userCan($user, 'send-draft', $draft);
    }

    /**
     * Determine whether the user can send a cancelled draft to the recipients it did not reach.
     */
    public function resume(Authenticatable $user, EmailDraft $draft): bool
    {
        return $draft->canBeResumed() && EmailComposer::userCan($user, 'send-draft', $draft);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(Authenticatable $user, EmailDraft $draft): bool
    {
        return EmailComposer::userCan($user, 'restore-draft', $draft);
    }

    /**
     * Determine whether the user can restore any models.
     */
    public function restoreAny(Authenticatable $user): bool
    {
        return EmailComposer::userCan($user, 'restore-draft');
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(Authenticatable $user, EmailDraft $draft): bool
    {
        return $draft->canBeDeleted() && EmailComposer::userCan($user, 'force-delete-draft', $draft);
    }

    /**
     * Determine whether the user can permanently delete any models.
     */
    public function forceDeleteAny(Authenticatable $user): bool
    {
        return EmailComposer::userCan($user, 'force-delete-draft');
    }
}
