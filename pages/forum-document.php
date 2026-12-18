{%layout main%}
{% if error %}
<div class="message message_error" role="alert">{{error}}</div>
{% else %}
<article class="forum-document">
    <small class="forum-document__version">Редакция <a href="{{document.url}}">{{document.code}}</a></small>
    <div class="forum-document__body">{{document.body}}</div>
</article>
{% endif %}
{%endlayout%}
