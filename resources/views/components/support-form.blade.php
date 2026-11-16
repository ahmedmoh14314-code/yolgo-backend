@props(['deletionMode' => false])
<form id="support-form" class="support-form" method="post" action="{{ route('support.submit') }}" novalidate>
    @csrf
    <div class="form-intro">
        <p class="eyebrow">{{ __('site.support.form.eyebrow') }}</p>
        <h2>{{ $deletionMode ? __('site.support.form.heading_deletion') : __('site.support.form.heading') }}</h2>
        <p>{{ $deletionMode ? __('site.support.form.intro_deletion') : __('site.support.form.intro') }}</p>
    </div>

    @if (session('status'))
        <div class="form-success" role="status"><x-icon name="check" size="20" />{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="form-errors" role="alert"><strong>{{ __('site.support.form.errors_heading') }}</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="form-grid">
        <label><span>{{ __('site.support.form.name') }}</span><input name="name" type="text" autocomplete="name" maxlength="100" value="{{ old('name') }}" required @error('name') aria-invalid="true" @enderror>@error('name')<small>{{ $message }}</small>@enderror</label>
        <label><span>{{ __('site.support.form.email') }}</span><input class="ltr-input" name="email" type="email" autocomplete="email" maxlength="254" value="{{ old('email') }}" required @error('email') aria-invalid="true" @enderror>@error('email')<small>{{ $message }}</small>@enderror</label>
        <label><span>{{ __('site.support.form.category') }}</span><select name="category" required @error('category') aria-invalid="true" @enderror>
            <option value="">{{ __('site.support.form.choose_category') }}</option>
            <option value="support" @selected(old('category', $deletionMode ? 'account_deletion' : '') === 'support')>{{ __('support.categories.support') }}</option>
            <option value="safety" @selected(old('category') === 'safety')>{{ __('support.categories.safety') }}</option>
            <option value="account_deletion" @selected(old('category', $deletionMode ? 'account_deletion' : '') === 'account_deletion')>{{ __('support.categories.account_deletion') }}</option>
            <option value="privacy" @selected(old('category') === 'privacy')>{{ __('support.categories.privacy') }}</option>
            <option value="other" @selected(old('category') === 'other')>{{ __('support.categories.other') }}</option>
        </select>@error('category')<small>{{ $message }}</small>@enderror</label>
        <label><span>{{ __('site.support.form.subject') }}</span><input name="subject" type="text" maxlength="160" value="{{ old('subject', $deletionMode ? __('site.support.form.deletion_subject') : '') }}" required @error('subject') aria-invalid="true" @enderror>@error('subject')<small>{{ $message }}</small>@enderror</label>
        <label class="form-wide"><span>{{ __('site.support.form.details') }}</span><textarea name="message" rows="7" maxlength="3000" required @error('message') aria-invalid="true" @enderror placeholder="{{ __('site.support.form.details_placeholder') }}">{{ old('message') }}</textarea>@error('message')<small>{{ $message }}</small>@enderror</label>
    </div>
    <label class="honeypot" aria-hidden="true">{{ __('site.support.form.honeypot') }}<input name="website" type="text" tabindex="-1" autocomplete="off"></label>
    <div class="form-footer"><button class="button button-primary" type="submit"><x-icon name="mail" size="19" /> {{ __('site.support.form.submit') }}</button><p>{{ __('site.support.form.footer_note') }}</p></div>
</form>
