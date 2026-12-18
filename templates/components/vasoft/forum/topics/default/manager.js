(function (window, document) {
    'use strict';

    document.addEventListener('DOMContentLoaded', init);

    const formBox = document.getElementById('form-box');
    let formVisible = false;
    let mainInput = null;

    const showFormTopic = (topicId) => {
        if (mainInput !== null) {
            mainInput.focus();
            return;
        }
        const itemSubject = document.querySelector('#topic' + topicId + ' .topic-title');
        mainInput = itemSubject;
        const ensureEnabledSendButton = () => {
            btn.disabled = subjectInput.value.length > 0
        }

        formVisible = true;
        // @todo В настройки
        const MIN_SUBJECT_LENGTH = 10;
        const MAX_SUBJECT_LENGTH = 255;

        const form = document.createElement('form');
        form.classList.add('form');
        form.method = 'post';
        form.action = '/topic';
        const messages = JokeForum.createEl('div', ['message', 'message_error']);
        messages.style.display = 'none';
        const subject = JokeForum.createTextInput('text', 'subject', 'Введите название темы', [], [], {});
        const subjectInput = subject.querySelector('input');
        subjectInput.value = itemSubject.textContent.trim();
        subjectInput.addEventListener('input', ensureEnabledSendButton);
        const buttons = JokeForum.createEl('div', ['forum-toolbar']);
        const btn = document.createElement('button');
        btn.disabled = true;

        btn.textContent = 'Отправить';
        btn.className = 'btn btn_primary';
        form.appendChild(subject);
        buttons.appendChild(btn);
        form.appendChild(document.getElementById('forum-publication-notice').content.cloneNode(true));
        form.appendChild(buttons);
        formBox.appendChild(form);
        subject.focus();

        const validateLength = (text, min, max) => {
            const length = text.length;

            return (length >= min && length <= max);
        }

        function validateInput() {
            messages.textContent = '';
            messages.style.display = 'none';

            btn.disabled =
                !validateLength(subjectInput.value, MIN_SUBJECT_LENGTH, MAX_SUBJECT_LENGTH);
        }


        subjectInput.addEventListener('input', validateInput);
        validateInput();

        const showError = (error) => {
            messages.textContent = error;
            messages.style.display = 'block';
        }

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            event.stopPropagation();

            const subjectLength = subjectInput.value.length;
            if (subjectLength < MIN_SUBJECT_LENGTH || subjectLength > MAX_SUBJECT_LENGTH) {
                showError(
                    subjectLength < MIN_SUBJECT_LENGTH
                        ? `Название темы слишком короткое. Минимум ${MIN_SUBJECT_LENGTH} символов.`
                        : `Название темы слишком длинное. Максимум ${MAX_SUBJECT_LENGTH} символов.`
                );
                return;
            }

            try {
                const action = document.getElementById('topic' + topicId).querySelector('.jf-adm-topic-edit').dataset;
                const response = await fetch('/topic/' + topicId, {
                    method: 'PUT',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': JokeForum.getCsrfToken(),
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        request_key: action.key,
                        release_id: action.release,
                        expected_event_id: action.event,
                        subject: subjectInput.value,
                    }),
                });

                if (!response.ok && response.status === 403) {
                    showError('Вы не авторизованы или у вас нет прав редактирование темы');
                    subject.focus();
                    return;
                }

                const data = await response.json();
                if (data.success) {
                    window.location.reload();
                } else {
                    showError(data.message || 'Произошла ошибка при обновлении темы');

                }
            } catch (error) {
                showError('Произошла ошибка при обновлении темы');
            }
        });
    }
    const deleteTopic = (topicId) => {
        try {
            fetch('/topic/' + topicId, {
                method: 'DELETE',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': JokeForum.getCsrfToken(),
                    'Content-Type': 'application/json',
                }
            }).then(response => response.json()).then(data => {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert('Ошибка удаления темы')
                }
            })
        } catch (error) {
            console.error('error', error)
        }
    }

    const formAddSection = (parentId) => {
        if (formVisible) {
            mainInput.focus();
            return;
        }

        formVisible = true;
        // @todo В настройки
        const MIN_NAME_LENGTH = 5;
        const MAX_NAME_LENGTH = 110;

        const form = document.createElement('form');
        form.classList.add('form');
        form.method = 'post';
        form.action = '/section';
        const messages = JokeForum.createEl('div', ['message', 'message_error']);
        messages.style.display = 'none';
        const subject = JokeForum.createTextInput('text', 'name', 'Введите название раздела', [], [], {});
        const subjectInput = subject.querySelector('input');
        mainInput = subjectInput;
        const slug = JokeForum.createTextInput('text', 'slug', 'Введите символьный код раздела', [], [], {});
        const slugInput = subject.querySelector('input');
        const text = JokeForum.createTextAreaInput('description', 'Введите опсиание раздела', [], [], {});
        const textarea = text.querySelector('textarea');
        const buttons = JokeForum.createEl('div', ['forum-toolbar']);
        const btn = document.createElement('button');
        btn.disabled = true;
        const parentInput = JokeForum.createHidden('parentId', parentId);

        btn.textContent = 'Отправить';
        btn.className = 'btn btn_primary';
        form.appendChild(messages);
        form.appendChild(subject);
        form.appendChild(slug);
        form.appendChild(text);
        form.appendChild(parentInput);
        buttons.appendChild(btn);
        form.appendChild(buttons);
        formBox.appendChild(form);
        subject.focus();

        const validateLength = (text, min, max) => {
            const length = text.length;

            return (length >= min && length <= max);
        }

        function validateInput() {
            messages.textContent = '';
            messages.style.display = 'none';

            btn.disabled =
                !validateLength(subjectInput.value, MIN_NAME_LENGTH, MAX_NAME_LENGTH)
                || !validateLength(slugInput.value, MIN_NAME_LENGTH, MAX_NAME_LENGTH)
        }


        textarea.addEventListener('input', validateInput);
        subjectInput.addEventListener('input', validateInput);

        const showError = (error) => {
            messages.textContent = error;
            messages.style.display = 'block';
        }

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            event.stopPropagation();

            if (!validateLength(slugInput.value, MIN_NAME_LENGTH, MAX_NAME_LENGTH)) {
                const length = slugInput.value.length;
                showError(
                    length < MIN_NAME_LENGTH
                        ? `Символьный код слишком короткое. Минимум ${MIN_NAME_LENGTH} символов.`
                        : `Символьный код слишком длинное. Максимум ${MAX_NAME_LENGTH} символов.`
                );
                return;
            }
            if (!validateLength(subjectInput.value, MIN_NAME_LENGTH, MAX_NAME_LENGTH)) {
                const subjectLength = subjectInput.value.length;
                showError(
                    subjectLength < MIN_NAME_LENGTH
                        ? `Название раздела слишком короткое. Минимум ${MIN_NAME_LENGTH} символов.`
                        : `Название раздела слишком длинное. Максимум ${MAX_NAME_LENGTH} символов.`
                );
                return;
            }

            try {
                const response = await fetch('/section', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': JokeForum.getCsrfToken(),
                    },
                    body: new FormData(form),
                });

                if (!response.ok && response.status === 403) {
                    showError('Вы не авторизованы или у вас нет прав на создание раздела');
                    subject.focus();
                    return;
                }

                const data = await response.json();
                if (data.success) {
                    window.location.reload();
                } else {
                    showError(data.message || 'Произошла ошибка при добавлении раздела');

                }
            } catch (error) {
                showError('Произошла ошибка при добавлении раздела');
            }
        });
    }

    // @todo Объединить с добавлением раздела
    const formEditSection = (id) => {
        if (formVisible) {
            mainInput.focus();
            return;
        }

        const nameValue = document.querySelector('h1').textContent;
        const descriptionContainer = document.querySelector('.forum-section__description');
        const descriptionValue = descriptionContainer ? descriptionContainer.textContent : '';
        const slugValue = document.location.pathname.split('/').pop();

        formVisible = true;
        // @todo В настройки
        const MIN_NAME_LENGTH = 5;
        const MAX_NAME_LENGTH = 110;

        const form = document.createElement('form');
        form.classList.add('form');
        form.method = 'post';
        form.action = '/section';
        const messages = JokeForum.createEl('div', ['message', 'message_error']);
        messages.style.display = 'none';
        const subject = JokeForum.createTextInput('text', 'name', 'Введите название раздела', [], [], {});
        const subjectInput = subject.querySelector('input');
        subjectInput.value = nameValue;
        mainInput = subjectInput;
        const slug = JokeForum.createTextInput('text', 'slug', 'Введите символьный код раздела', [], [], {});
        const slugInput = slug.querySelector('input');
        slugInput.value = slugValue;

        const text = JokeForum.createTextAreaInput('description', 'Введите опсиание раздела', [], [], {});
        const textarea = text.querySelector('textarea');
        textarea.value = descriptionValue;
        const buttons = JokeForum.createEl('div', ['forum-toolbar']);
        const btn = document.createElement('button');
        btn.disabled = true;

        btn.textContent = 'Отправить';
        btn.className = 'btn btn_primary';
        form.appendChild(messages);
        form.appendChild(subject);
        form.appendChild(slug);
        form.appendChild(text);
        buttons.appendChild(btn);
        form.appendChild(buttons);
        formBox.appendChild(form);
        subject.focus();

        const validateLength = (text, min, max) => {
            const length = text.length;

            return (length >= min && length <= max);
        }

        function validateInput() {
            messages.textContent = '';
            messages.style.display = 'none';

            btn.disabled =
                !validateLength(subjectInput.value, MIN_NAME_LENGTH, MAX_NAME_LENGTH)
                || !validateLength(slugInput.value, MIN_NAME_LENGTH, MAX_NAME_LENGTH)
        }


        textarea.addEventListener('input', validateInput);
        subjectInput.addEventListener('input', validateInput);

        const showError = (error) => {
            messages.textContent = error;
            messages.style.display = 'block';
        }

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            event.stopPropagation();

            if (!validateLength(slugInput.value, MIN_NAME_LENGTH, MAX_NAME_LENGTH)) {
                const length = slugInput.value.length;
                showError(
                    length < MIN_NAME_LENGTH
                        ? `Символьный код слишком короткое. Минимум ${MIN_NAME_LENGTH} символов.`
                        : `Символьный код слишком длинное. Максимум ${MAX_NAME_LENGTH} символов.`
                );
                return;
            }
            if (!validateLength(subjectInput.value, MIN_NAME_LENGTH, MAX_NAME_LENGTH)) {
                const subjectLength = subjectInput.value.length;
                showError(
                    subjectLength < MIN_NAME_LENGTH
                        ? `Название раздела слишком короткое. Минимум ${MIN_NAME_LENGTH} символов.`
                        : `Название раздела слишком длинное. Максимум ${MAX_NAME_LENGTH} символов.`
                );
                return;
            }

            try {
                const response = await fetch('/section/'+id, {
                    method: 'PUT',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': JokeForum.getCsrfToken(),
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        name: subjectInput.value,
                        slug: slugInput.value,
                        description: textarea.value,
                    }),
                });

                if (!response.ok && response.status === 403) {
                    showError('Вы не авторизованы или у вас нет прав на создание раздела');
                    subject.focus();
                    return;
                }

                const data = await response.json();
                if (data.success) {
                    window.location.reload();
                } else {
                    showError(data.message || 'Произошла ошибка при добавлении раздела');

                }
            } catch (error) {
                showError('Произошла ошибка при добавлении раздела');
            }
        });
    }
    const deleteSection = (id) => {
        try {
            fetch('/section/' + id, {
                method: 'DELETE',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': JokeForum.getCsrfToken(),
                    'Content-Type': 'application/json',
                }
            }).then(response => response.json()).then(data => {
                if (data.success && data.url) {
                    window.location.href = data.url;
                } else {
                    alert('Ошибка удаления темы')
                }
            })
        } catch (error) {
            console.error('error', error)
        }
    }
    function init() {
        const buttonsNewTopic = document.querySelectorAll('.jf-adm-topic-edit');
        buttonsNewTopic.forEach(button => button.addEventListener('click', event => {
            event.preventDefault();
            event.stopPropagation();

            showFormTopic(button.dataset.id);
        }));
        const buttonsDelete = document.querySelectorAll('.jf-adm-topic-delete');
        buttonsDelete.forEach(button => button.addEventListener('click', event => {
            event.preventDefault();
            event.stopPropagation();
            const itemSubject = document.querySelector('#topic' + button.dataset.id + ' .topic-title');
            const message = JokeForum.getSmartPreview(itemSubject, 10);
            if (!confirm(`Вы действительно хотите удалить тему "${message}"?`)) {
                return;
            }
            deleteTopic(button.dataset.id)
        }));
        const buttonsNewSection = document.querySelectorAll('.jf-adm-section-add');
        buttonsNewSection.forEach(button => button.addEventListener('click', () => formAddSection(button.dataset.parent)));
        const buttonsEditSection = document.querySelectorAll('.jf-adm-section-edit');
        buttonsEditSection.forEach(button => button.addEventListener('click', () => formEditSection(button.dataset.id)));
        const buttonsDeletesection = document.querySelectorAll('.jf-adm-section-delete');
        buttonsDeletesection.forEach(button => button.addEventListener('click', event => {
            event.preventDefault();
            event.stopPropagation();
            const itemSubject = document.querySelector('h1').textContent;
            if (!confirm(`Вы действительно хотите удалить раздел "${itemSubject}"?`)) {
                return;
            }
            deleteSection(button.dataset.id)
        }));
    }
})(window, document);