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
            maxSize = 20 * 1024 * 1024,
            maxFiles = 5,
            responseFields = document.getElementById('response-fields'),
            consentBlock = document.getElementById('consent-block'),
            phoneBlock = document.getElementById('phone-block'),
            radios = document.querySelectorAll('.radio-group input[type="radio"]');

    let addedBlock = null;

    // Функція для налаштування обробників радіокнопок
    function setupRadioHandlers() {
        radios.forEach(radio => {
            radio.addEventListener('change', handleRadioChange);
        });
    }

    // Функція обробки зміни радіокнопок
    function handleRadioChange() {
        responseFields.innerHTML = '';
        const radio = this;
        if (radio.checked) {
            if (eLetter.classList.contains('active')) {
                if (radio.value === 'phone') {
                    const phoneClone = phoneBlock.cloneNode(true);
                    phoneClone.classList.remove('hide');
                    responseFields.appendChild(phoneClone);
                } else {
                    const consentClone = consentBlock.cloneNode(true);
                    consentClone.classList.remove('hide');
                    const checkbox = consentClone.querySelector('input[type="checkbox"]');
                    checkbox.id = `consent-${radio.value}`;
                    checkbox.name = `consent-${radio.value}`;
                    responseFields.appendChild(consentClone);
                }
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
                            <div class="consent-group">
                                <input type="checkbox" id="response-consent-email" name="response-consent-email" required />
                                <label class="transparency consent-label" for="response-consent-email">
                                    Реєструючи звернення, даю згоду на обробку персональних даних
                                </label>
                            </div>
                        `;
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
                            <div class="consent-group">
                                <input type="checkbox" id="response-consent-mail" name="response-consent-mail" required />
                                <label class="transparency consent-label" for="response-consent-mail">
                                    Реєструючи звернення, даю згоду на обробку персональних даних
                                </label>
                            </div>
                        `;
                        break;
                    case 'phone':
                        const phoneClone = phoneBlock.cloneNode(true);
                        phoneClone.classList.remove('hide');
                        info.appendChild(phoneClone);
                        break;
                }
                responseFields.appendChild(info);
            }
            responseFields.classList.remove('hide');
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
    }

    // Функція обробки кліку на електронне звернення
    function handleElectronicClick() {
        letter.classList.remove('active');
        eLetter.classList.add('active');
        form.classList.remove('hide');
        writtenSection.classList.add('hide');
        responseFields.innerHTML = '';
        radios.forEach(radio => radio.checked = false);

        if (addedBlock) {
            addedBlock.remove();
            addedBlock = null;
        }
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
    }

    // Функція видалення файлу
    function removeFile(id) {
        const fileItem = document.getElementById(id);
        if (fileItem) fileItem.remove();
    }

    // Функція обробки відправки форми
    function handleFormSubmit(event) {
        event.preventDefault();
        const formData = new FormData(formElement);
        const uploadedFiles = Array.from(filesList.querySelectorAll('.appointments-form-structural__files-list-item')).map(item => ({
            name: item.querySelector('.appointments-form-structural__file-name').textContent,
            size: item.querySelector('.appointments-form-structural__file-size').textContent
        }));

        console.log('Form Data:', Object.fromEntries(formData));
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

        // Логіка для PHP
        // fetch('/submit', { method: 'POST', body: formData })
        //     .then(response => response.json())
        //     .then(data => console.log(data))
        //     .catch(error => console.error('Error:', error));
});