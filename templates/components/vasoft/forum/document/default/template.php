{% if error %}
<div class="message message_error" role="alert">{{error}}</div>
{% else %}
<article class="forum-document">
    {% if outdated %}
    <p class="message message_warning">
        <strong>Эта редакция устарела.</strong>
        <a href="/legal/{{document.kind}}">Открыть действующую редакцию</a>
    </p>
    {% endif %}
    <small class="forum-document__version">
        Редакция <a href="{{document.url}}">{{document.code}}</a> ·
        <a href="/legal/{{document.kind}}/versions">История редакций</a>
    </small>
    <div class="forum-document__body">{{document.body}}</div>
</article>
{% endif %}
