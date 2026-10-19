@props(['deletionMode' => false])
<form id="support-form" class="support-form" method="post" action="{{ route('support.submit') }}" novalidate>
    @csrf
    <div class="form-intro">
        <p class="eyebrow">أرسل طلبك</p>
        <h2>{{ $deletionMode ? 'طلب حذف الحساب' : 'كيف يمكننا مساعدتك؟' }}</h2>
        <p>{{ $deletionMode ? 'استخدم البريد المرتبط بحسابك. سنتحقق من ملكية الحساب قبل حذف البيانات.' : 'أضف التفاصيل الضرورية فقط، وسنرد عبر البريد الإلكتروني.' }}</p>
    </div>

    @if (session('status'))
        <div class="form-success" role="status"><x-icon name="check" size="20" />{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="form-errors" role="alert"><strong>راجع الحقول التالية:</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="form-grid">
        <label><span>الاسم الكامل</span><input name="name" type="text" autocomplete="name" maxlength="100" value="{{ old('name') }}" required @error('name') aria-invalid="true" @enderror>@error('name')<small>{{ $message }}</small>@enderror</label>
        <label><span>البريد الإلكتروني</span><input class="ltr-input" name="email" type="email" autocomplete="email" maxlength="254" value="{{ old('email') }}" required @error('email') aria-invalid="true" @enderror>@error('email')<small>{{ $message }}</small>@enderror</label>
        <label><span>نوع الطلب</span><select name="category" required @error('category') aria-invalid="true" @enderror>
            <option value="">اختر النوع</option>
            <option value="support" @selected(old('category', $deletionMode ? 'account_deletion' : '') === 'support')>دعم فني</option>
            <option value="safety" @selected(old('category') === 'safety')>بلاغ أمان أو إساءة</option>
            <option value="account_deletion" @selected(old('category', $deletionMode ? 'account_deletion' : '') === 'account_deletion')>حذف الحساب والبيانات</option>
            <option value="privacy" @selected(old('category') === 'privacy')>خصوصية وبيانات</option>
            <option value="other" @selected(old('category') === 'other')>طلب آخر</option>
        </select>@error('category')<small>{{ $message }}</small>@enderror</label>
        <label><span>الموضوع</span><input name="subject" type="text" maxlength="160" value="{{ old('subject', $deletionMode ? 'طلب حذف الحساب' : '') }}" required @error('subject') aria-invalid="true" @enderror>@error('subject')<small>{{ $message }}</small>@enderror</label>
        <label class="form-wide"><span>التفاصيل</span><textarea name="message" rows="7" maxlength="3000" required @error('message') aria-invalid="true" @enderror placeholder="اشرح ما حدث، وأضف تاريخ الرحلة أو البريد المرتبط بالحساب عند الحاجة.">{{ old('message') }}</textarea>@error('message')<small>{{ $message }}</small>@enderror</label>
    </div>
    <label class="honeypot" aria-hidden="true">اترك هذا الحقل فارغاً<input name="website" type="text" tabindex="-1" autocomplete="off"></label>
    <div class="form-footer"><button class="button button-primary" type="submit"><x-icon name="mail" size="19" /> إرسال الطلب</button><p>لا ترسل كلمة المرور أو رموز التحقق أو بيانات مالية.</p></div>
</form>
