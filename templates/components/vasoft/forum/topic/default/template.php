{% if hasNewMessageButton %}
<div class="forum-toolbar">
    <button class="jf-new-message btn btn_primary" data-topic="{{topicId}}">Добавить ответ</button>
</div>
{% endif %}
{% foreach item in items %}
<div class="forum-message{% if item.isUnread %} forum-message_new{% endif %}" id="message{{item.id}}">
    <div class="forum-message__info">
        <img src="{{item.author.avatar}}"
             class="forum-message__avatar"
             alt="{{item.author.nickname}}">
        <div>
            {% if item.author.blocked %}
            <div class="forum-message__author forum-message__author_banned">{{item.author.nickname}}
                {% if canUserManage %}
                <svg class="icon tool-btn jf-adm-user-ban tool-btn_success" data-id="{{item.author.id}}"><use href="#icon-ban"></use></svg>
                {% endif %}
            </div>
            {% else %}
            <div class="forum-message__author">{{item.author.nickname}}
                {% if canUserManage %}
                <svg class="icon tool-btn jf-adm-user-ban tool-btn_error" data-id="{{item.author.id}}"><use href="#icon-ban"></use></svg>
                {% endif %}
            </div>
            {% endif %}
            <div class="forum-message__date">{{item.created}}</div>
        </div>
    </div>
    <div class="forum-message__content">{% raw item.content %}</div>
    {% if item.admin_note %}
    <div class="forum-message__note">
        Примечание администратора:
        <div>{% raw item.admin_note %}</div>
    </div>
    {% endif %}
    {% if canManage %}
    <div class="forum-message__toolbar">
        <svg class="icon tool-btn jf-adm-message-edit" data-id="{{item.id}}"><use href="#icon-edit"></use></svg>
        <svg class="icon tool-btn jf-adm-message-move"><use href="#icon-move"></use></svg>
        <svg class="icon tool-btn tool-btn_error jf-adm-message-delete" data-id="{{item.id}}"><use href="#icon-delete"></use></svg>
    </div>
    {% endif %}
</div>
{% endforeach %}
{% component vasoft:pager default topicPagerConfig %}
{% if hasNewMessageButton %}
<div class="forum-toolbar">
    <button class="jf-new-message btn btn_primary" data-topic="{{topicId}}">Добавить ответ</button>
</div>
{% endif %}

