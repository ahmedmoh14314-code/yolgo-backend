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

        Mail::to(config('mail.from.address', 'admin@malath.app'))->send(
            new AuthenticatedContactMessage(
                senderName: "{$user->first_name} {$user->last_name}",
                senderEmail: $user->email,
                senderPhone: $user->phone,
                contactSubject: $validated['subject'],
                contactMessage: $validated['message'],
            ),
        );

        return new JsonResponse([
            'data' => ['message' => 'تم إرسال رسالتك بنجاح. سنتواصل معك قريباً.'],
        ]);
    }
}
