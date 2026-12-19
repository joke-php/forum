<section class="forum-document-versions" aria-label="Архив редакций" style="overflow-wrap: anywhere">
    {% if kind %}
    <p><a href="/legal/{{kind}}">Открыть текущую редакцию</a></p>
    {% endif %}
    {% if error %}
    <p role="alert">Не удалось загрузить архив редакций.</p>
    {% else %}
    {% if versions %}
    <ol>
        {% foreach version in versions %}
        <li>
            <a href="{{version.url}}">{{version.title}} ({{version.code}})</a>
            {% if version.current %}<strong>Текущая редакция</strong>{% endif %}
            <ul>
                {% foreach period in version.periods %}
                <li>С {{period.starts_at}} UTC {% if period.ends_at %}по {{period.ends_at}} UTC{% else %}по настоящее время{% endif %}</li>
                {% endforeach %}
            </ul>
        </li>
        {% endforeach %}
    </ol>
    {% else %}
    <p>Опубликованных редакций пока нет.</p>
    {% endif %}
    {% endif %}
</section>
