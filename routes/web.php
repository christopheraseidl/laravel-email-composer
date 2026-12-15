<?php

use CSeidl\EmailComposer\Http\Controllers\ReviewController;
use CSeidl\EmailComposer\Http\Controllers\UnsubscribeController;
use CSeidl\EmailComposer\Http\Controllers\ViewInBrowserController;
use CSeidl\EmailComposer\Http\Middleware\AddPublicPageHeaders;
use CSeidl\EmailComposer\Http\Middleware\EnsureDraftUnderReview;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'signed', AddPublicPageHeaders::class])->group(function () {
    Route::get('email-composer/review/{draft}', [ReviewController::class, 'show'])
        ->middleware(EnsureDraftUnderReview::class)
        ->name('email-composer.review.show');
    Route::post('email-composer/review/{draft}', [ReviewController::class, 'store'])
        ->middleware(['throttle:10,1', EnsureDraftUnderReview::class])
        ->name('email-composer.review.store');
    Route::get('email-composer/view/{draft}/{locale}', [ViewInBrowserController::class, 'show'])
        ->name('email-composer.view-in-browser');
    Route::get('email-composer/unsubscribe/{recipient}', [UnsubscribeController::class, 'show'])
        ->withTrashed()
        ->name('email-composer.unsubscribe.show');
    Route::post('email-composer/unsubscribe/{recipient}', [UnsubscribeController::class, 'store'])
        ->withTrashed()
        // Laravel 12 has only ValidateCsrfToken, which 13 deprecates.
        ->withoutMiddleware([PreventRequestForgery::class, ValidateCsrfToken::class])
        ->name('email-composer.unsubscribe.store');
});
