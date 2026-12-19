<section aria-labelledby="agreements-heading">
    <h2 id="agreements-heading">Решения по документам</h2>
    {% if active %}<p>Действующие документы приняты.</p>{% endif %}
    {% if renewal %}
    <p>Требуется повторное принятие документов.</p>
    <ul>{% foreach item in required %}<li>{{item.name}}</li>{% endforeach %}</ul>
    {% endif %}
    {% if unknown %}<p>Состояние принятия текущих документов неизвестно.</p>{% endif %}
    <h3>История решений</h3>
    {% if items %}
    <ul>
        {% foreach item in items %}
        <li>
            <p>{{item.kind}} — <a href="{{item.url}}">{{item.code}}</a></p>
            <p>{{item.label}}</p>
            <p>Принято: {{item.accepted}} UTC</p>
            {% if item.ended %}<p>Завершено: {{item.ended}} UTC. Причина: {{item.reason}}</p>{% endif %}
        </li>
        {% endforeach %}
    </ul>
    {% else %}<p>История решений пуста.</p>{% endif %}
</section>
