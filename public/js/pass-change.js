(function (window, document) {
    'use strict';

    document.addEventListener('DOMContentLoaded', init);

    const form = document.getElementById('jk-forum-pass-reset');
    const message = form ? form.querySelector('.message') : null;
    const password = form ? form.querySelector('input[name=password]') : null;
    const confirm = form ? form.querySelector('input[name=confirm]') : null;


    const showMessage = (text, style) => {
        message.innerHTML = text;
        message.classList.add(style);
        message.style.display = 'block';
    }
    const cleanMessage = () => {
        message.innerHTML = '';
        message.classList.remove('message_error', 'message_success');
        message.style.display = 'none';
    }
    const showError = text => {
        if (message) {
            showMessage(text, 'message_error');
        }
    }
    const showSuccess = text => {
        if (message) {
            showMessage(text, 'message_success');
        }
    }

    const submit = (event) => {
        event.stopPropagation();
        event.preventDefault();
        cleanMessage();
        fetch('/user/pass', {
            method: 'PUT',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': JokeForum.getCsrfToken(),
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                password: password.value,
                confirm: confirm.value,
            }),
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showSuccess(data.message);
                } else {
                    showError(data.message);
                }
            }).catch((response) => {
            showError('Произошла ошибка при отправке сообщения');
        });
    }

    function init() {
        if (form) {
            form.addEventListener('submit', submit)
        }
    }
})(window, document);