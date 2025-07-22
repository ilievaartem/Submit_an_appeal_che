 "use strict";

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
          phoneInput = document.getElementById('response-phone');

    let addedBlock = null;
    let uploadedFiles = [];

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

    // Функція для оновлення reauired атрибутів
    function updateRequiredAttributes() {
        const allRequiredInputs = formElement.querySelectorAll('[required]');
        allRequiredInputs.forEach(input => {
            if (input.closest('.hide') || !input.offsetParent) {
                input.removeAttribute('required');
            }
        });

        if (eLetter.classList.contains('active')) {
            document.querySelectorAll('#choice, #name, #email, #area, #locality, #street, #postal, #text, #consent').forEach(item => {
                item.setAttribute('required', '');
            });
            fileInput.removeAttribute('required');
        } else if (letter.classList.contains('active')) {
            document.querySelectorAll('#choice, #name, #email, #area, #locality, #street, #postal, #text, #consent').forEach(item => {
                item.removeAttribute('required');
            });
            if (fileInput.offsetParent) {
                fileInput.setAttribute('required', '');
            }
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
                        document.getElementById('email')?.removeAttribute('required');
                        document.getElementById('response-phone')?.removeAttribute('required');
                        break;
                    case 'phone':
                        document.getElementById('response-phone').setAttribute('required', '');
                        document.getElementById('email')?.removeAttribute('required');
                        ['area', 'locality', 'street', 'postal'].forEach(id => document.getElementById(id)?.removeAttribute('required'));
                        break;
                }
            } else if (letter.classList.contains('active')) {
                switch (contactMethod.value) {
                    case 'email':
                        responseFields.querySelector('#response-email')?.setAttribute('required', '');
                        document.getElementById('response-phone')?.removeAttribute('required');
                        break;
                    case 'mail':
                        responseFields.querySelectorAll('#response-area, #response-locality, #response-street, #response-postal').forEach(input => input.setAttribute('required', ''));
                        document.getElementById('response-phone')?.removeAttribute('required');
                        break;
                    case 'phone':
                        document.getElementById('response-phone')?.setAttribute('required', '');
                        responseFields.querySelectorAll('input').forEach(input => input.removeAttribute('required'));
                        break;
                }
            }
        }
    }

    // Функція валідатор для кнопки Дія.Підпис
    function checkFormValidity() {
        if (!eLetter.classList.contains('active')) {
            signBtn.disabled = true;
            return;
        }

        let isValid = true;
        console.clear();

        const requiredFields = formElement.querySelectorAll('[required]:not([type="radio"])');
        requiredFields.forEach(field => {
            if (!field.value || field.value.trim() === '' || (field.type === 'checkbox' && !field.checked)) {
                console.log('Invalid field', field.id || field.name);
                isValid = false;
            }
        });

        const contactMethod = document.querySelector('input[name="response-method"]:checked');
        if (!contactMethod) {
            console.log('No contact method selected');
            isValid = false;
        }

        if (contactMethod && contactMethod.value === 'phone') {
            if (!updatePhoneValidation()) {
                console.log('Invalid phone number format');
                isValid = false;
            }
        }

        console.log('Form is valid:', isValid);
        signBtn.disabled = !isValid;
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
            if (eLetter.classList.contains('active')) {
                if (radio.value === 'phone') {
                    phoneBlock.classList.remove('hide');
                } else {
                    phoneBlock.classList.add('hide');
                }
                responseFields.innerHTML = '';
            } else if (letter.classList.contains('active')) {
                let info = document.createElement('div');
                switch (radio.value) {
                    case 'email':
                        info.innerHTML = `
                            <div class="form-grid">
                                <div class="form-group">
                                    <div class="form-text">
                                        <span class="appointments-form-structural__symbol">*</span>
                                        <label class="transparency">Email</label>
                                    </div>
                                    <input type="email" id="response-email" name="response-email" />
                                </div>
                            </div>
                        `;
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
            checkFormValidity();

            responseFields.querySelectorAll('input').forEach(field => {
                field.addEventListener('input', checkFormValidity);
                field.addEventListener('change', checkFormValidity);
            });
        }
    }

    // Функція перемикач кнопок на стані
    function toggleButtons() {
        if (eLetter.classList.contains('active')) {
            signBtn.classList.remove('hide');
            submitBtn.classList.add('hide');
            checkFormValidity();
        } else {
            signBtn.classList.add('hide');
            submitBtn.classList.remove('hide');
            signBtn.disabled = true;
        }
    }

    // Функція обробки вибору письмового звернення
    function handleWrittenClick() {
        letter.classList.add('active');
        eLetter.classList.remove('active');
        form.classList.add('hide');
        writtenSection.classList.remove('hide');
        responseFields.innerHTML = '';
        radios.forEach(radio => radio.checked = false);
        phoneBlock.classList.add('hide');
        consentBlock.classList.remove('hide');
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
                        Надішліть звернення на нашу адресу для листування: Чернівецька обласна державна адміністрація, вулиця Грушевського, 1, м. Чернівці, Чернівецька область, 58000
                    </li>
                </ol>
                <p>Або ви можете надіслати своє звернення заповнивши форму нижче</p>
            </div>
        `;
        section.appendChild(addedBlock);
        updateRequiredAttributes();
        checkFormValidity();
    }

    // Функція обробки вибору електронного звернення
    function handleElectronicClick() {
        letter.classList.remove('active');
        eLetter.classList.add('active');
        form.classList.remove('hide');
        writtenSection.classList.add('hide');
        responseFields.innerHTML = '';
        radios.forEach(radio => radio.checked = false);
        phoneBlock.classList.add('hide');
        consentBlock.classList.remove('hide');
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
        checkFormValidity();
    }

    // Функція видалення файлів
    function removeFile(id) {
        const fileItem = document.getElementById(id);
        if (fileItem) {
            const fileName = fileItem.querySelector('.appointments-form-structural__file-name').textContent;
            uploadedFiles = uploadedFiles.filter(file => file.name !== fileName);
            fileItem.remove();
        }
        updateRequiredAttributes();
        checkFormValidity();
    }

    // Функція для обробки відправки форми
    function handleFormSubmit(event) {
        event.preventDefault();
        const formData = new FormData();
        const isWrittenMode = letter.classList.contains('active');
        const contactMethod = document.querySelector('input[name="response-method"]:checked')?.value;

        if (isWrittenMode) {
            uploadedFiles.forEach((file, index) => {
                formData.append(`files[${index}]`, file);
            });
            if (contactMethod) {
                formData.append('response-method', contactMethod);
            }
            if (consentCheckbox.checked) {
                formData.append('consent', 'on');
            }
            responseFields.querySelectorAll('input').forEach(input => {
                if (input.value.trim()) {
                    formData.append(input.name, input.value);
                }
            });
            if (contactMethod === 'phone' && phoneInput.value.trim()) {
                formData.append('response-phone', formatPhoneNumber(phoneInput.value));
            }
            formElement.querySelectorAll('input:not([type="radio"]), select, textarea').forEach(input => {
                if (input.value.trim() && !input.closest('.hide') && !['response-phone'].includes(input.id)) {
                    formData.append(input.name, input.value);
                }
            });
        } else {
            formElement.querySelectorAll('input:not([type="radio"]), select, textarea').forEach(input => {
                if (input.value.trim() && !input.closest('.hide') && !['response-phone'].includes(input.id)) {
                    formData.append(input.name, input.value);
                }
            });
            if (contactMethod) {
                formData.append('response-method', contactMethod);
            }
            if (consentCheckbox.checked) {
                formData.append('consent', 'on');
            }
            if (contactMethod === 'phone' && phoneInput.value.trim()) {
                formData.append('response-phone', formatPhoneNumber(phoneInput.value));
            }
        }

        const filteredData = {};
        for (let [key, value] of formData.entries()) {
            filteredData[key] = value;
        }

        console.log('Form Data:', filteredData);
        if (isWrittenMode) {
            console.log('Uploaded Files:', uploadedFiles.map(file => ({
                name: file.name,
                size: `${(file.size / 1024).toFixed(2)} Кб`
            })));
        }

        if (!isWrittenMode) {
            console.log('Initiating Дія.Підпис authentication...');
            // Placeholder for Дія.Підпис logic
            // alert('Звернення відправлено через Дія.Підпис!');
        } else {
            console.log('Відправлення authentication...');

            // alert('Звернення успішно відправлено!');
        }

        formElement.reset();
        filesList.innerHTML = '';
        uploadedFiles = [];
        responseFields.innerHTML = '';
        phoneBlock.classList.add('hide');
        updateRequiredAttributes();
        checkFormValidity();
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
    consentCheckbox.addEventListener('change', checkFormValidity);
    phoneInput.addEventListener('input', () => {
        updatePhoneValidation();
        checkFormValidity();
    });
    window.removeFile = removeFile;

    // Додаваня слухачів подій до всіх статичних полів форми
    formElement.querySelectorAll('input:not([type="radio"]), select, textarea').forEach(field => {
        if (field !== phoneInput) {
            field.addEventListener('input', checkFormValidity);
            field.addEventListener('change', checkFormValidity);
        }
    });

    // Початкове налаштування
    updateRequiredAttributes();
    checkFormValidity();
    toggleButtons();
});