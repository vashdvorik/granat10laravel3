/*
 * Форма товара в кабинете продавца (добавление и правка), общая для обеих тем кабинета.
 *
 * 1. Категория: поиск по всему дереву, недавние категории, выбор по списку уровней. Предлагаются только категории
 *    последнего уровня (в другие товар не сохранится).
 * 2. Фото: уменьшаются прямо в браузере (до 1600 px) и загружаются сразу при выборе; в форме уходят только токены
 *    uploaded_images[]. Ошибка в другом поле не стирает фото, лимит 5 МБ на файл больше не мешает. Первое фото — главное.
 * 3. Характеристики: пары «название — значение», в базу уходят строкой «Название: значение» (features1–4).
 * 4. Проверка перед отправкой: ошибка показывается у поля, а не после перезагрузки страницы.
 * 5. «Заполнить с помощью ИИ» (только при добавлении): платное, пакетами за баланс.
 */
(function () {
    'use strict';

    var form = document.querySelector('form.product-create-form, form.product-edit-form');

    if (!form) {
        return;
    }

    var csrfInput = form.querySelector('input[name="_token"]');
    var csrf = csrfInput ? csrfInput.value : '';

    // Сессия живёт SESSION_LIFETIME (2 часа) без действий. Пока форма открыта, раз в 10 минут тихо продлеваем её:
    // иначе долго заполняемую карточку не сохранить — продавца выкинет из кабинета, а форма устареет.
    if (form.dataset.keepAliveUrl) {
        setInterval(function () {
            fetch(form.dataset.keepAliveUrl, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .catch(function () { /* нет сети — продлим в следующий раз */ });
        }, 10 * 60 * 1000);
    }

    function request(url, options) {
        options = options || {};
        var headers = { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        var body = options.body;

        if (options.json !== undefined) {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(options.json);
        }

        return fetch(url, {
            method: options.method || 'GET',
            headers: headers,
            body: body,
            credentials: 'same-origin'
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (data) {
                return { ok: response.ok, status: response.status, data: data || {} };
            });
        });
    }

    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function trigger(element, type) {
        if (element) {
            element.dispatchEvent(new Event(type, { bubbles: true }));
        }
    }

    function plural(count, one, few, many) {
        var n = Math.abs(count) % 100;
        var last = n % 10;

        if (n > 10 && n < 20) { return many; }
        if (last === 1) { return one; }
        if (last >= 2 && last <= 4) { return few; }

        return many;
    }

    // ===================================================================================
    // 1. Категория
    // ===================================================================================
    function initCategoryPicker(root) {
        if (!root) {
            return null;
        }

        var valueInput = root.querySelector('[data-picker-value]');
        var selectedBox = root.querySelector('[data-picker-selected]');
        var pathLabel = root.querySelector('[data-picker-path]');
        var chooser = root.querySelector('[data-picker-chooser]');
        var input = root.querySelector('[data-picker-input]');
        var results = root.querySelector('[data-picker-results]');
        var browse = root.querySelector('[data-picker-browse]');
        var levels = root.querySelector('[data-picker-levels]');
        var suggestions = root.querySelector('[data-picker-suggestions]');
        var searchTimer = null;
        var searchSeq = 0;
        var activeIndex = -1;

        function clearError() {
            root.querySelectorAll('[data-client-error]').forEach(function (node) { node.remove(); });
            if (input) { input.classList.remove('is-invalid'); }
        }

        function select(id, path) {
            valueInput.value = id;
            pathLabel.textContent = path;
            selectedBox.hidden = false;
            chooser.hidden = true;
            results.hidden = true;
            clearError();
            trigger(valueInput, 'change');
        }

        function openChooser() {
            chooser.hidden = false;
            selectedBox.hidden = !valueInput.value;
            if (input) {
                input.value = '';
                input.focus();
            }
        }

        function renderResults(items, query) {
            activeIndex = -1;

            if (!items.length) {
                results.innerHTML = '<div class="category-picker__empty">Ничего не нашлось по «' + escapeHtml(query)
                    + '». Попробуйте другое слово или выберите из списка ниже.</div>';
                results.hidden = false;

                return;
            }

            results.innerHTML = items.map(function (item, index) {
                var parent = item.path.split(' › ').slice(0, -1).join(' › ');

                return '<button type="button" class="category-picker__result" role="option" data-index="' + index + '"'
                    + ' data-id="' + item.id + '" data-path="' + escapeHtml(item.path) + '">'
                    + '<strong>' + escapeHtml(item.name) + '</strong>'
                    + (parent ? '<small>' + escapeHtml(parent) + '</small>' : '')
                    + '</button>';
            }).join('');
            results.hidden = false;
        }

        function search(query) {
            var seq = ++searchSeq;

            request(root.dataset.searchUrl + '?q=' + encodeURIComponent(query)).then(function (response) {
                if (seq !== searchSeq) {
                    return;
                }

                renderResults(Array.isArray(response.data) ? response.data : [], query);
            }).catch(function () {
                results.hidden = true;
            });
        }

        function highlight(index) {
            var buttons = results.querySelectorAll('.category-picker__result');

            if (!buttons.length) {
                return;
            }

            activeIndex = (index + buttons.length) % buttons.length;
            buttons.forEach(function (button, i) { button.classList.toggle('is-active', i === activeIndex); });
            buttons[activeIndex].scrollIntoView({ block: 'nearest' });
        }

        if (input) {
            input.addEventListener('input', function () {
                var query = input.value.trim();
                clearTimeout(searchTimer);

                if (query.length < 2) {
                    results.hidden = true;

                    return;
                }

                searchTimer = setTimeout(function () { search(query); }, 220);
            });

            input.addEventListener('keydown', function (event) {
                if (results.hidden) {
                    return;
                }

                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    highlight(activeIndex + 1);
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    highlight(activeIndex - 1);
                } else if (event.key === 'Enter') {
                    // Enter в поле поиска не должен отправлять форму
                    event.preventDefault();
                    var buttons = results.querySelectorAll('.category-picker__result');
                    var chosen = buttons[activeIndex >= 0 ? activeIndex : 0];
                    if (chosen) {
                        select(chosen.dataset.id, chosen.dataset.path);
                    }
                } else if (event.key === 'Escape') {
                    results.hidden = true;
                }
            });
        }

        results.addEventListener('click', function (event) {
            var button = event.target.closest('.category-picker__result');
            if (button) {
                select(button.dataset.id, button.dataset.path);
            }
        });

        root.addEventListener('click', function (event) {
            var chip = event.target.closest('[data-picker-pick]');
            if (chip) {
                select(chip.dataset.id, chip.dataset.path);
            }

            if (event.target.closest('[data-picker-change]')) {
                openChooser();
            }
        });

        document.addEventListener('click', function (event) {
            if (!root.contains(event.target)) {
                results.hidden = true;
            }
        });

        // Выбор по списку: уровни подгружаются по одному, как раньше, но выбрать можно только последний уровень
        function loadLevel(parentId, depth) {
            var url = root.dataset.childrenUrl + (parentId ? '?parent_id=' + parentId : '');

            request(url).then(function (response) {
                var items = Array.isArray(response.data) ? response.data : [];

                if (!items.length) {
                    return;
                }

                var selectEl = document.createElement('select');
                selectEl.className = 'form-control mb-2';
                selectEl.dataset.level = depth;
                selectEl.innerHTML = '<option value="">' + (depth === 0 ? 'Выберите раздел' : 'Выберите подкатегорию') + '</option>'
                    + items.map(function (item) {
                        return '<option value="' + item.id + '" data-children="' + (item.has_children ? 1 : 0) + '">'
                            + escapeHtml(item.name) + (item.has_children ? ' ›' : '') + '</option>';
                    }).join('');
                levels.appendChild(selectEl);
            });
        }

        if (browse && levels) {
            browse.addEventListener('toggle', function () {
                if (browse.open && !levels.children.length) {
                    loadLevel(null, 0);
                }
            });

            levels.addEventListener('change', function (event) {
                var selectEl = event.target;
                var depth = parseInt(selectEl.dataset.level, 10);

                Array.prototype.slice.call(levels.querySelectorAll('select')).forEach(function (other) {
                    if (parseInt(other.dataset.level, 10) > depth) {
                        other.remove();
                    }
                });

                var option = selectEl.options[selectEl.selectedIndex];

                if (!selectEl.value) {
                    return;
                }

                if (option.dataset.children === '1') {
                    loadLevel(selectEl.value, depth + 1);

                    return;
                }

                var path = Array.prototype.slice.call(levels.querySelectorAll('select')).map(function (level) {
                    return level.options[level.selectedIndex].textContent.replace(/\s›$/, '');
                }).join(' › ');

                select(selectEl.value, path);
                browse.open = false;
            });
        }

        return {
            root: root,
            value: function () { return valueInput.value; },
            label: function () { return pathLabel.textContent; },
            select: select,
            clear: function () {
                valueInput.value = '';
                pathLabel.textContent = '';
                selectedBox.hidden = true;
                chooser.hidden = false;
                trigger(valueInput, 'change');
            },
            showSuggestions: function (items) {
                if (!suggestions) {
                    return;
                }

                if (!items || !items.length) {
                    suggestions.hidden = true;
                    suggestions.innerHTML = '';

                    return;
                }

                suggestions.innerHTML = '<span class="category-picker__recent-label">Другие варианты:</span>'
                    + items.map(function (item) {
                        return '<button type="button" class="category-picker__chip" data-picker-pick data-id="' + item.id
                            + '" data-path="' + escapeHtml(item.path) + '" title="' + escapeHtml(item.path) + '">'
                            + escapeHtml(item.name) + '</button>';
                    }).join('');
                suggestions.hidden = false;
            },
            markInvalid: function (message) {
                clearError();
                var note = document.createElement('div');
                note.className = 'invalid-feedback d-block';
                note.setAttribute('data-client-error', '');
                note.textContent = message;
                root.appendChild(note);
                if (!chooser.hidden && input) { input.classList.add('is-invalid'); }
            }
        };
    }

    // ===================================================================================
    // 2. Фото
    // ===================================================================================
    function compressImage(file) {
        var maxSide = 1600;

        function draw(source, width, height) {
            var scale = Math.min(1, maxSide / Math.max(width, height));
            var canvas = document.createElement('canvas');
            canvas.width = Math.max(1, Math.round(width * scale));
            canvas.height = Math.max(1, Math.round(height * scale));
            var context = canvas.getContext('2d');
            context.fillStyle = '#fff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.drawImage(source, 0, 0, canvas.width, canvas.height);

            return new Promise(function (resolve, reject) {
                canvas.toBlob(function (blob) {
                    blob ? resolve(blob) : reject(new Error('toBlob'));
                }, 'image/jpeg', 0.85);
            });
        }

        if (window.createImageBitmap) {
            return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bitmap) {
                return draw(bitmap, bitmap.width, bitmap.height);
            });
        }

        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var image = new Image();
            image.onload = function () {
                URL.revokeObjectURL(url);
                draw(image, image.naturalWidth, image.naturalHeight).then(resolve, reject);
            };
            image.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error('decode'));
            };
            image.src = url;
        });
    }

    function initPhotoUploader(root) {
        if (!root) {
            return null;
        }

        var grid = root.querySelector('[data-photo-grid]');
        var addTile = grid.querySelector('.product-photos__add');
        var fileInput = root.querySelector('[data-photo-input]');
        var cameraInput = root.querySelector('[data-photo-camera]');
        var hint = root.querySelector('[data-photo-hint]');
        var max = parseInt(root.dataset.max || '5', 10);
        var items = [];
        var seq = 0;
        var defaultHint = hint ? hint.textContent : '';

        function existingCount() {
            // на странице правки уже сохранённые фото лежат отдельным блоком; их можно удалять без перезагрузки
            return document.querySelectorAll('.existing-images .upload-product-media[data-image-id]').length;
        }

        function freeSlots() {
            return Math.max(0, max - existingCount() - items.length);
        }

        function showHint(text, isError) {
            if (!hint) {
                return;
            }

            hint.textContent = text || defaultHint;
            hint.classList.toggle('is-error', !!isError);
        }

        function changed() {
            render();
            root.dispatchEvent(new CustomEvent('photos:change', { bubbles: true }));
        }

        function render() {
            var withoutExisting = existingCount() === 0;

            grid.querySelectorAll('[data-photo]').forEach(function (tile) { tile.remove(); });

            items.forEach(function (item, index) {
                var tile = document.createElement('div');
                tile.className = 'product-photo is-' + item.status;
                tile.setAttribute('data-photo', item.id);

                var main = withoutExisting && index === 0;
                var html = '<img src="' + escapeHtml(item.preview) + '" alt="">';

                if (main) {
                    html += '<span class="product-photo__badge">Главное</span>';
                }

                if (item.status === 'uploading') {
                    html += '<span class="product-photo__state"><i class="uil uil-spinner-alt"></i> Загрузка…</span>';
                } else if (item.status === 'error') {
                    html += '<span class="product-photo__state product-photo__state--error">Не загрузилось'
                        + '<button type="button" data-photo-retry>Повторить</button></span>';
                }

                html += '<div class="product-photo__tools">';
                if (index > 0) {
                    html += '<button type="button" data-photo-main title="Сделать главным" aria-label="Сделать главным"><i class="uil uil-star"></i></button>';
                    html += '<button type="button" data-photo-left title="Левее" aria-label="Переместить левее"><i class="uil uil-angle-left"></i></button>';
                }
                if (index < items.length - 1) {
                    html += '<button type="button" data-photo-right title="Правее" aria-label="Переместить правее"><i class="uil uil-angle-right"></i></button>';
                }
                html += '<button type="button" data-photo-remove title="Убрать фото" aria-label="Убрать фото"><i class="uil uil-trash-alt"></i></button>';
                html += '</div>';

                if (item.status === 'done' && item.token) {
                    html += '<input type="hidden" name="uploaded_images[]" value="' + escapeHtml(item.token) + '">';
                }

                tile.innerHTML = html;
                grid.insertBefore(tile, addTile);
            });

            addTile.hidden = freeSlots() === 0;
            root.querySelectorAll('[data-photo-pick], [data-photo-camera-button]').forEach(function (button) {
                button.disabled = freeSlots() === 0;
            });
            document.querySelectorAll('[data-photo-count]').forEach(function (counter) {
                counter.textContent = (existingCount() + items.length) + '/' + max;
            });
        }

        function upload(item) {
            item.status = 'uploading';
            changed();

            var prepared = item.blob ? Promise.resolve(item.blob) : compressImage(item.file).catch(function () { return item.file; });

            prepared.then(function (blob) {
                item.blob = blob;
                if (blob !== item.file) {
                    var preview = URL.createObjectURL(blob);
                    if (item.preview && item.preview.indexOf('blob:') === 0) { URL.revokeObjectURL(item.preview); }
                    item.preview = preview;
                }

                var data = new FormData();
                data.append('image', blob, (item.file && item.file.name ? item.file.name.replace(/\.[^.]+$/, '') : 'photo') + '.jpg');

                return request(root.dataset.uploadUrl, { method: 'POST', body: data });
            }).then(function (response) {
                if (!response.ok || !response.data.token) {
                    item.status = 'error';
                    showHint(response.data.message || (response.data.errors && Object.values(response.data.errors)[0][0])
                        || 'Фото не загрузилось. Нажмите «Повторить» или выберите другое.', true);
                } else {
                    item.status = 'done';
                    item.token = response.data.token;
                    showHint('');
                }
                changed();
            }).catch(function () {
                item.status = 'error';
                showHint('Нет связи с сайтом. Нажмите «Повторить», когда интернет появится.', true);
                changed();
            });
        }

        function addFiles(fileList) {
            var files = Array.prototype.filter.call(fileList || [], function (file) {
                return /^image\//.test(file.type) || /\.(jpe?g|png|webp|heic|heif)$/i.test(file.name || '');
            });

            if (!files.length) {
                showHint('Это не фото. Выберите снимки в формате JPG, PNG или WebP.', true);

                return;
            }

            var slots = freeSlots();

            if (slots === 0) {
                showHint('Уже 5 фото — это максимум. Уберите лишнее, чтобы добавить новое.', true);

                return;
            }

            if (files.length > slots) {
                showHint('Добавлено ' + slots + ' ' + plural(slots, 'фото', 'фото', 'фото') + ' из ' + files.length + ': больше 5 нельзя.', true);
                files = files.slice(0, slots);
            }

            files.forEach(function (file) {
                var item = { id: 'p' + (++seq), file: file, blob: null, token: null, status: 'uploading', preview: URL.createObjectURL(file) };
                items.push(item);
                upload(item);
            });
        }

        function findItem(node) {
            var tile = node.closest('[data-photo]');

            return tile ? items.findIndex(function (item) { return item.id === tile.getAttribute('data-photo'); }) : -1;
        }

        grid.addEventListener('click', function (event) {
            var index = findItem(event.target);

            if (index < 0) {
                return;
            }

            if (event.target.closest('[data-photo-remove]')) {
                items.splice(index, 1);
                showHint('');
            } else if (event.target.closest('[data-photo-main]')) {
                items.unshift(items.splice(index, 1)[0]);
            } else if (event.target.closest('[data-photo-left]') && index > 0) {
                items.splice(index - 1, 0, items.splice(index, 1)[0]);
            } else if (event.target.closest('[data-photo-right]') && index < items.length - 1) {
                items.splice(index + 1, 0, items.splice(index, 1)[0]);
            } else if (event.target.closest('[data-photo-retry]')) {
                upload(items[index]);

                return;
            } else {
                return;
            }

            changed();
        });

        root.querySelectorAll('[data-photo-pick]').forEach(function (button) {
            button.addEventListener('click', function () { fileInput.click(); });
        });

        var cameraButton = root.querySelector('[data-photo-camera-button]');
        if (cameraButton) {
            cameraButton.addEventListener('click', function () { cameraInput.click(); });
        }

        [fileInput, cameraInput].forEach(function (inputEl) {
            inputEl.addEventListener('change', function () {
                addFiles(inputEl.files);
                inputEl.value = '';
            });
        });

        ['dragenter', 'dragover'].forEach(function (type) {
            root.addEventListener(type, function (event) {
                event.preventDefault();
                root.classList.add('is-dragging');
            });
        });
        ['dragleave', 'drop'].forEach(function (type) {
            root.addEventListener(type, function (event) {
                event.preventDefault();
                root.classList.remove('is-dragging');
            });
        });
        root.addEventListener('drop', function (event) {
            addFiles(event.dataTransfer ? event.dataTransfer.files : []);
        });

        // фото, загруженные до ошибки в форме, возвращаются на место
        try {
            JSON.parse(root.dataset.initial || '[]').forEach(function (saved) {
                items.push({ id: 'p' + (++seq), file: null, blob: null, token: saved.token, status: 'done', preview: saved.url });
            });
        } catch (e) { /* пусто */ }

        // на странице правки число уже сохранённых фото меняется без перезагрузки
        document.addEventListener('product:existing-images-changed', render);

        render();

        return {
            root: root,
            tokens: function () {
                return items.filter(function (item) { return item.status === 'done' && item.token; })
                    .map(function (item) { return item.token; });
            },
            isBusy: function () { return items.some(function (item) { return item.status === 'uploading'; }); },
            hasFailed: function () { return items.some(function (item) { return item.status === 'error'; }); },
            total: function () { return existingCount() + items.filter(function (item) { return item.status === 'done'; }).length; },
            markInvalid: function (message) { showHint(message, true); }
        };
    }

    // ===================================================================================
    // 3. Характеристики
    // ===================================================================================
    function initFeatures(root) {
        if (!root) {
            return null;
        }

        var rows = Array.prototype.slice.call(root.querySelectorAll('[data-feature-row]'));
        var addButton = root.querySelector('[data-feature-add]');

        function sync(row) {
            var name = row.querySelector('[data-feature-name]').value.trim();
            var value = row.querySelector('[data-feature-value]').value.trim();
            var hidden = row.querySelector('[data-feature-hidden]');

            hidden.value = name && value ? name + ': ' + value : (name || value);
            trigger(hidden, 'change');
        }

        function updateAddButton() {
            if (addButton) {
                addButton.hidden = rows.every(function (row) { return !row.hidden; });
            }
        }

        rows.forEach(function (row) {
            row.addEventListener('input', function () { sync(row); });
        });

        if (addButton) {
            addButton.addEventListener('click', function () {
                var next = rows.find(function (row) { return row.hidden; });
                if (next) {
                    next.hidden = false;
                    next.querySelector('[data-feature-name]').focus();
                }
                updateAddButton();
            });
        }

        return {
            set: function (list) {
                rows.forEach(function (row, index) {
                    var feature = list[index] || { name: '', value: '' };
                    row.querySelector('[data-feature-name]').value = feature.name || '';
                    row.querySelector('[data-feature-value]').value = feature.value || '';
                    row.hidden = index > 0 && index > list.length;
                    sync(row);
                });
                updateAddButton();
            },
            snapshot: function () {
                return rows.map(function (row) {
                    return {
                        name: row.querySelector('[data-feature-name]').value,
                        value: row.querySelector('[data-feature-value]').value,
                        hidden: row.hidden
                    };
                });
            },
            restore: function (snapshot) {
                rows.forEach(function (row, index) {
                    var saved = snapshot[index];
                    row.querySelector('[data-feature-name]').value = saved.name;
                    row.querySelector('[data-feature-value]').value = saved.value;
                    row.hidden = saved.hidden;
                    sync(row);
                });
                updateAddButton();
            }
        };
    }

    // ===================================================================================
    // 4. Проверка перед отправкой
    // ===================================================================================
    function initValidation(picker, photos) {
        function fieldError(field, message) {
            var group = field.closest('.form-group') || field.parentNode;
            field.classList.add('is-invalid');

            var note = document.createElement('div');
            note.className = 'invalid-feedback d-block';
            note.setAttribute('data-client-error', '');
            note.textContent = message;
            group.appendChild(note);

            field.addEventListener('input', function clear() {
                field.classList.remove('is-invalid');
                note.remove();
                field.removeEventListener('input', clear);
            });
        }

        form.addEventListener('submit', function (event) {
            form.querySelectorAll('[data-client-error]').forEach(function (node) { node.remove(); });

            var submitter = event.submitter || document.activeElement;
            var action = submitter && submitter.name === 'save_action' ? submitter.value : '';
            var problems = [];

            var name = form.querySelector('#name');
            if (name && !name.value.trim()) {
                fieldError(name, 'Напишите название товара.');
                problems.push(name);
            }

            if (picker && !picker.value()) {
                picker.markInvalid('Выберите категорию: найдите её поиском или в списке.');
                problems.push(picker.root);
            }

            var price = form.querySelector('input[name="price"]');
            var lowprice = form.querySelector('input[name="lowprice"]');
            if (price && (price.value.trim() === '' || Number(price.value) < 0)) {
                fieldError(price, 'Укажите цену товара.');
                problems.push(price);
            } else if (price && lowprice && lowprice.value.trim() !== '' && Number(lowprice.value) >= Number(price.value)) {
                fieldError(lowprice, 'Цена со скидкой должна быть меньше обычной цены.');
                problems.push(lowprice);
            }

            if (photos && photos.isBusy()) {
                photos.markInvalid('Подождите, фото ещё загружаются, и нажмите кнопку ещё раз.');
                problems.push(photos.root);
            } else if (photos && action === 'save_and_submit' && photos.total() === 0) {
                photos.markInvalid('Для проверки нужно хотя бы одно фото товара. Без фото можно сохранить черновик.');
                problems.push(photos.root);
            }

            if (!problems.length) {
                return;
            }

            event.preventDefault();
            // дальше (например, подтверждение «товар уйдёт на проверку») не идём, пока ошибки не исправлены
            event.stopImmediatePropagation();

            var first = problems[0];
            var top = first.getBoundingClientRect().top + window.pageYOffset - 110;
            var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            window.scrollTo({ top: Math.max(0, top), behavior: reduceMotion ? 'auto' : 'smooth' });
        }, true);
    }

    // ===================================================================================
    // 5. Заполнить с помощью ИИ
    // ===================================================================================
    function initAiFill(root, parts) {
        if (!root) {
            return;
        }

        var runButton = root.querySelector('[data-ai-run]');
        var runLabel = root.querySelector('[data-ai-run-label]');
        var buyButton = root.querySelector('[data-ai-buy]');
        var remainingLabel = root.querySelector('[data-ai-remaining]');
        var message = root.querySelector('[data-ai-message]');
        var state = {};
        var busy = false;
        var undo = null;

        try { state = JSON.parse(root.dataset.state || '{}'); } catch (e) { state = {}; }

        function say(html, kind) {
            message.innerHTML = html;
            message.className = 'product-ai-fill__message' + (kind ? ' is-' + kind : '');
            message.hidden = !html;
        }

        function renderState() {
            var remaining = state.remaining || 0;

            if (remaining > 0 && state.trial_left > 0 && !state.credits) {
                remainingLabel.textContent = 'Бесплатно: ' + remaining + ' ' + plural(remaining, 'заполнение', 'заполнения', 'заполнений');
            } else if (remaining > 0) {
                remainingLabel.textContent = 'Осталось ' + remaining + ' ' + plural(remaining, 'заполнение', 'заполнения', 'заполнений');
            } else {
                remainingLabel.textContent = 'Заполнения закончились';
            }

            buyButton.textContent = 'Купить ' + state.pack_size + ' ' + plural(state.pack_size, 'заполнение', 'заполнения', 'заполнений')
                + ' за ' + state.pack_price + ' руб';
            buyButton.hidden = remaining > 0;
            runButton.hidden = remaining <= 0;
            updateRunButton();
        }

        function updateRunButton() {
            var hasPhotos = parts.photos && parts.photos.tokens().length > 0;
            runButton.disabled = busy || !hasPhotos || (state.remaining || 0) <= 0;
            runButton.title = hasPhotos ? '' : 'Сначала добавьте фото товара';
        }

        function snapshot() {
            var name = form.querySelector('#name');
            var desc = form.querySelector('#desc');

            return {
                name: name ? name.value : '',
                desc: desc ? desc.value : '',
                features: parts.features ? parts.features.snapshot() : null,
                category: parts.picker ? { id: parts.picker.value(), path: parts.picker.label() } : null
            };
        }

        function setField(selector, value) {
            var field = form.querySelector(selector);

            if (!field) {
                return;
            }

            field.value = value;
            trigger(field, 'input');
            field.classList.add('product-ai-filled');
            setTimeout(function () { field.classList.remove('product-ai-filled'); }, 2500);
        }

        function restore(saved) {
            setField('#name', saved.name);
            setField('#desc', saved.desc);

            if (parts.features && saved.features) {
                parts.features.restore(saved.features);
            }

            if (parts.picker && saved.category) {
                if (saved.category.id) {
                    parts.picker.select(saved.category.id, saved.category.path);
                } else {
                    parts.picker.clear();
                }
                parts.picker.showSuggestions([]);
            }
        }

        function apply(result) {
            setField('#name', result.name || '');
            setField('#desc', result.description || '');

            if (parts.features) {
                parts.features.set(result.features || []);
            }

            if (parts.picker) {
                if (result.category) {
                    parts.picker.select(result.category.id, result.category.path);
                }
                parts.picker.showSuggestions(result.alternatives || []);
            }
        }

        runButton.addEventListener('click', function () {
            if (busy) {
                return;
            }

            busy = true;
            updateRunButton();
            runLabel.textContent = 'ИИ смотрит на фото…';
            say('', '');

            var saved = snapshot();

            request(root.dataset.fillUrl, { method: 'POST', json: { tokens: parts.photos.tokens().slice(0, 3) } }).then(function (response) {
                if (response.data.state) {
                    state = response.data.state;
                }

                if (!response.ok) {
                    say(escapeHtml(response.data.message || 'Не получилось. Попробуйте ещё раз.'), 'error');

                    return;
                }

                undo = saved;
                apply(response.data);
                say('Готово: проверьте название, категорию, описание и характеристики, поправьте, если нужно. '
                    + '<button type="button" class="product-ai-fill__undo" data-ai-undo>Вернуть как было</button>', 'success');
            }).catch(function () {
                say('Нет связи с сайтом. Попробуйте ещё раз, заполнение не списано.', 'error');
            }).then(function () {
                busy = false;
                runLabel.textContent = 'Заполнить по фото';
                renderState();
            });
        });

        message.addEventListener('click', function (event) {
            if (event.target.closest('[data-ai-undo]') && undo) {
                restore(undo);
                undo = null;
                say('Вернули прежние значения.', '');
            }
        });

        buyButton.addEventListener('click', function () {
            var text = 'С баланса спишется ' + state.pack_price + ' руб. На балансе сейчас ' + state.balance + ' руб.';
            var ask = window.Swal
                ? window.Swal.fire({
                    title: 'Купить ' + state.pack_size + ' ' + plural(state.pack_size, 'заполнение', 'заполнения', 'заполнений') + '?',
                    text: text,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Купить за ' + state.pack_price + ' руб',
                    cancelButtonText: 'Отмена',
                    confirmButtonColor: '#5F63F2'
                }).then(function (result) { return result.isConfirmed; })
                : Promise.resolve(window.confirm(text));

            ask.then(function (confirmed) {
                if (!confirmed) {
                    return;
                }

                buyButton.disabled = true;

                request(root.dataset.purchaseUrl, { method: 'POST', json: {} }).then(function (response) {
                    if (response.data.state) {
                        state = response.data.state;
                    }

                    if (!response.ok) {
                        var extra = response.status === 402
                            ? ' <a href="' + escapeHtml(root.dataset.topupUrl) + '">Пополнить баланс</a>'
                            : '';
                        say(escapeHtml(response.data.message || 'Не удалось купить пакет.') + extra, 'error');
                    } else {
                        say(escapeHtml(response.data.message || 'Пакет куплен.'), 'success');
                    }
                }).catch(function () {
                    say('Нет связи с сайтом. Попробуйте ещё раз.', 'error');
                }).then(function () {
                    buyButton.disabled = false;
                    renderState();
                });
            });
        });

        document.addEventListener('photos:change', updateRunButton);
        renderState();
    }

    // ===================================================================================
    var picker = initCategoryPicker(form.querySelector('[data-category-picker]'));
    var photos = initPhotoUploader(form.querySelector('[data-photo-uploader]'));
    var features = initFeatures(form.querySelector('[data-features]'));

    initValidation(picker, photos);
    initAiFill(form.querySelector('[data-ai-fill]'), { picker: picker, photos: photos, features: features });
})();
