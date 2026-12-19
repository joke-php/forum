{% include css __layout.css head %}
{% include js __layout.js body %}
<header>
    <div class="title">Joke Forum</div>
    {% component vasoft:menu user userMenuConfig %}
</header>
<div class="content">
    {% component vasoft:menu forum-side sectionMenuConfig %}
    <main>
        {% component vasoft:menu breadcrumb breadcrumbConfig %}
        {% if notFirstLevel %}
        <h1>{%defer page.title%}</h1>
        {% endif %}
        {%raw __layout.content%}
        <div id="form-box"></div>
    </main>
</div>
<footer>
    <?php $context['compactDocumentsConfig'] = ['compact' => true]; ?>
    {% component vasoft:forum.documents default compactDocumentsConfig %}
    2026, JokeForum
    <button id="themeBtn" class="btn btn_secondary">🌙 Темная тема</button>
</footer>