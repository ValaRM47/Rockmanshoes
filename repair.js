/* ============================================================================
   Repair form (repair.html): conditional fields, validation, and submission
   to the "Rockman Repairs" WordPress plugin, which stores the order under
   the تعمیرات menu in the dashboard and returns its unique 6-digit code.
   ========================================================================== */
(function () {
    const form = document.getElementById('repairForm');
    if (!form) return;

    const MODELS = window.ROCKMAN_REPAIR_MODELS || {};
    const OTHER = 'دیگر';
    const MAX_WORDS = 200;

    const $ = function (id) { return document.getElementById(id); };
    const brand = $('rfBrand');
    const brandOtherWrap = $('rfBrandOtherWrap');
    const brandOther = $('rfBrandOther');
    const modelWrap = $('rfModelWrap');
    const model = $('rfModel');
    const modelOtherWrap = $('rfModelOtherWrap');
    const modelOther = $('rfModelOther');
    const issues = $('rfIssues');
    const issuesCount = $('rfIssuesCount');
    const phone = $('rfPhone');
    const addressWrap = $('rfAddressWrap');
    const address = $('rfAddress');
    const submitBtn = $('rfSubmit');
    const formError = $('rfFormError');
    const formView = $('repairFormView');
    const successView = $('repairSuccessView');
    const codeEl = $('repairCode');

    /* ---------- helpers ---------- */
    const FA_DIGITS = '۰۱۲۳۴۵۶۷۸۹';
    const AR_DIGITS = '٠١٢٣٤٥٦٧٨٩';
    function toLatinDigits(s) {
        return String(s).replace(/[۰-۹٠-٩]/g, function (d) {
            const i = FA_DIGITS.indexOf(d);
            return String(i >= 0 ? i : AR_DIGITS.indexOf(d));
        });
    }
    function toFaDigits(s) {
        return String(s).replace(/\d/g, function (d) { return FA_DIGITS[d]; });
    }
    function countWords(s) {
        const t = s.trim();
        return t ? t.split(/\s+/).length : 0;
    }
    function normalizePhone(s) {
        let p = toLatinDigits(s).replace(/[\s\-().]/g, '');
        if (p.indexOf('+98') === 0) p = '0' + p.slice(3);
        else if (p.indexOf('0098') === 0) p = '0' + p.slice(4);
        else if (/^98\d{10}$/.test(p)) p = '0' + p.slice(2);
        return p;
    }
    function show(wrap, on, input) {
        wrap.hidden = !on;
        if (input) {
            input.required = on;
            if (!on) { input.value = ''; clearError(input.name); }
        }
    }
    function option(value, text, opts) {
        const o = document.createElement('option');
        o.value = value;
        o.textContent = text || value;
        if (opts && opts.placeholder) { o.disabled = true; o.selected = true; }
        return o;
    }

    /* ---------- conditional fields ---------- */
    brand.addEventListener('change', function () {
        const b = brand.value;
        clearError('brand');
        show(brandOtherWrap, b === OTHER, brandOther);

        const list = MODELS[b] || [];
        model.innerHTML = '';
        clearError('model');
        if (b === OTHER || list.length === 0) {
            // No list for this brand: ask for the model as free text.
            model.disabled = true;
            model.required = false;
            modelWrap.hidden = true;
            show(modelOtherWrap, true, modelOther);
        } else {
            modelWrap.hidden = false;
            model.disabled = false;
            model.required = true;
            model.appendChild(option('', 'انتخاب کنید', { placeholder: true }));
            list.forEach(function (m) { model.appendChild(option(m)); });
            model.appendChild(option(OTHER));
            show(modelOtherWrap, false, modelOther);
        }
    });

    model.addEventListener('change', function () {
        clearError('model');
        show(modelOtherWrap, model.value === OTHER, modelOther);
    });

    form.querySelectorAll('input[name="delivery"]').forEach(function (r) {
        r.addEventListener('change', function () {
            clearError('delivery');
            show(addressWrap, form.elements.delivery.value === 'آدرس من', address);
        });
    });

    function updateCount() {
        const n = countWords(issues.value);
        issuesCount.textContent = toFaDigits(n) + ' / ' + toFaDigits(MAX_WORDS) + ' کلمه';
        issuesCount.classList.toggle('rf__count--over', n > MAX_WORDS);
    }
    issues.addEventListener('input', updateCount);

    // Clear a field's error as soon as the user edits it.
    form.addEventListener('input', function (e) {
        if (e.target.name) clearError(e.target.name);
    });

    /* ---------- validation ---------- */
    function errorEl(name) { return form.querySelector('[data-error-for="' + name + '"]'); }
    function setError(name, msg) {
        const el = errorEl(name);
        if (!el) return;
        el.textContent = msg;
        const field = el.closest('.rf__field');
        if (field) field.classList.add('rf__field--invalid');
    }
    function clearError(name) {
        const el = errorEl(name);
        if (!el) return;
        el.textContent = '';
        const field = el.closest('.rf__field');
        if (field) field.classList.remove('rf__field--invalid');
    }

    function validate() {
        const errors = {};
        const v = function (el) { return el.value.trim(); };

        if (v(form.elements.name).length < 3) errors.name = 'لطفا نام و نام خانوادگی خود را وارد کنید.';
        if (!brand.value) errors.brand = 'لطفا برند کفش را انتخاب کنید.';
        if (brand.value === OTHER && !v(brandOther)) errors.brand_other = 'لطفا مارک کفش خود را بنویسید.';
        if (brand.value) {
            if (!modelWrap.hidden && !model.value) errors.model = 'لطفا مدل کفش را انتخاب کنید.';
            if (!modelOtherWrap.hidden && !v(modelOther)) errors.model_other = 'لطفا مدل کفش خود را بنویسید.';
        }

        const words = countWords(issues.value);
        if (!words) errors.issues = 'لطفا مشکلات کفش را توضیح دهید.';
        else if (words > MAX_WORDS) errors.issues = 'توضیحات حداکثر می‌تواند ' + toFaDigits(MAX_WORDS) + ' کلمه باشد.';

        if (!/^0\d{10}$/.test(normalizePhone(phone.value))) errors.phone = 'لطفا شماره تماس معتبر (۱۱ رقمی، مانند ۰۹۱۲۳۴۵۶۷۸۹) وارد کنید.';

        const delivery = form.elements.delivery.value;
        if (!delivery) errors.delivery = 'لطفا محل تحویل را انتخاب کنید.';
        if (delivery === 'آدرس من' && v(address).length < 10) errors.address = 'لطفا آدرس کامل خود را بنویسید.';

        Object.keys(errors).forEach(function (k) { setError(k, errors[k]); });
        return errors;
    }

    /* ---------- submit ---------- */
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        formError.textContent = '';

        const errors = validate();
        const first = Object.keys(errors)[0];
        if (first) {
            const el = form.elements[first];
            const target = el && el.length && !el.tagName ? el[0] : el;
            if (target && target.focus) target.focus();
            return;
        }

        const payload = {
            name: form.elements.name.value.trim(),
            brand: brand.value === OTHER ? brandOther.value.trim() : brand.value,
            brand_is_other: brand.value === OTHER,
            model: (modelOtherWrap.hidden ? model.value : modelOther.value).trim(),
            issues: issues.value.trim(),
            phone: normalizePhone(phone.value),
            delivery: form.elements.delivery.value,
            address: address.value.trim(),
            website: form.elements.website.value // honeypot
        };

        submitBtn.disabled = true;
        submitBtn.textContent = 'در حال ثبت...';

        fetch(form.getAttribute('data-endpoint'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        })
            .then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (data) {
                    return { ok: res.ok, data: data };
                });
            })
            .then(function (r) {
                if (r.ok && r.data && /^\d{6}$/.test(r.data.code)) {
                    showSuccess(r.data.code);
                } else {
                    formError.textContent = (r.data && r.data.message) ||
                        'ثبت سفارش انجام نشد. لطفا دوباره تلاش کنید یا با ما تماس بگیرید.';
                }
            })
            .catch(function () {
                formError.textContent = 'ارتباط با سرور برقرار نشد. لطفا اتصال اینترنت خود را بررسی کرده و دوباره تلاش کنید.';
            })
            .then(function () {
                submitBtn.disabled = false;
                submitBtn.textContent = 'ثبت سفارش تعمیر';
            });
    });

    function showSuccess(code) {
        codeEl.textContent = toFaDigits(code);
        formView.hidden = true;
        successView.hidden = false;
        successView.focus();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // Another shoe: fresh, empty form.
    $('repairNew').addEventListener('click', function () {
        form.reset();
        brand.selectedIndex = 0;
        model.innerHTML = '';
        model.appendChild(option('', 'ابتدا برند کفش را انتخاب کنید', { placeholder: true }));
        model.disabled = true;
        modelWrap.hidden = false;
        show(brandOtherWrap, false, brandOther);
        show(modelOtherWrap, false, modelOther);
        show(addressWrap, false, address);
        updateCount();
        successView.hidden = true;
        formView.hidden = false;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
})();
