<section aria-labelledby="publications-heading">
    <h2 id="publications-heading">История публикаций</h2>
    <p>Здесь собраны сведения о ваших действиях с публикациями и редакциях правил форума, действовавших на тот момент.</p>
    {% if items %}
    <ul>
        {% foreach item in items %}
        <li>
            <p>{{item.action}}</p>
            {% if item.date %}<p>Дата: {{item.date}} UTC</p>{% endif %}
            {% if item.topic %}<p>Тема: {{item.topic}}</p>{% endif %}
            {% if item.message %}<p>Сообщение: {{item.message}}</p>{% endif %}
            {% if item.revision %}<p>Ревизия: {{item.revision}}</p>{% endif %}
            {% if item.url %}<p>Правила: <a href="{{item.url}}">{{item.code}}</a></p>{% else %}<p>Редакция правил недоступна.</p>{% endif %}
            {% if item.digest %}<p>Контрольная сумма (формат {{item.format}}): {{item.digest}}</p>{% endif %}
        </li>
        {% endforeach %}
    </ul>
    {% else %}<p>История публикаций пуста.</p>{% endif %}
</section>
