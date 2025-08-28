"use strict";

// Функція для виведення повідомлення про успішну відправку форми
function onFormSuccess(data) {
    console.log('Form submission successful', data);
    const statusElement = document.getElementById('status');
    const tokenArea = document.getElementById('tokenArea');
    const formElement = document.querySelector('form');
    const filesList = document.querySelector('.appointments-form-structural__files-list');
    const responseFields = document.getElementById('response-fields');
    const phoneBlock = document.getElementById('phone-block');
    const eLetter = document.querySelector('[data-electronically]');
    const captcha = document.querySelector('.g-recaptcha');

    if (!data || data.success === false) {
        if (statusElement) {
            statusElement.classList.remove('hide');
            statusElement.innerHTML = `<p style='margin: 1rem 1rem; color: red;'>Помилка: ${data && data.error ? data.error : 'Невідома помилка'}</p>`;
        }
        if (tokenArea) tokenArea.classList.add('hide');
        return;
    }

    // if (data.status === 'done' || data.status === 'error' || data.status === 'refuse' || data.status === 'expired' || data.status === 'not_found')
    if (data.status === 'done') {
        if (statusElement) {
            statusElement.classList.remove('hide');
            statusElement.innerHTML = "<p style='margin: 1rem 1rem; color: green;'>Все успішно пройшло!</p>";
        }
        if (tokenArea) tokenArea.classList.add('hide');
        try {
            window.formLocked = true;
            if (typeof window.setAppealButtonsDisabled === 'function') {
                window.setAppealButtonsDisabled(true);
            } else {
                const signBtn = document.getElementById('sign-btn');
                const submitBtn = document.getElementById('submit-btn');
                if (signBtn) { signBtn.disabled = true; signBtn.style.pointerEvents = 'none'; signBtn.setAttribute('aria-disabled','true'); }
                if (submitBtn) { submitBtn.disabled = true; submitBtn.style.pointerEvents = 'none'; submitBtn.setAttribute('aria-disabled','true'); }
            }
        } catch(e) {
            console.error('Error locking form:', e);
        }
        resetForm();
        setTimeout(() => {
            if (statusElement) statusElement.classList.add('hide');
        }, 5000);
        return;
    } else if (data.requestId) {
        if (statusElement) {
            statusElement.classList.add('hide');
            statusElement.innerHTML = '';
        }
        const isSmallViewport = window.matchMedia('(max-width: 600px)').matches;
        if (isSmallViewport && data.deeplink) {
            try {
                window.location.href = data.deeplink;
            } catch (e) {
                console.error('Error redirecting to Diia app:', e);
            }
            if (tokenArea) {
                tokenArea.innerHTML = `
                    ${statusElement.classList.add('hide')}
                    <div style='margin: 1rem 1rem;'>Відкриваємо застосунок Дія для підпису… Якщо не відкривається, натисніть кнопку нижче.</div>
                    <div style='margin: 1rem 1rem;'>
                        <button type="button" id="openDiiaBtn" class="sign-btn">Відкрити Дія</button>
                    </div>
                `;
                tokenArea.classList.remove('hide');
                const btn = document.getElementById('openDiiaBtn');
                if (btn) btn.addEventListener('click', () => { window.location.href = data.deeplink; });
            }
        } else if (data['#tokenArea'] && tokenArea) {
            tokenArea.innerHTML = data['#tokenArea'];
            tokenArea.classList.remove('hide');
            if (statusElement) {
                statusElement.classList.add('hide');
                statusElement.innerHTML = '';
            }
            try {
                if (typeof scrollToTokenArea === 'function') {
                    scrollToTokenArea(tokenArea);
                    const qrImg = tokenArea.querySelector('img');
                    if (qrImg) {
                        qrImg.addEventListener('load', () => scrollToTokenArea(tokenArea), { once: true });
                    }
                    setTimeout(() => scrollToTokenArea(tokenArea), 200);
                    setTimeout(() => scrollToTokenArea(tokenArea), 700);
                } else {
                    tokenArea.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            } catch (e) { 
                console.error(e);
            }
        }
        const requestId = data.requestId;
        let pollCount = 0;
        const maxPolls = 36; 
        const pollInterval = setInterval(() => {
            pollCount++;
            oc.ajax('onCheckSignStatus', {
                data: { request_id: requestId },
                success: function(response) {
                    console.log('onCheckSignStatus response:', response);
        if (response.success && response.status === 'done') {
                        clearInterval(pollInterval);
                        if (statusElement) {
            statusElement.classList.remove('hide');
            statusElement.innerHTML = "<p style='margin: 1rem 1rem; color: green;'>Все успішно пройшло!</p>";
            console.debug('Showing success message on poll for request', requestId, response);
                        }
                        if (tokenArea) tokenArea.classList.add('hide');
                        try {
                            window.formLocked = true;
                            if (typeof window.setAppealButtonsDisabled === 'function') {
                                window.setAppealButtonsDisabled(true);
                            }
                        } catch(_) {}
                        resetForm();
                        setTimeout(() => {
                            if (statusElement) statusElement.classList.add('hide');
                        }, 5000);      
                    } else if (response.status === 'error' || response.status === 'refuse' || pollCount >= maxPolls) {
                        clearInterval(pollInterval);
                        if (statusElement) {
                            statusElement.classList.remove('hide');
                            statusElement.innerHTML = `<p style='margin: 1rem 1rem; color: red;'>Помилка: ${response.message || 'Час очікування вичерпано'}</p>`;
                        }
                        if (tokenArea) tokenArea.classList.add('hide');
                    }
                },
                error: function(error) {
                    console.error('Polling error:', error);
                    clearInterval(pollInterval);
                    if (statusElement) statusElement.innerHTML = "<p style='margin: 1rem 1rem; color: red;'>Помилка при перевірці статусу</p>";
                    if (tokenArea) tokenArea.classList.add('hide');
                }
            });
        }, 5000);

        const timerArea = document.getElementById('timerArea');
        const expiredArea = document.getElementById('expiredArea');
        if (timerArea && expiredArea) {
            let remaining = 180;
            const formatTime = (sec) => {
                const m = String(Math.floor(sec / 60)).padStart(2, '0');
                const s = String(sec % 60).padStart(2, '0');
                return `${m}:${s}`;
            };
            timerArea.textContent = 'Залишилось часу: ' + formatTime(remaining);
            const countdown = setInterval(() => {
                remaining--;
                if (remaining <= 0) {
                    clearInterval(countdown);
                    clearInterval(pollInterval);
                    timerArea.style.display = 'none';
                    expiredArea.style.display = 'block';
                    if (statusElement) statusElement.innerHTML = "<p style='margin: 1rem 1rem; color: red;'>Час дії запиту минув. Згенеруйте QR повторно.</p>";
                    return;
                }
                timerArea.textContent = 'Залишилось часу: ' + formatTime(remaining);
            }, 1000);
        }
        return;
    } else if (data.success) {
        if (statusElement) {
            statusElement.classList.remove('hide');
            statusElement.innerHTML = "<p style='margin: 1rem 1rem; color: green;'>Все успішно пройшло!</p>";
        }
        resetForm();
        setTimeout(() => {
            if (statusElement) statusElement.classList.add('hide');
        }, 5000);
        return;
    }

    // Функція для очищення форми
    function resetForm() {
        setTimeout(() => {
            if (filesList) filesList.innerHTML = '';
            if (formElement) formElement.reset();
            if (responseFields) responseFields.innerHTML = '';
            if (phoneBlock) phoneBlock.classList.add('hide');
            if (captcha) captcha.classList.add('hide');
            if (typeof updateRequiredAttributes === 'function') {
                updateRequiredAttributes();
            }
            if (eLetter && eLetter.classList.contains('active')) {
                if (typeof checkFormValidity === 'function') checkFormValidity();
            } else {
                if (typeof validateWrittenForm === 'function') validateWrittenForm();
            }
            if (window.grecaptcha && grecaptcha.reset) {
                try { grecaptcha.reset(); } catch (e) {}
            }
        }, 5000); 
    }
}

window.addEventListener('DOMContentLoaded', () => {
    const letter = document.querySelector('[data-written]'),
        eLetter = document.querySelector('[data-electronically]'),
        form = document.querySelector('.form-data'),
        section = document.querySelector('.added-block'),
        writtenSection = document.querySelector('.written-section'),
        fileInput = document.getElementById('fileInput'),
        filesList = document.querySelector('.appointments-form-structural__files-list'),
        formElement = document.querySelector('form'),
        choiceSelect = document.getElementById('choice'),
        maxSize = 20 * 1024 * 1024,
        maxFiles = 5,
        responseFields = document.getElementById('response-fields'),
        consentBlock = document.getElementById('consent-block'),
        phoneBlock = document.getElementById('phone-block'),
        radios = document.querySelectorAll('.radio-group input[type="radio"]'),
        signBtn = document.getElementById('sign-btn'),
        submitBtn = document.getElementById('submit-btn'),
        consentCheckbox = document.getElementById('consent'),
        phoneInput = document.getElementById('response-phone'),
        emailInput = document.getElementById('email'),
        writtenEmailInput = document.getElementById('written-email'),
        captcha = document.querySelector('.g-recaptcha'),
        QRCode = document.querySelector('#tokenArea');

    let addedBlock = null;
    let uploadedFiles = [];

    // Функція для прокрутки до області токена
    function scrollToTokenArea(el) {
        if (!el) return;
        try {
            el.classList.remove('hide');
            const headerOffset = 150; 
            const rect = el.getBoundingClientRect();
            const top = window.scrollY + rect.top - headerOffset;
            window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
        } catch (e) {
            try { 
                el.scrollIntoView({ behavior: 'smooth', block: 'center' }); 
            } catch(e) {
                console.error('Не вдалося прокрутити до області токена:', e);
            }
        }
    }

    window.setAppealButtonsDisabled = function(disabled) {
        const sign = document.getElementById('sign-btn');
        const submit = document.getElementById('submit-btn');
        [sign, submit].forEach(btn => {
            if (!btn) return;
            btn.disabled = !!disabled;
            btn.setAttribute('aria-disabled', disabled ? 'true' : 'false');
            btn.style.pointerEvents = disabled ? 'none' : '';
            btn.style.opacity = disabled ? '0.6' : '';
        });
    }

    if (QRCode) {
        const qrObserver = new MutationObserver((mutations, obs) => {
            if (!QRCode.classList.contains('hide') && QRCode.innerHTML.trim() !== '') {
                scrollToTokenArea(QRCode);
                const qrImg = QRCode.querySelector('img');
                if (qrImg) {
                    qrImg.addEventListener('load', () => scrollToTokenArea(QRCode), { once: true });
                }
                setTimeout(() => scrollToTokenArea(QRCode), 200);
                setTimeout(() => scrollToTokenArea(QRCode), 700);
                obs.disconnect();
            }
        });
        qrObserver.observe(QRCode, { childList: true, subtree: true });
    }

    ['input', 'change'].forEach(evt => {
        formElement.addEventListener(evt, () => {
            if (window.formLocked) {
                window.formLocked = false;
                window.setAppealButtonsDisabled(false);
                if (eLetter.classList.contains('active')) {
                    checkFormValidity();
                } else {
                    validateWrittenForm();
                }
            }
        }, { capture: true });
    });

    // Ініціалізація reCAPTCHA
    if (window.grecaptcha) {
        grecaptcha.ready(() => {
            validateWrittenForm();
        });
    }

    // Функція для валідації формату номера телефону
    function validatePhoneNumber(phoneValue) {
        const cleanedPhone = phoneValue.replace(/\D/g, '');
        return (cleanedPhone.length === 12 && cleanedPhone.startsWith('380')) ||
            (cleanedPhone.length === 10 && cleanedPhone.startsWith('0'));
    }

    // Функція для оновлення формату номера телефону
    function formatPhoneNumber(phoneValue) {
        const cleanedPhone = phoneValue.replace(/\D/g, '');
        if (cleanedPhone.length === 10 && cleanedPhone.startsWith('0')) {
            return `+38${cleanedPhone}`;
        } else if (cleanedPhone.length === 12 && cleanedPhone.startsWith('380')) {
            return `+${cleanedPhone}`;
        }
        return phoneValue;
    }

    // Функція для оновлення перевірки номера телефону
    function updatePhoneValidation() {
        const contactMethod = document.querySelector('input[name="response-method"]:checked');
        const errorElement = phoneInput.nextElementSibling;
        if (contactMethod && contactMethod.value === 'phone' && phoneInput.value.trim() !== '') {
            const isValidPhone = validatePhoneNumber(phoneInput.value);
            if (!isValidPhone) {
                if (!errorElement || !errorElement.classList.contains('error-message')) {
                    const errorMessage = document.createElement('div');
                    errorMessage.className = 'error-message appointments-form-structural__field-validation-error';
                    errorMessage.textContent = 'Будь ласка, введіть коректний номер телефону у форматі +380XXXXXXXXX або 0XXXXXXXXX';
                    phoneInput.parentNode.insertBefore(errorMessage, phoneInput.nextSibling);
                }
            } else {
                if (errorElement && errorElement.classList.contains('error-message')) {
                    errorElement.remove();
                }
                phoneInput.value = formatPhoneNumber(phoneInput.value);
            }
            return isValidPhone;
        } else {
            if (errorElement && errorElement.classList.contains('error-message')) {
                errorElement.remove();
            }
            return true;
        }
    }

    // Функція для оновлення required атрибутів
    function updateRequiredAttributes() {
        const allRequiredInputs = formElement.querySelectorAll('[required]');
        allRequiredInputs.forEach(input => {
            input.removeAttribute('required');
        });

        if (eLetter.classList.contains('active')) {
            document.querySelectorAll('#choice, #name, #area, #locality, #street, #postal, #text, #consent').forEach(item => {
                item.setAttribute('required', '');
            });
            document.getElementById('written-email')?.removeAttribute('required');
        } else if (letter.classList.contains('active')) {
            document.querySelectorAll('#choice, #written-email, #consent').forEach(item => {
                item.setAttribute('required', '');
            });
            document.getElementById('email')?.removeAttribute('required');
        }

        const contactMethod = document.querySelector('input[name="response-method"]:checked');
        if (contactMethod) {
            responseFields.querySelectorAll('input').forEach(input => input.removeAttribute('required'));
            if (eLetter.classList.contains('active')) {
                switch (contactMethod.value) {
                    case 'email':
                        document.getElementById('email').setAttribute('required', '');
                        ['area', 'locality', 'street', 'postal', 'response-phone'].forEach(id => document.getElementById(id)?.removeAttribute('required'));
                        break;
                    case 'mail':
                        ['area', 'locality', 'street', 'postal'].forEach(id => document.getElementById(id)?.setAttribute('required', ''));
                        document.getElementById('email')?.removeAttribute('required'); // Email не обов’язковий
                        document.getElementById('response-phone')?.removeAttribute('required');
                        break;
                    case 'phone':
                        document.getElementById('response-phone').setAttribute('required', '');
                        document.getElementById('email').setAttribute('required', '');
                        ['area', 'locality', 'street', 'postal'].forEach(id => document.getElementById(id)?.removeAttribute('required'));
                        break;
                }
            } else if (letter.classList.contains('active')) {
                switch (contactMethod.value) {
                    case 'email':
                        document.getElementById('written-email').setAttribute('required', '');
                        document.getElementById('response-phone')?.removeAttribute('required');
                        responseFields.querySelectorAll('input').forEach(input => input.removeAttribute('required'));
                        captcha.classList.remove('hide');
                        break;
                    case 'mail':
                        responseFields.querySelectorAll('#response-area, #response-locality, #response-street, #response-postal').forEach(input => input.setAttribute('required', ''));
                        document.getElementById('response-phone')?.removeAttribute('required');
                        captcha.classList.remove('hide');
                        break;
                    case 'phone':
                        document.getElementById('response-phone').setAttribute('required', '');
                        responseFields.querySelectorAll('input').forEach(input => input.removeAttribute('required'));
                        captcha.classList.remove('hide');
                        break;
                }
            }
        }
    }

    // Функція валідатор для кнопки Дія.Підпис (електронний режим)
    function checkFormValidity() {
        if (!eLetter.classList.contains('active')) {
            signBtn.disabled = true;
            return;
        }

        let isValid = true;

        const requiredFields = formElement.querySelectorAll('[required]:not([type="radio"])');
        requiredFields.forEach(field => {
            if (!field.value || field.value.trim() === '' || (field.type === 'checkbox' && !field.checked)) {
                isValid = false;
            }
        });

        const contactMethod = document.querySelector('input[name="response-method"]:checked');
        if (!contactMethod) {
            isValid = false;
        }

        if (contactMethod && contactMethod.value === 'phone') {
            if (!updatePhoneValidation()) {
                isValid = false;
            }
        }

        signBtn.disabled = !isValid;
    }

    // Функція валідатор для кнопки Відправити (письмовий режим)
    function validateWrittenForm() {
        if (!letter.classList.contains('active')) {
            submitBtn.disabled = true;
            return;
        }

        let isValid = true;

        if (uploadedFiles.length === 0) {
            isValid = false;
        }

        if (!consentCheckbox.checked) {
            isValid = false;
        }

        if (!writtenEmailInput.value.trim()) {
            isValid = false;
        }

        const contactMethod = document.querySelector('input[name="response-method"]:checked');
        if (!contactMethod) {
            isValid = false;
        }

        if (choiceSelect.value === '' || choiceSelect.value === 'Обрати отримувача') {
            isValid = false;
        }

        if (contactMethod) {
            if (contactMethod.value === 'email' && !writtenEmailInput.value.trim()) {
                isValid = false;
            } else if (contactMethod.value === 'mail') {
                const requiredFields = responseFields.querySelectorAll('#response-area, #response-locality, #response-street, #response-postal');
                requiredFields.forEach(field => {
                    if (!field.value || field.value.trim() === '') {
                        isValid = false;
                    }
                });
            } else if (contactMethod.value === 'phone') {
                if (!phoneInput.value.trim() || !updatePhoneValidation()) {
                    isValid = false;
                }
            }
        }

        const captchaResponse = grecaptcha.getResponse();
        if (!captchaResponse || captchaResponse.length === 0) {
            isValid = false;
        }

        submitBtn.disabled = !isValid;
    }

    // Функція для налаштування обробників радіокнопок
    function setupRadioHandlers() {
        radios.forEach(radio => {
            radio.addEventListener('change', handleRadioChange);
        });
    }

    // Функція обробник змін радіо кнопок
    function handleRadioChange() {
        const radio = this;
        if (radio.checked) {
            let info = document.createElement('div');
            if (eLetter.classList.contains('active')) {
                if (radio.value === 'phone') {
                    phoneBlock.classList.remove('hide');
                } else {
                    phoneBlock.classList.add('hide');
                }
                responseFields.innerHTML = '';
            } else if (letter.classList.contains('active')) {
                switch (radio.value) {
                    case 'email':
                        info.innerHTML = '';
                        phoneBlock.classList.add('hide');
                        break;
                    case 'mail':
                        info.innerHTML = `
                            <div class="form-grid">
                                <div class="form-group">
                                    <div class="form-text">
                                        <span class="appointments-form-structural__symbol">*</span>
                                        <label class="transparency">Район</label>
                                    </div>
                                    <input type="text" id="response-area" name="response-area" />
                                </div>
                                <div class="form-group">
                                    <div class="form-text">
                                        <span class="appointments-form-structural__symbol">*</span>
                                        <label class="transparency">Населений пункт</label>
                                    </div>
                                    <input type="text" id="response-locality" name="response-locality" />
                                </div>
                                <div class="form-group">
                                    <div class="form-text">
                                        <span class="appointments-form-structural__symbol">*</span>
                                        <label class="transparency">Вулиця та будинок</label>
                                    </div>
                                    <input type="text" id="response-street" name="response-street" />
                                </div>
                                <div class="form-group">
                                    <div class="form-text">
                                        <span class="appointments-form-structural__symbol">*</span>
                                        <label class="transparency">Індекс</label>
                                    </div>
                                    <input type="number" id="response-postal" name="response-postal" />
                                </div>
                            </div>
                        `;
                        phoneBlock.classList.add('hide');
                        break;
                    case 'phone':
                        phoneBlock.classList.remove('hide');
                        info.innerHTML = '';
                        break;
                }
                responseFields.innerHTML = '';
                if (info.innerHTML) responseFields.appendChild(info);
            }
            responseFields.classList.remove('hide');
            updateRequiredAttributes();
            if (eLetter.classList.contains('active')) {
                checkFormValidity();
            } else {
                validateWrittenForm();
            }

            responseFields.querySelectorAll('input').forEach(field => {
                field.addEventListener('input', () => {
                    if (eLetter.classList.contains('active')) {
                        checkFormValidity();
                    } else {
                        validateWrittenForm();
                    }
                });
                field.addEventListener('change', () => {
                    if (eLetter.classList.contains('active')) {
                        checkFormValidity();
                    } else {
                        validateWrittenForm();
                    }
                });
            });
        }
    }

    // Функція для перемикання кнопок
    function toggleButtons() {
        document.getElementById('is_electronic_input').value = eLetter.classList.contains('active') ? '1' : '0';
        if (eLetter.classList.contains('active')) {
            signBtn.style.display = 'flex';
            submitBtn.classList.add('hide');
            signBtn.disabled = false;
            checkFormValidity();
        } else {
            signBtn.style.display = 'none';
            submitBtn.classList.remove('hide');
            signBtn.disabled = true;
            validateWrittenForm();
        }
    }

    // Обробка кліку на письмове звернення
    function handleWrittenClick() {
        letter.classList.add('active');
        eLetter.classList.remove('active');
        form.classList.add('hide');
        writtenSection.classList.remove('hide');
        responseFields.innerHTML = '';
        radios.forEach(radio => radio.checked = false);
        phoneBlock.classList.add('hide');
        consentBlock.classList.remove('hide');
        QRCode.classList.add('hide');
        document.getElementById('is_electronic_input').value = eLetter.classList.contains('active') ? '1' : '0';
        document.querySelector('.email-section').classList.add('hide');
        document.querySelector('.written-section .email-section').classList.remove('hide');
        toggleButtons();

        if (addedBlock) {
            addedBlock.remove();
            addedBlock = null;
        }

        addedBlock = document.createElement('div');
        addedBlock.className = 'public-info-request-written-section__info-block';
        addedBlock.innerHTML = `
            <div class="public-info-request-written-section__info-block">
                <h2 class="appointments-form-structural__subtitle">Подати письмове звернення поштою:</h2>
                <ol>
                    <li>
                        Напишіть своє звернення із заявою, скаргою, чи пропозицією, оформлене відповідно до вимог
                        <a class="public-info-request-written-section__link citizen-appeals__link" target="_blank" href="https://zakon.rada.gov.ua/laws/show/393/96-%D0%B2%D1%80?find=1&text=%D0%BE%D0%BF%D1%80%D0%B0%D1%86%D1%8E%D0%B2%D0%B0%D0%BD%D0%BD%D1%8F#Text">
                            Закон України "Про звернення громадян"
                        </a>
                    </li>
                    <li>
                        Надішліть звернення на нашу адресу для листування: Чернівецька обласна державна адміністрація, вулиця Грушевського, 1, м. Чернівці, Чернівецька область, 58700
                    </li>
                </ol>
                <p>Або ви можете надіслати своє звернення заповнивши форму нижче</p>
            </div>
        `;
        section.appendChild(addedBlock);
        updateRequiredAttributes();
        validateWrittenForm();
    }

    // Обробка кліку на електронний лист
    function handleElectronicClick() {
        letter.classList.remove('active');
        eLetter.classList.add('active');
        form.classList.remove('hide');
        writtenSection.classList.add('hide');
        responseFields.innerHTML = '';
        radios.forEach(radio => radio.checked = false);
        phoneBlock.classList.add('hide');
        consentBlock.classList.remove('hide');
        captcha.classList.add('hide');
        QRCode.classList.remove('hide');
        document.getElementById('is_electronic_input').value = eLetter.classList.contains('active') ? '1' : '0';
        document.querySelector('.email-section').classList.remove('hide');
        document.querySelector('.written-section .email-section').classList.add('hide');
        filesList.innerHTML = '';
        uploadedFiles = [];
        toggleButtons();
        if (addedBlock) {
            addedBlock.remove();
            addedBlock = null;
        }
        updateRequiredAttributes();
        checkFormValidity();
    }

    // Функція для конвертації файлу в base64
    function fileToBase64(file) {
        return new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(reader.result);
            reader.onerror = error => reject(error);
            reader.readAsDataURL(file);
        });
    }

    // Функція обробки завантаження файлів
    function handleFileUpload(event) {
        const files = Array.from(event.target.files);
        const errorElement = document.getElementById('files-max-size-error-message');
        const currentFilesCount = filesList.children.length;

        if (currentFilesCount + files.length > maxFiles) {
            errorElement.textContent = `Максимум ${maxFiles} файлів`;
            errorElement.hidden = false;
            fileInput.value = '';
            return;
        }

        const totalSize = files.reduce((acc, file) => acc + file.size, 0);
        if (totalSize > maxSize) {
            errorElement.textContent = 'Розмір файлів перевищує 20 Мб';
            errorElement.hidden = false;
            fileInput.value = '';
            return;
        }

        errorElement.hidden = true;

        files.forEach((file, index) => {
            const fileId = `file-${Date.now()}-${index}`;
            const fileItem = document.createElement('li');
            fileItem.className = 'appointments-form-structural__files-list-item';
            fileItem.id = fileId;
            fileItem.innerHTML = `
                <img width="15" height="19" class="appointments-form-structural__files-icon" src="{{ 'assets/images/file_success.svg' | theme }}" alt="" loading="lazy">
                <span class="appointments-form-structural__file-name">${file.name}</span> 
                <span class="appointments-form-structural__file-size">(${file.type.split('/')[1] || 'unknown'}, ${(file.size / 1024).toFixed(2)} Кб)</span>
                <img width="12" height="12" class="appointments-form-structural__files-cross-icon" src="{{ 'assets/images/cross.svg' | theme }}" alt="Видалити файл" loading="lazy" onclick="removeFile('${fileId}')">
            `;
            filesList.appendChild(fileItem);
            uploadedFiles.push(file);
        });

        fileInput.value = '';
        updateRequiredAttributes();
        if (letter.classList.contains('active')) {
            validateWrittenForm();
        }
    }

    // Функція видалення файлів
    function removeFile(id) {
        const fileItem = document.getElementById(id);
        if (fileItem) {
            const fileName = fileItem.querySelector('.appointments-form-structural__file-name').textContent;
            uploadedFiles = uploadedFiles.filter(file => file.name !== fileName);
            fileItem.remove();
        }
        if (letter.classList.contains('active')) {
            validateWrittenForm();
        }
        updateRequiredAttributes();
    }

    // Функція для обробки відправки форми
    async function handleFormSubmit(event) {
        event.preventDefault();
        
        const isWrittenMode = letter.classList.contains('active');
        const contactMethod = document.querySelector('input[name="response-method"]:checked');

        const formDataObject = {
            is_electronic: !isWrittenMode,
            fields: {},
            files: []
        };

        const emailVal = eLetter.classList.contains('active') 
            ? emailInput.value 
            : writtenEmailInput.value;
        if (emailVal) {
            formDataObject.fields.email = emailVal.trim();
        }

        if (isWrittenMode) {
            for (const file of uploadedFiles) {
                try {
                    const base64Data = await fileToBase64(file);
                    formDataObject.files.push({
                        name: file.name,
                        type: file.type,
                        size: file.size,
                        data: base64Data
                    });
                } catch (error) {
                    console.error('Error converting file to base64:', error);
                    const statusEl = document.getElementById('status');
                    if (statusEl) statusEl.innerHTML = "<p style='margin: 1rem 1rem; color: red;'>Помилка при обробці файлів</p>";
                    return;
                }
            }

            if (consentCheckbox.checked) {
                formDataObject.fields.consent = 'on';
            }

            if (choiceSelect.value && choiceSelect.value !== 'Обрати отримувача') {
                formDataObject.fields.choice = choiceSelect.value;
            }

            formDataObject.fields.email = writtenEmailInput.value;

            if (contactMethod) {
                formDataObject.fields['response-method'] = contactMethod.value;
            }

            responseFields.querySelectorAll('input').forEach(input => {
                if (input.value.trim()) {
                    formDataObject.fields[input.name] = input.value;
                }
            });

            if (contactMethod && contactMethod.value === 'phone' && phoneInput.value.trim()) {
                const formattedPhone = formatPhoneNumber(phoneInput.value);
                formDataObject.fields['response-phone'] = formattedPhone;
            }

            const captchaResponse = grecaptcha.getResponse();
            if (captchaResponse) {
                formDataObject.fields['g-recaptcha-response'] = captchaResponse;
            }
        } else {
            formElement.querySelectorAll('input:not([type="radio"]), select, textarea').forEach(input => {
                if (!input.closest('.hide') && !['response-phone'].includes(input.id)) {
                    formDataObject.fields[input.name] = input.value;
                }
            });
            
            if (contactMethod) {
                formDataObject.fields['response-method'] = contactMethod.value;
            }
            
            if (consentCheckbox.checked) {
                formDataObject.fields.consent = 'on';
            }
            
            if (contactMethod && contactMethod.value === 'phone' && phoneInput.value.trim()) {
                const formattedPhone = formatPhoneNumber(phoneInput.value);
                formDataObject.fields['response-phone'] = formattedPhone;
            }
        }

        console.log('Form Submission:', formDataObject);

        try {
            const statusEl = document.getElementById('status');
            if (statusEl) {
                statusEl.classList.remove('hide');
                statusEl.innerHTML = "<p style='margin: 1rem; color: #000;'>Зачекайте, будь ласка. Обробляємо надсилання…</p>";
            }
            if (typeof window.setAppealButtonsDisabled === 'function') {
                window.setAppealButtonsDisabled(true);
            }
            window.formLocked = true;
            formElement.setAttribute('aria-busy', 'true');
        } catch(e) {
            console.error('Error locking form:', e);
        }

        oc.request(formElement, 'onHandleFormSubmit', {
            data: formDataObject,
            success: function(response) {
                console.log('Form submission successful:', response);
                try {
                    window.formLocked = false;
                    formElement.removeAttribute('aria-busy');
                    if (typeof window.setAppealButtonsDisabled === 'function') {
                        window.setAppealButtonsDisabled(false);
                    }
                } catch(_) {}
                onFormSuccess(response);
            },
            error: function(error) {
                console.error('Form submission error:', error);
                const statusEl = document.getElementById('status');
                if (statusEl) statusEl.innerHTML = "<p style='margin: 1rem 1rem; color: red;'>Помилка при відправці форми</p>";
                try {
                    window.formLocked = false;
                    formElement.removeAttribute('aria-busy');
                    if (typeof window.setAppealButtonsDisabled === 'function') {
                        window.setAppealButtonsDisabled(false);
                    }
                } catch(e) {
                    console.error('Error unlocking form:', e);
                }
            }
        });
    }

    // Функція для обробки кліку на мітці файлу
    function handleFileLabelClick(event) {
        if (event.target === fileInputLabel.querySelector('.appointments-form-structural__input-view')) {
            fileInput.click();
        }
    }

    // Ініціалізація слухачів подій
    const fileInputLabel = fileInput.closest('label');
    letter.addEventListener('click', handleWrittenClick);
    eLetter.addEventListener('click', handleElectronicClick);
    setupRadioHandlers();
    fileInputLabel.addEventListener('click', handleFileLabelClick);
    fileInput.addEventListener('change', handleFileUpload);
    formElement.addEventListener('submit', handleFormSubmit);
    consentCheckbox.addEventListener('change', () => {
        if (eLetter.classList.contains('active')) {
            checkFormValidity();
        } else {
            validateWrittenForm();
        }
    });
    phoneInput.addEventListener('input', () => {
        updatePhoneValidation();
        if (eLetter.classList.contains('active')) {
            checkFormValidity();
        } else {
            validateWrittenForm();
        }
    });
    choiceSelect.addEventListener('change', () => {
        if (letter.classList.contains('active')) {
            validateWrittenForm();
        }
    });
    writtenEmailInput.addEventListener('input', () => {
        if (letter.classList.contains('active')) {
            validateWrittenForm();
        }
    });
    emailInput.addEventListener('input', () => {
        if (eLetter.classList.contains('active')) {
            checkFormValidity();
        }
    });
    window.removeFile = removeFile;

    // Додавання слухачів подій до всіх статичних полів форми
    formElement.querySelectorAll('input:not([type="radio"]), select, textarea').forEach(field => {
        if (field !== phoneInput && field !== emailInput && field !== writtenEmailInput) {
            field.addEventListener('input', () => {
                if (eLetter.classList.contains('active')) {
                    checkFormValidity();
                } else {
                    validateWrittenForm();
                }
            });
            field.addEventListener('change', () => {
                if (eLetter.classList.contains('active')) {
                    checkFormValidity();
                } else {
                    validateWrittenForm();
                }
            });
        }
    });

    // Ініціалізація початкового стану
    updateRequiredAttributes();
    checkFormValidity();
    toggleButtons();
});