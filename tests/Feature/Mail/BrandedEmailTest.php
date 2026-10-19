<?php

declare(strict_types=1);

use App\Mail\AuthenticatedContactMessage;
use App\Mail\PasswordResetCodeMail;
use App\Mail\PublicSupportMessage;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Mime\Email;

function captureEmail(Closure $send): Email
{
    $transport = Mail::mailer('array')->getSymfonyTransport();
    expect($transport)->toBeInstanceOf(ArrayTransport::class);

    $transport->flush();
    $send();

    $sent = $transport->messages()->last();
    expect($sent)->not->toBeNull();

    $message = $sent->getOriginalMessage();
    expect($message)->toBeInstanceOf(Email::class);

    return $message;
}

function expectBrandedMultipartEmail(Email $email): void
{
    $html = $email->getHtmlBody();
    $text = $email->getTextBody();

    expect($html)
        ->toBeString()
        ->toContain('lang="ar"')
        ->toContain('dir="rtl"')
        ->toContain('رحّال')
        ->toContain('support.rehal@gmail.com')
        ->toContain('cid:')
        ->and($text)
        ->toBeString()
        ->toContain('رحّال')
        ->toContain('support.rehal@gmail.com');

    $inlineLogo = collect($email->getAttachments())->first(
        fn ($attachment) => $attachment->getFilename() === 'rahal-mark.png'
            && $attachment->getDisposition() === 'inline',
    );

    expect($inlineLogo)->not->toBeNull();
}

