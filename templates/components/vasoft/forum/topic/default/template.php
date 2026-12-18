{% if release %}
<template id="forum-publication-notice">
    <small>Отправляя материал, вы предоставляете оператору форума неисключительную лицензию на его использование
        на условиях <a href="{{release.rules.url}}" target="_blank" rel="noopener noreferrer">правил форума</a>.</small>
</template>
{% endif %}
{% if hasNewMessageButton %}
<div class="forum-toolbar">
    <button data-key="{{create_key}}" data-release="{{release.id}}" class="jf-new-message btn btn_primary" data-topic="{{topicId}}">Добавить ответ</button>
</div>
{% endif %}
{% foreach item in items %}
<div class="forum-message{% if item.isUnread %} forum-message_new{% endif %}" id="message{{item.id}}">
    <div class="forum-message__info">
        {% if item.author.avatar %}
        <img src="{{item.author.avatar}}" class="forum-message__avatar" alt="{{item.author.nickname}}">
        {% endif %}
        <div>
            <div class="forum-message__author">{{item.author.nickname}}</div>
            <div class="forum-message__date">{{item.created}}</div>
        </div>
    </div>
    <div class="forum-message__content">{% raw item.content %}</div>
    {% if canManage %}
    <div class="forum-message__toolbar">
        <svg class="icon tool-btn jf-adm-message-edit" data-key="{{item.edit_key}}" data-event="{{item.event_id}}" data-release="{{release.id}}" data-id="{{item.id}}"><use href="#icon-edit"></use></svg>
        <svg class="icon tool-btn jf-adm-message-move"><use href="#icon-move"></use></svg>
        <svg class="icon tool-btn tool-btn_error jf-adm-message-delete" data-id="{{item.id}}"><use href="#icon-delete"></use></svg>
    </div>
    {% endif %}
</div>
{% endforeach %}
{% component vasoft:pager default topicPagerConfig %}
{% if hasNewMessageButton %}
<div class="forum-toolbar">
    <button data-key="{{create_key}}" data-release="{{release.id}}" class="jf-new-message btn btn_primary" data-topic="{{topicId}}">Добавить ответ</button>
</div>
{% endif %}

