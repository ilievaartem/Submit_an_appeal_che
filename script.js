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
          submitBtn = document.querySelector('.submit-btn');

    let addedBlock = null;

    // Функція оновлення атрибуту required
    function updateRequiredAttributes() {
        const allRequiredInputs = formElement.querySelectorAll('[required]');
        allRequiredInputs.forEach(input => {
            if (input.closest('.hide') || !input.offsetParent) {
                input.removeAttribute('required');
            }
        });

        if (!form.classList.contains('hide')) {
            document.querySelectorAll('#choice, #name, #email, #area, #locality, #street, #postal, #text, #consent').forEach(item => {
                item.setAttribute('required', '');
            });
        }
        if (!writtenSection.classList.contains('hide')) {
            const fileInput = document.getElementById('fileInput');
            if (fileInput && fileInput.offsetParent) {
                fileInput.setAttribute('required', '');
            }
        }
        const contactMethod = document.querySelector('input[name="response-method"]:checked');
        if (contactMethod) {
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
        }
    }

    // Функція перевірки валідації форми
    function checkFormValidity() {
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

        if (!writtenSection.classList.contains('hide') && filesList.children.length === 0) {
            console.log('No files uploaded');
            isValid = false;
        }

        console.log('Form is valid:', isValid);
        submitBtn.disabled = !isValid;
    }
    
    // Функція для налаштування обробників радіокнопок
    function setupRadioHandlers() {
        radios.forEach(radio => {
            radio.addEventListener('change', handleRadioChange);
        });
    }

    // Функція обробки зміни радіокнопок
    function handleRadioChange() {
        const radio = this;
        if (radio.checked) {
            if (eLetter.classList.contains('active')) {
                if (radio.value === 'phone') {
                    phoneBlock.classList.remove('hide');
                } else {
                    phoneBlock.classList.add('hide');
                }
                responseFields.innerHTML = ''; // Не додаємо зайвих полів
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
                                    <input type="email" id="response-email" name="response-email" required />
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
                                    <input type="text" id="response-area" name="response-area" required />
                                </div>
                                <div class="form-group">
                                    <div class="form-text">
                                        <span class="appointments-form-structural__symbol">*</span>
                                        <label class="transparency">Населений пункт</label>
                                    </div>
                                    <input type="text" id="response-locality" name="response-locality" required />
                                </div>
                                <div class="form-group">
                                    <div class="form-text">
                                        <span class="appointments-form-structural__symbol">*</span>
                                        <label class="transparency">Вулиця та будинок</label>
                                    </div>
                                    <input type="text" id="response-street" name="response-street" required />
                                </div>
                                <div class="form-group">
                                    <div class="form-text">
                                        <span class="appointments-form-structural__symbol">*</span>
                                        <label class="transparency">Індекс</label>
                                    </div>
                                    <input type="number" id="response-postal" name="response-postal" required />
                                </div>
                            </div>
                        `;
                        phoneBlock.classList.add('hide');
                        break;
                    case 'phone':
                        phoneBlock.classList.remove('hide');
                        break;
                }
                responseFields.innerHTML = '';
                if (info.innerHTML) responseFields.appendChild(info);
            }
            responseFields.classList.remove('hide');
            updateRequiredAttributes();
            checkFormValidity();
        }
    }

    // Функція обробки кліку на письмове звернення
    function handleWrittenClick() {
        letter.classList.add('active');
        eLetter.classList.remove('active');
        form.classList.add('hide');
        writtenSection.classList.remove('hide');
        responseFields.innerHTML = '';
        radios.forEach(radio => radio.checked = false);
        phoneBlock.classList.add('hide');
        consentBlock.classList.remove('hide');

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

    // Функція обробки кліку на електронне звернення
    function handleElectronicClick() {
        letter.classList.remove('active');
        eLetter.classList.add('active');
        form.classList.remove('hide');
        writtenSection.classList.add('hide');
        responseFields.innerHTML = '';
        radios.forEach(radio => radio.checked = false);
        phoneBlock.classList.add('hide');
        consentBlock.classList.remove('hide');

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
                <img width="15" height="19" class="appointments-form-structural__files-icon" src="file_success.svg" alt="" loading="lazy">
                <span class="appointments-form-structural__file-name">${file.name}</span> 
                <span class="appointments-form-structural__file-size">(${file.type.split('/')[1] || 'unknown'}, ${(file.size / 1024).toFixed(2)} Кб)</span>
                <img width="12" height="12" class="appointments-form-structural__files-cross-icon" src="cross.svg" alt="Видалити файл" loading="lazy" onclick="removeFile('${fileId}')">
            `;
            filesList.appendChild(fileItem);
        });

        fileInput.value = '';
        updateRequiredAttributes();
        checkFormValidity();
    }

    // Функція видалення файлу
    function removeFile(id) {
        const fileItem = document.getElementById(id);
        if (fileItem) fileItem.remove();
        updateRequiredAttributes();
        checkFormValidity();
    }

    // Функція обробки відправки форми
    function handleFormSubmit(event) {
        event.preventDefault();
        const formData = new FormData(formElement);
        const uploadedFiles = Array.from(filesList.querySelectorAll('.appointments-form-structural__files-list-item')).map(item => ({
            name: item.querySelector('.appointments-form-structural__file-name').textContent,
            size: item.querySelector('.appointments-form-structural__file-size').textContent
        }));

        // Фільтруємо FormData, залишаючи лише актуальні поля
        const filteredData = {};
        const contactMethod = document.querySelector('input[name="response-method"]:checked')?.value;
        for (let [key, value] of formData.entries()) {
            if (key === 'response-method' || 
                (contactMethod === 'email' && key === 'email') ||
                (contactMethod === 'mail' && ['area', 'locality', 'street', 'postal'].includes(key)) ||
                (contactMethod === 'phone' && key === 'response-phone') ||
                key === 'consent') {
                filteredData[key] = value;
            }
        }

        console.log('Form Data:', filteredData);
        console.log('Uploaded Files:', uploadedFiles);
    }

    // Функція обробки кліку на мітку файлів
    function handleFileLabelClick(event) {
        if (event.target === fileInputLabel.querySelector('.appointments-form-structural__input-view')) {
            fileInput.click();
        }
    }

    // Ініціалізація
    const fileInputLabel = fileInput.closest('label');
    letter.addEventListener('click', handleWrittenClick);
    eLetter.addEventListener('click', handleElectronicClick);
    setupRadioHandlers();
    fileInputLabel.addEventListener('click', handleFileLabelClick);
    fileInput.addEventListener('change', handleFileUpload);
    formElement.addEventListener('submit', handleFormSubmit);
    window.removeFile = removeFile;
    updateRequiredAttributes();
    checkFormValidity();
});

    // Логіка для PHP (тимчасово закоментована)
    // fetch('/submit', { method: 'POST', body: formData })
    //     .then(response => response.json())
    //     .then(data => console.log(data))
    //     .catch(error => console.error('Error:', error));
