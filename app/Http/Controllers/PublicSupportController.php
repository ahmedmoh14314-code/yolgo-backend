<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SubmitPublicSupportRequest;
use App\Mail\PublicSupportMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;

final class PublicSupportController extends Controller
{
    public function __invoke(SubmitPublicSupportRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        // The message goes to the Yolgo team, so it is written in the default
        // locale — not in whatever language the visitor's browser asked for.
        $staffLocale = (string) config('app.default_locale', 'en');
        $category = match ($validated['category']) {
            'safety' => __('support.categories.safety', [], $staffLocale),
            'account_deletion' => __('support.categories.account_deletion', [], $staffLocale),
            'privacy' => __('support.categories.privacy', [], $staffLocale),
            'other' => __('support.categories.other', [], $staffLocale),
            default => __('support.categories.support', [], $staffLocale),
        };

        Mail::to(config('yolgo.support_email'))->locale($staffLocale)->send(new PublicSupportMessage(
            senderName: $validated['name'],
            senderEmail: $validated['email'],
            category: $category,
            supportSubject: $validated['subject'],
            supportMessage: $validated['message'],
        ));

        return redirect('/support#support-form')->with(
            'status',
            __('support.public_sent'),
        );
    }
}
