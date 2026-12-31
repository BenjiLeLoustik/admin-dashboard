const DELAY = 5000;
const panel = document.getElementById('status');
const stale = document.getElementById('stale');

async function refresh() {
    // A hidden tab does not poll: no useless load, and the session can expire.
    if (!document.hidden) {
        try {
            const response = await fetch(panel.dataset.url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                signal: AbortSignal.timeout(10000),
            });

            if (response.status === 401 || response.redirected) {
                location.reload();
                return;
            }

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            panel.innerHTML = await response.text();
            stale.hidden = true;
        } catch {
            stale.hidden = false;
        }
    }

    setTimeout(refresh, DELAY);
}

setTimeout(refresh, DELAY);
