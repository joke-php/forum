{% if valid %}
<input type="hidden" name="release_id" value="{{release.id}}">
<input type="hidden" name="request_key" value="{{request_key}}">
<a href="{{release.privacy.url}}">{{release.privacy.title}}</a>
{% if rules %}
<a href="{{release.rules.url}}">{{release.rules.title}}</a>
<label><input type="checkbox" name="accept_rules" value="1" autocomplete="off" required>{{release.rules_label}}</label>
{% endif %}
{% if consent %}
<a href="{{release.consent.url}}">{{release.consent.title}}</a>
<label><input type="checkbox" name="grant_account" value="1" autocomplete="off" required>{{release.consent_label}}</label>
{% endif %}
{% endif %}
