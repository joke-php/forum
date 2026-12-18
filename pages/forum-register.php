{%layout main%}
{%if success%}
<div class="message message_success">Заявка принята. Дождитесь письма со ссылкой для установки пароля.</div>

{%endif%}
{%foreach error in errors%}<div class="message message_error">{{error}}</div>{%endforeach%}
{%if showForm%}
<form action="/user/register" method="post" class="form form_width-small">
    <label class="form__row">
        <input type="email" name="email" placeholder="Введите адрес электронной почты" required class="form__input"
               value="{{email}}" autocomplete="on">
    </label>
    <label class="form__row">
        <input type="text" name="nickname" placeholder="Введите Ник, для отображения на форуме"
               value="{{nickname}}" required class="form__input" autocomplete="on">
    </label>
    <input type="hidden" name="request_key" value="{{request_key}}">
    <input type="hidden" name="release_id" value="{{release.id}}">
    <a href="{{release.privacy.url}}">{{release.privacy.title}}</a>
    <a href="{{release.rules.url}}">{{release.rules.title}}</a>
    <label><input type="checkbox" name="accept_rules" value="1" autocomplete="off" required>{{release.rules_label}}</label>
    <a href="{{release.consent.url}}">{{release.consent.title}}</a>
    <label><input type="checkbox" name="grant_account" value="1" autocomplete="off" required>{{release.consent_label}}</label>
    <div class="form__buttons">
        <button type="submit" class="btn btn_primary">Зарегистрироваться</button>
    </div>
    <input type="hidden" name="csrf_token" value="{% csrf %}">
</form>
{%endif%}
{%endlayout%}