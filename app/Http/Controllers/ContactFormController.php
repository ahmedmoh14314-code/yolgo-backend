<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SubmitContactRequest;
use App\Mail\AuthenticatedContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Mail;

final class ContactFormController extends Controller
{
    public function submit(SubmitContactRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $request->user();

        // Addressed to the Yolgo team: written in the default locale, not the
        // sender's request language.
        Mail::to(config('mail.from.address'))->locale((string) config('app.default_locale', 'en'))->send(
            new AuthenticatedContactMessage(
                senderName: "{$user->first_name} {$user->last_name}",
                senderEmail: $user->email,
                senderPhone: $user->phone,
                contactSubject: $validated['subject'],
                contactMessage: $validated['message'],
            ),
        );

        return new JsonResponse([
            'data' => ['message' => __('support.contact_sent')],
        ]);
    }
}
