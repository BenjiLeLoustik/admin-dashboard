// Follows the log of a running operation, then reloads the page to display its result.
const log = document.getElementById('log');

async function follow() {
    try {
        const response = await fetch(log.dataset.url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            signal: AbortSignal.timeout(10000),
        });

        if (response.status === 401) {
            location.reload();
            return;
        }

        if (response.ok) {
            const operation = await response.json();
            const atEnd = log.scrollHeight - log.scrollTop - log.clientHeight < 40;
            log.textContent = operation.log;

            if (atEnd) {
                log.scrollTop = log.scrollHeight;
            }

            // Started or finished: the state and the buttons of the page change
            if (operation.status !== log.dataset.status) {
                location.reload();
                return;
            }
        }
    } catch {
        // The administration may be updating itself: try again
    }

    setTimeout(follow, 1500);
}

follow();
