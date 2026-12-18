{%layout main%}
{%if success%}
<div class="message message_success" role="status">Пароль установлен. Теперь вы можете войти на форум.</div>
<div class="form__buttons">
    <button type="button" class="btn btn_primary jf-login" data-login-home>Войти на форум</button>
    <a href="/">На главную</a>
</div>
{%else%}
{%if error%}
<div class="message message_error" role="alert">Не удалось установить пароль. Проверьте срок действия ссылки и откройте её из письма ещё раз. Если вы уже установили пароль, войдите на форум.</div>
{%endif%}
<form method="post" action="/user/activate" class="form form_width-small">
    <input type="hidden" name="csrf_token" value="{% csrf %}">
    <label class="form__row">
        Код из ссылки в письме
        <input type="text" name="token" id="activation-code" class="form__input" required pattern="[a-f0-9]{64}"
               placeholder="Вставьте код после знака #" autocomplete="off" spellcheck="false">
    </label>
    <label class="form__row">
        Новый пароль
        <input type="password" name="password" class="form__input" placeholder="Не менее 6 символов"
               autocomplete="new-password" minlength="6" required>
    </label>
    <div class="form__buttons">
        <button type="submit" class="btn btn_primary">Задать пароль</button>
    </div>
</form>
<script>
if (/^#[0-9a-f]{64}$/.test(location.hash)) {
    const code = document.getElementById('activation-code');
    code.value = location.hash.slice(1);
    code.type = 'hidden';
    code.closest('label').style.display = 'none';
    history.replaceState(null, '', location.pathname);
}
</script>
{%endif%}
{%endlayout%}
