{% if compact %}
<nav aria-label="Документы форума">
    <a href="/legal/rules">Правила форума</a>
    <a href="/legal/privacy">Политика обработки персональных данных</a>
    <a href="/legal/consent">Согласие на обработку данных</a>
</nav>
{% else %}
{% if release %}
<section class="forum-documents" aria-label="Документы форума">
    <h2><a href="/legal/rules">{{release.rules.title}}</a></h2>
    <p>Редакция <a href="{{release.rules.url}}">{{release.rules.code}}</a> · <a href="/legal/rules/versions">Все редакции</a></p>
    <h2><a href="/legal/privacy">{{release.privacy.title}}</a></h2>
    <p>Редакция <a href="{{release.privacy.url}}">{{release.privacy.code}}</a> · <a href="/legal/privacy/versions">Все редакции</a></p>
    <h2><a href="/legal/consent">{{release.consent.title}}</a></h2>
    <p>Редакция <a href="{{release.consent.url}}">{{release.consent.code}}</a> · <a href="/legal/consent/versions">Все редакции</a></p>
</section>
{% else %}
<p>Документы пока недоступны.</p>
{% endif %}
{% endif %}
