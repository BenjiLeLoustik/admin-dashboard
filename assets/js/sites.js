// Fills the state of each site once the page is displayed: these checks use the network.
const ICONS = { good: '✓', warning: '!', critical: '×', unknown: '?' };

function show(cell, { level, label }) {
    const badge = document.createElement('span');
    badge.className = `badge ${level}`;
    badge.setAttribute('aria-hidden', 'true');
    badge.textContent = ICONS[level];

    const state = document.createElement('span');
    state.className = 'state';
    state.append(badge, label);
    cell.replaceChildren(state);
}

for (const element of document.querySelectorAll('[data-check]')) {
    const cells = element.querySelectorAll('[data-result]');

    fetch(element.dataset.check, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then((response) => (response.ok ? response.json() : Promise.reject(new Error(`HTTP ${response.status}`))))
        .then((results) => cells.forEach((cell) => show(cell, results[cell.dataset.result])))
        .catch(() => cells.forEach((cell) => show(cell, { level: 'unknown', label: 'Vérification impossible' })));
}
