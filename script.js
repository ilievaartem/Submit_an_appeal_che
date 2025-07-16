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
          maxFiles = 5;

    let addedBlock = null;

    //Показ письмового звернення
    letter.addEventListener('click', () => {
        letter.classList.add('active');
        eLetter.classList.remove('active');
        form.classList.add('hide');
        writtenSection.classList.remove('hide');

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

        document.querySelectorAll('.radio-group input[type="radio"]').forEach(radio => {
            radio.addEventListener('change', function() {
                if (this.checked) {
                    let info = "";

                    switch(this.value) {
                        case 'email':
                            info = `
                                <div class="form-group">
                                    <div class="form-text">
                                        <span class="appointments-form-structural__symbol">*</span><label class="transparency">Email</label>
                                    </div>
                                    <input type="email" id="email" name="email" required />
                                </div>
                                <div class="form-group">
                                    <div class="form-text">
                                        <label class="transparency" for="street">Реєструючи звернення, даю згоду на обробку і використання персональних даних згідно з законодавством України</label>
                                    </div>
                                    <input type="checkbox" id="checkbox" name="checkbox" required aria-required="true" />
                                </div>
                            `;
                            break
                        case 'mail':
                            info = `
                                <div class="form-grid">
                                    <div class="form-group">
                                        <div class="form-text">
                                            <span class="appointments-form-structural__symbol">*</span><label class="transparency"for="area">Район</label></div>
                                        <input type="text" id="area" name="area" required aria-required="true" />
                                    </div>

                                    <div class="form-group">
                                        <div class="form-text">
                                            <span class="appointments-form-structural__symbol">*</span><label class="transparency" for="locality">Населений пункт</label>
                                        </div>
                                        <input type="text" id="locality" name="locality" required aria-required="true" />
                                    </div>

                                    <div class="form-group">
                                        <div class="form-text">
                                            <span class="appointments-form-structural__symbol">*</span><label class="transparency" for="street">Вулиця та будинок</label>
                                        </div>
                                        <input type="text" id="street" name="street" required aria-required="true" />
                                    </div>

                                    <div class="form-group">
                                        <div class="form-text">
                                            <span class="appointments-form-structural__symbol">*</span><label class="transparency" for="postal">Індекс</label>
                                        </div>
                                        <input type="number" id="postal" name="postal" required aria-required="true" />
                                    </div>

                                    <div class="form-group">
                                        <div class="form-text">
                                            <label class="transparency" for="street">Реєструючи звернення, даю згоду на обробку і використання персональних даних згідно з законодавством України</label>
                                        </div>
                                        <input type="checkbox" id="checkbox" name="checkbox" required aria-required="true" />
                                    </div>
                                </div>
                            `;
                            break
                        case 'phone':
                            info = `
                                <div class="form-grid">
                                    <div class="form-group">
                                        <div class="form-text">
                                            <span class="appointments-form-structural__symbol">*</span><label class="transparency" for="tel">Телефон</label>
                                        </div>
                                        <input type="tel" id="tel" name="tel" required aria-required="true" placeholder="+38 (000) 000-00-00" />
                                    </div>

                                    <div class="form-group">
                                        <div class="form-text">
                                            <label class="transparency" for="text">На цей номер ми повідомимо вам про готовність вашого звернення і куди звернутися щоб його забрати.</label>
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <div class="form-text">
                                            <label class="transparency" for="street">Реєструючи звернення, даю згоду на обробку і використання персональних даних згідно з законодавством України</label>
                                        </div>
                                        <input type="checkbox" id="checkbox" name="checkbox" required aria-required="true" />
                                    </div>
                                </div>
                            `;
                            break
                    }
                    
                    document.createElement('div').innerHTML = info;
                }
            });
        });

    });

    //Показ електронного звернення
    eLetter.addEventListener('click', () => {
        letter.classList.remove('active');
        eLetter.classList.add('active');
        form.classList.remove('hide');
        writtenSection.classList.add('hide');

        if (addedBlock) {
            addedBlock.remove();
            addedBlock = null;
        }

         document.querySelectorAll('.radio-group input[type="radio"]').forEach(radio => {
            radio.addEventListener('change', function() {
                if (this.checked) {
                    let info = "";
                    
                    if (this.value == 'email' || this.value == 'mail') {
                        info = `
                            <div class="form-group">
                                    <div class="form-text">
                                        <label class="transparency" for="street">Реєструючи звернення, даю згоду на обробку і використання персональних даних згідно з законодавством України</label>
                                    </div>
                                <input type="checkbox" id="checkbox" name="checkbox" required aria-required="true" />
                            </div>
                        `
                    } else {
                        info = `
                            <div class="form-grid">
                                <div class="form-group">
                                    <div class="form-text">
                                        <span class="appointments-form-structural__symbol">*</span><label class="transparency" for="tel">Телефон</label>
                                    </div>
                                    <input type="tel" id="tel" name="tel" required aria-required="true" placeholder="+38 (000) 000-00-00" />
                                </div>

                                <div class="form-group">
                                    <div class="form-text">
                                        <label class="transparency" for="text">На цей номер ми повідомимо вам про готовність вашого звернення і куди звернутися щоб його забрати.</label>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <div class="form-text">
                                        <label class="transparency" for="street">Реєструючи звернення, даю згоду на обробку і використання персональних даних згідно з законодавством України</label>
                                    </div>
                                    <input type="checkbox" id="checkbox" name="checkbox" required aria-required="true" />
                                </div>
                            </div>
                        `
                    }
                }

                document.createElement('div').innerHTML = info
            });
        });
    });

    // Обробка вибору файлів
    fileInput.addEventListener('change', (event) => {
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
    });

    window.removeFile = (id) => {
        const fileItem = document.getElementById(id);
        if (fileItem) fileItem.remove();
    };

    formElement.addEventListener('submit', (event) => {
        event.preventDefault();
        const formData = new FormData(formElement);
        const uploadedFiles = Array.from(filesList.querySelectorAll('.appointments-form-structural__files-list-item')).map(item => ({
            name: item.querySelector('.appointments-form-structural__file-name').textContent,
            size: item.querySelector('.appointments-form-structural__file-size').textContent
        }));

        console.log('Form Data:', Object.fromEntries(formData));
        console.log('Uploaded Files:', uploadedFiles);

        // Логіка для PHP
        // fetch('/submit', { method: 'POST', body: formData })
        //     .then(response => response.json())
        //     .then(data => console.log(data))
        //     .catch(error => console.error('Error:', error));
    });

});