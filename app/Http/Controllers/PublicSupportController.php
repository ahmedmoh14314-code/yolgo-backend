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
        $category = match ($validated['category']) {
            'safety' => 'بلاغ أمان أو إساءة',
            'account_deletion' => 'حذف الحساب والبيانات',
            'privacy' => 'خصوصية وبيانات',
            'other' => 'طلب آخر',
            default => 'دعم فني',
        };

        Mail::to(config('yolgo.support_email'))->send(new PublicSupportMessage(
            senderName: $validated['name'],
            senderEmail: $validated['email'],
            category: $category,
            supportSubject: $validated['subject'],
            supportMessage: $validated['message'],
        ));

        return redirect('/support#support-form')->with(
            'status',
            'وصلت رسالتك. سيراجعها فريق رحّال ويرد عبر بريدك الإلكتروني.',
        );
    }
}
