if (/^#[0-9a-f]{64}$/.test(location.hash)) {
    const code = document.getElementById('activation-code');
    if (code) {
        code.value = location.hash.slice(1);
        code.type = 'hidden';
        code.closest('label').hidden = true;
    }
    history.replaceState(null, '', location.pathname + location.search);
}
