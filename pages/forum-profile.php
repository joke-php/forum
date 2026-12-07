{%layout main%}
{% if userExists %}
<table class="forum-info-table">
    <tr>
        <th>Ник</th>
        <td>{{user.nickname}}</td>
    </tr>
    <tr>
        <th>email</th>
        <td>{{user.email}}</td>
    </tr>
    <tr>
        <th>Статус</th>
        <td>{{user.status}}</td>
    </tr>
</table>
{% endif %}
{%endlayout%}