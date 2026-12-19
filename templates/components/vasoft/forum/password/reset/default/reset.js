(() => {
    const fragment = location.hash;
    if (fragment) {
        history.replaceState(null, '', location.pathname + location.search);
    }
    if (/^#[0-9a-f]{64}$/.test(fragment)) {
        const field = document.getElementById('reset-code');
        if (field) {
            field.value = fragment.slice(1);
        }
    }
})();