beforeEach(function () {
    config([
        'mail.default' => 'array',
        'mail.from.address' => 'admin@malath.app',
        'rahal.support_email' => 'support.rehal@gmail.com',
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
});

it('renders the verification notification with an Arabic branded subject and an intact signed URL', function () {
    Carbon::setTestNow('2026-07-20 12:00:00');
    $user = User::factory()->emailUnverified()->create(['email' => 'rider@example.com']);

    $expectedUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes((int) config('auth.verification.expire', 60)),
        [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ],
    );

    $email = captureEmail(fn () => $user->notify(new VerifyEmail));

    expectBrandedMultipartEmail($email);
    // Subject deliberately changed from the old English
    // 'Verify your email address' — the one non-Arabic subject left.
    expect($email->getSubject())->toBe('تأكيد البريد الإلكتروني - رحّال')
        ->and($email->getTo()[0]->getAddress())->toBe('rider@example.com')
        ->and($email->getTextBody())->toContain($expectedUrl)
        ->and(URL::hasValidSignature(request()->create($expectedUrl)))->toBeTrue()
        ->and(new VerifyEmail)->not->toBeInstanceOf(ShouldQueue::class);
});

it('identifies every mailable as رحّال with the configured address, never the Laravel defaults', function () {
    // mail.from.address is set to admin@malath.app in beforeEach — playing
    // the role of a server-configured value. The display NAME must be رحّال
    // by code regardless, and the address must follow the config (so a
    // stale server MAIL_FROM_NAME can no longer label mail as "Laravel").
    $user = User::factory()->emailUnverified()->create();

    $emails = [
        'verify' => captureEmail(fn () => $user->notify(new VerifyEmail)),
        'reset' => captureEmail(
            fn () => Mail::to('rider@example.com')->send(new PasswordResetCodeMail('123456')),
        ),
        'support' => captureEmail(fn () => Mail::to('support.rehal@gmail.com')->send(
            new PublicSupportMessage('سارة', 'sara@example.com', 'دعم', 'موضوع', 'رسالة'),
        )),
        'contact' => captureEmail(fn () => Mail::to('support.rehal@gmail.com')->send(
            new AuthenticatedContactMessage('سارة', 'sara@example.com', '+963900000000', 'موضوع', 'رسالة'),
        )),
    ];

    foreach ($emails as $email) {
        $from = $email->getFrom()[0];

        expect($from->getName())->toBe('رحّال')
            ->and($from->getAddress())->toBe('admin@malath.app')
            ->and($from->getAddress())->not->toBe('hello@example.com');
    }
});

it('ships branded fallbacks in config/mail.php, not hello@example.com / Laravel', function () {
    // Static source assertion on purpose: require-ing the config would
    // evaluate env(), which reads the developer's local .env and makes the
    // test environment-dependent. The source pins the code-level fallback a
    // server without MAIL_FROM_* would get.
    $source = file_get_contents(config_path('mail.php'));

    expect($source)
        ->toContain("env('MAIL_FROM_ADDRESS', 'support.rehal@gmail.com')")
        ->toContain("env('MAIL_FROM_NAME', 'رحّال')")
        ->not->toContain('hello@example.com');
});

it('renders the password reset code unchanged in branded HTML and plain text', function () {
    $mail = new PasswordResetCodeMail('123456');
    $email = captureEmail(fn () => Mail::to('rider@example.com')->send($mail));

    expectBrandedMultipartEmail($email);
    expect($email->getSubject())->toBe('رمز استعادة كلمة المرور - رحّال')
        ->and($email->getHtmlBody())->toContain('123456')
        ->and($email->getTextBody())->toContain('123456')
        ->and($mail)->not->toBeInstanceOf(ShouldQueue::class);
});

it('preserves public support recipient reply-to subject and content in branded multipart mail', function () {
    $mail = new PublicSupportMessage(
        senderName: 'سارة أحمد',
        senderEmail: 'sara@example.com',
        category: 'دعم فني',
        supportSubject: 'مشكلة في الرحلة',
        supportMessage: 'تفاصيل <مهمة> لطلب الدعم.',
    );

    $email = captureEmail(fn () => Mail::to(config('rahal.support_email'))->send($mail));

    expectBrandedMultipartEmail($email);
    expect($email->getSubject())->toBe('موقع رحّال | دعم فني: مشكلة في الرحلة')
        ->and($email->getTo()[0]->getAddress())->toBe('support.rehal@gmail.com')
        ->and($email->getReplyTo()[0]->getAddress())->toBe('sara@example.com')
        ->and($email->getHtmlBody())->toContain('تفاصيل &lt;مهمة&gt; لطلب الدعم.')
        ->and($email->getTextBody())->toContain('تفاصيل <مهمة> لطلب الدعم.')
        ->and($mail)->not->toBeInstanceOf(ShouldQueue::class);
});

it('preserves authenticated contact behavior while sending branded multipart mail', function () {
    $user = User::factory()->create([
        'first_name' => 'سارة',
        'last_name' => 'أحمد',
        'email' => 'sara@example.com',
        'phone' => '+963900000000',
    ]);
    Sanctum::actingAs($user);

    $email = captureEmail(fn () => $this->postJson('/v1/contact', [
        'subject' => 'استفسار عن الرحلة',
        'message' => 'أحتاج إلى مساعدة في تفاصيل الرحلة.',
    ])->assertOk());

    expectBrandedMultipartEmail($email);
    expect($email->getSubject())->toBe('اتصل بنا: استفسار عن الرحلة')
        ->and($email->getTo()[0]->getAddress())->toBe('admin@malath.app')
        ->and($email->getReplyTo())->toBe([])
        ->and($email->getHtmlBody())->toContain('سارة أحمد')
        ->toContain('sara@example.com')
        ->toContain('+963900000000')
        ->toContain('أحتاج إلى مساعدة في تفاصيل الرحلة.')
        ->and($email->getTextBody())->toContain('أحتاج إلى مساعدة في تفاصيل الرحلة.');

    expect(new AuthenticatedContactMessage(
        senderName: 'سارة أحمد',
        senderEmail: 'sara@example.com',
        senderPhone: '+963900000000',
        contactSubject: 'استفسار',
        contactMessage: 'رسالة',
    ))->not->toBeInstanceOf(ShouldQueue::class);
});
