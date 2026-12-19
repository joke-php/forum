{% if success %}
<div class="message message_success" role="status">Заявка принята. Дождитесь письма со ссылкой для установки пароля.</div>
{% endif %}
{% if errors %}
<div class="message message_error" role="alert">
    {% foreach error in errors %}<div>{{error}}</div>{% endforeach %}
</div>
{% endif %}
{% if showForm %}
<form action="/user/register" method="post" class="form form_width-small">
    <div class="form__row">
        <label for="register-email">Электронная почта</label>
        <input id="register-email" type="email" name="email" value="{{email}}" required class="form__input" autocomplete="email">
    </div>
    <div class="form__row">
        <label for="register-nickname">Никнейм</label>
        <input id="register-nickname" type="text" name="nickname" value="{{nickname}}" required
               class="form__input" autocomplete="nickname" aria-describedby="nickname-hint">
        <small id="nickname-hint">Никнейм будет виден другим посетителям форума. Рекомендуем использовать псевдоним и не указывать настоящие имя и фамилию.</small>
    </div>
    {% component vasoft:forum.agreements.form default agreements %}
    <input type="hidden" name="csrf_token" value="{% csrf %}">
    <div class="form__buttons">
        <button type="submit" class="btn btn_primary">Зарегистрироваться</button>
    </div>
</form>
{% endif %}
