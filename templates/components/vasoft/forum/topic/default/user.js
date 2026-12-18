(function (window, document) {
    'use strict';

    document.addEventListener('DOMContentLoaded', init);

    const formBox = document.getElementById('form-box');
    let formVisible = false;

    const showFormMessage = (topicId) => {
        if (formVisible) {
            document.querySelector('textarea[name=message]').focus();
            return;
        }
        formVisible = true;
        // @todo В настройки
        const MIN_LENGTH = 10;
        const MAX_LENGTH = 5000;

        const form = document.createElement('form');
        form.classList.add('form');
        form.method = 'post';
        form.action = '/message/add';
        const messages = JokeForum.createEl('div', ['message', 'message_error']);
        messages.setAttribute('role', 'alert');
        messages.style.display = 'none';

        const text = JokeForum.createTextAreaInput('message', 'Введите текст сообщения', [], [], {});
        const textarea = text.querySelector('textarea');
        textarea.addEventListener('input', () => {
            if (textarea.value.length > 0) {
                if (messages.style.display === 'none') {
                    messages.style.display = 'block';
                }
            }
        });
        const buttons = JokeForum.createEl('div', ['forum-toolbar']);
        const btn = document.createElement('button');
        btn.disabled = true;
        const topicInput = JokeForum.createHidden('topicId', topicId);
        const csrf = JokeForum.createHidden('csrf_token', JokeForum.getCsrfToken());

        btn.textContent = 'Отправить';
        btn.className = 'btn btn_primary';
        form.appendChild(messages);
        form.appendChild(text);
        form.appendChild(topicInput);
        form.appendChild(csrf);
        buttons.appendChild(btn);
        form.appendChild(document.getElementById('forum-publication-notice').content.cloneNode(true));
        form.appendChild(buttons);
        formBox.appendChild(form);
        textarea.focus();

        function validateInput() {
            const length = textarea.value.length;

            messages.textContent = '';
            messages.style.display = 'none';
            if (length === 0) {
                btn.disabled = true;
                return;
            }
            if (length < MIN_LENGTH) {
                btn.disabled = true;
                return;
            }
            if (length > MAX_LENGTH) {
                btn.disabled = true;
                return;
            }
            btn.disabled = false;
        }

        textarea.addEventListener('input', validateInput);

        const showError = (error) => {
            messages.textContent = error;
            messages.style.display = 'block';
        }

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            event.stopPropagation();

            const length = textarea.value.length;
            if (length < MIN_LENGTH || length > MAX_LENGTH) {
                showError(
                    length < MIN_LENGTH
                        ? `Сообщение слишком короткое. Минимум ${MIN_LENGTH} символов.`
                        : `Сообщение слишком длинное. Максимум ${MAX_LENGTH} символов.`
                );
                return;
            }

            try {
                const action = document.querySelector('.jf-new-message').dataset;
                const fields = new URLSearchParams(new FormData(form));
                fields.set('request_key', action.key);
                fields.set('release_id', action.release);
                const response = await fetch('/message', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-Token': JokeForum.getCsrfToken(),
                    },
                    body: fields,
                });

                if (!response.ok) {
                    if (response.status === 403) {
                        showError('Вы не авторизованы или у вас нет прав на отправку сообщения');
                        textarea.focus();
                        return;
                    } else if (response.status === 429) {
                        showError(await JokeForum.getPublicationLimitMessage(response));
                        textarea.focus();
                        return;
                    }
                }

                const data = await response.json();
                if (data.success) {
                    const url = new URL(window.location.href);
                    url.hash = data.id;
                    window.location.href = url.toString();
                    location.reload();
                } else {
                    showError(data.message);
                }

            } catch (error) {
                showError('Произошла ошибка при отправке сообщения');
            }
        });
    }
    function init() {
        const buttonsNewMessage = document.querySelectorAll('.jf-new-message');
        buttonsNewMessage.forEach(button => button.addEventListener('click', () => showFormMessage(button.dataset.topic)));
    }
})(window, document);
