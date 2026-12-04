{%layout main%}
{%include js script %}
<form action="/user/pass" method="post" class="form form_width-small" id="jk-forum-pass-reset">
    <div class="message" style="display: none"></div>
    <label class="form__row">
        <input type="password" name="password" placeholder="Введите пароль" required class="form__input"
               value="" autocomplete="off">
    </label>
    <label class="form__row">
        <input type="password" name="confirm" placeholder="Введите подтверждение пароля"
               value="" required class="form__input" autocomplete="off">
    </label>
    <div class="form__buttons">
        <button type="submit" class="btn btn_primary">Изменить</button>
    </div>
</form>
{%endlayout%}