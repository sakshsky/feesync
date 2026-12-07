(() => {
    const alert = document.getElementById('payment-alert');
    const refresh = document.getElementById('refresh-payments');
    async function poll() {
        if (!document.hidden) {
            try {
                const response = await fetch('/school/payment-alerts', {
                    headers: {Accept: 'application/json'}, cache: 'no-store'
                });
                if (response.ok) {
                    const {pending, latest, replies} = await response.json();
                    const changed = Number(pending) !== Number(alert.dataset.count)
                        || Number(replies) !== Number(alert.dataset.replies)
                        || (alert.dataset.latest !== '' && Number(latest) !== Number(alert.dataset.latest));
                    const message = changed ? 'Payment list updated. Awaiting confirmation: ' + pending + '.' : '';
                    if (alert.textContent !== message) alert.textContent = message;
                    refresh.hidden = !changed;
                }
            } catch {
                // The existing review list stays usable if the next poll must retry.
            }
        }
        window.setTimeout(poll, 15000);
    }
    window.setTimeout(poll, 15000);
})();
