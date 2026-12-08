// Reload the selected session before any assignment/grade form can post stale hidden IDs.
(() => {
    const init = () => {
        const selector = document.getElementById('sessionid');
        if (!selector || !selector.form) return;
        selector.addEventListener('change', () => {
            document.querySelectorAll('form[method="post"] button[type="submit"]').forEach(button => {
                button.disabled = true;
            });
            selector.form.requestSubmit();
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
