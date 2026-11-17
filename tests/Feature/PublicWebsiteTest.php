<?php

declare(strict_types=1);

use App\Mail\PublicSupportMessage;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;

// Development fixtures: the real website URL and support inbox are owner
// values set through the environment (YOLGO_*), so the tests inject their own.
const SITE_URL = 'https://www.yolgo.test';
const SUPPORT_EMAIL = 'support@yolgo.test';

beforeEach(function () {
    test()->withoutMiddleware(ThrottleRequests::class);
    config(['yolgo.website_url' => SITE_URL, 'yolgo.support_email' => SUPPORT_EMAIL]);
});

it('serves every public website page with its canonical URL', function (string $path, string $title) {
    $this->get($path)
        ->assertOk()
        ->assertSee($title, false)
        ->assertSee(SITE_URL.($path === '/' ? '' : $path), false);
})->with([
    'landing page' => ['/', 'Yolgo'],
    'privacy policy' => ['/privacy', 'Privacy Policy'],
    'terms of service' => ['/terms', 'Terms of Use'],
    'support' => ['/support', 'Help center'],
    'contact' => ['/contact', 'Contact us'],
]);

it('ships every static asset referenced by the public website', function (string $path) {
    $asset = public_path($path);

    expect($asset)->toBeFile()
        ->and(filesize($asset))->toBeGreaterThan(0);
})->with([
    'favicon' => 'favicon.svg',
    'web manifest' => 'site.webmanifest',
    'regular font' => 'fonts/ReadexPro-Regular.ttf',
    'medium font' => 'fonts/ReadexPro-Medium.ttf',
    'semibold font' => 'fonts/ReadexPro-SemiBold.ttf',
    'bold font' => 'fonts/ReadexPro-Bold.ttf',
    'monospace font' => 'fonts/DMMono-Medium.ttf',
    'brand mark' => 'images/brand/mark.png',
    'hero image' => 'images/site/hero-car.jpg',
    'road image' => 'images/site/road-scene.jpg',
    'map image' => 'images/site/turkey-map.svg',
]);

it('builds non-empty Vite files for every website entry point', function () {
    $manifestPath = public_path('build/manifest.json');

    expect($manifestPath)->toBeFile()
        ->and(filesize($manifestPath))->toBeGreaterThan(0);

    $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);

    foreach (['resources/css/app.css', 'resources/js/app.js'] as $entry) {
        expect($manifest)->toHaveKey($entry)
            ->and($manifest[$entry])->toHaveKey('file');

        $output = public_path('build/'.$manifest[$entry]['file']);
        expect($output)->toBeFile()
            ->and(filesize($output))->toBeGreaterThan(0);
    }
});

it('publishes legal page drafts marked for owner approval, with the support address', function () {
    // The Yolgo legal text is owner-supplied; until it is approved the pages
    // keep their structure but must not present another product's terms.
    $this->get('/privacy')
        ->assertOk()
        ->assertSee('Privacy Policy')
        ->assertSee('Pending owner approval')
        ->assertSee('Your rights and account deletion')
        ->assertSee('href="'.route('account-deletion').'"', false)
        ->assertSee(SUPPORT_EMAIL)
        ->assertDontSee('Rahal')
        ->assertDontSee('Syria');

    $this->get('/terms')
        ->assertOk()
        ->assertSee('Terms of Use')
        ->assertSee('Pending owner approval')
        ->assertSee('Driver responsibilities')
        ->assertSee(SUPPORT_EMAIL)
        ->assertDontSee('Rahal')
        ->assertDontSee('Syrian Arab Republic');
});

it('provides a stable account deletion URL', function () {
    $this->get('/account-deletion')
        ->assertOk()
        ->assertSee('Account deletion request')
        ->assertSee('name="category"', false)
        ->assertSee('value="account_deletion" selected', false);
});

it('submits a public support request without requiring an account', function () {
    Mail::fake();

    $this->post('/support', [
        'name' => 'سارة أحمد',
        'email' => 'sara@example.com',
        'category' => 'account_deletion',
        'subject' => 'طلب حذف الحساب',
        'message' => 'أرغب بحذف حسابي والبيانات المرتبطة به.',
        'website' => '',
    ])->assertRedirect('/support#support-form')
        ->assertSessionHas('status');

    Mail::assertSent(PublicSupportMessage::class, function (PublicSupportMessage $mail) {
        return $mail->senderEmail === 'sara@example.com'
            && $mail->category === 'Account and data deletion';
    });
});

it('rejects invalid and automated public support submissions', function () {
    Mail::fake();

    $this->from('/support')->post('/support', [
        'name' => '',
        'email' => 'not-an-email',
        'category' => 'unknown',
        'subject' => '',
        'message' => '',
        'website' => 'https://spam.example',
    ])->assertRedirect('/support')
        ->assertSessionHasErrors(['name', 'email', 'category', 'subject', 'message', 'website']);

    Mail::assertNothingSent();
});

it('keeps API validation responses in the JSON error envelope', function () {
    $this->postJson('/v1/auth/login', [])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_error');
});

it('presents Turkey on the landing page, not the inherited Syria content', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('/images/site/turkey-map.svg', false)
        ->assertSee('Istanbul')
        ->assertDontSee('Syria')
        ->assertDontSee('Damascus');

    $this->withHeader('Accept-Language', 'tr')->get('/')
        ->assertOk()
        ->assertSee('İstanbul')
        ->assertSee('81 iliyle Türkiye haritası')
        ->assertDontSee('Suriye');
});

it('renders a branded HTML error page for unknown website routes', function () {
    $this->get('/page-that-does-not-exist')
        ->assertNotFound()
        ->assertSee('This road does not exist')
        ->assertHeader('content-type', 'text/html; charset=UTF-8');
});
