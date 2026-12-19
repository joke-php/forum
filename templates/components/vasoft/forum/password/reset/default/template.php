{% if success %}
{% if isRequest %}
<div class="message message_success" role="status">Если для этого адреса доступно восстановление, мы отправим письмо со ссылкой.</div>
{% endif %}
{% if isReset %}
<div class="message message_success" role="status">Пароль изменён. Войдите с новым паролем.</div>
<div class="form__buttons"><button type="button" class="btn btn_primary jf-login" data-login-home>Войти на форум</button></div>
{% endif %}
{% else %}
{% if errors %}
<div class="message message_error" role="alert">{% foreach error in errors %}<div>{{error}}</div>{% endforeach %}</div>
{% endif %}
{% if isRequest %}
<form action="/user/forgot-password" method="post" class="form form_width-small">
    <input type="hidden" name="csrf_token" value="{% csrf %}">
    <label class="form__row">Электронная почта
        <input type="email" name="email" class="form__input" autocomplete="email" maxlength="254" required>
    </label>
    <p>Обработка данных описана в <a href="/legal/privacy">политике конфиденциальности</a>.</p>
    <div class="form__buttons"><button type="submit" class="btn btn_primary">Отправить ссылку</button></div>
</form>
{% endif %}
{% if isReset %}
<form action="/user/reset-password" method="post" class="form form_width-small">
    <input type="hidden" name="csrf_token" value="{% csrf %}">
    <label class="form__row">Код из ссылки в письме
        <input type="text" name="token" id="reset-code" class="form__input" pattern="[a-f0-9]{64}" autocomplete="off" spellcheck="false" required>
    </label>
    <label class="form__row">Новый пароль
        <input type="password" name="password" class="form__input" autocomplete="new-password" minlength="6" maxlength="1024" required>
    </label>
    <label class="form__row">Повторите пароль
        <input type="password" name="confirm" class="form__input" autocomplete="new-password" minlength="6" maxlength="1024" required>
    </label>
    <div class="form__buttons"><button type="submit" class="btn btn_primary">Изменить пароль</button></div>
</form>
<p><a href="/user/forgot-password">Запросить новую ссылку</a></p>
{% endif %}
{% endif %}
