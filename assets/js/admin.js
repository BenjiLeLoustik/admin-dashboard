// Drawer of the sidebar on small screens.
const button = document.getElementById('menu-button');
const sidebar = document.getElementById('sidebar');

function toggle(open) {
    document.body.classList.toggle('menu-open', open);
    button.setAttribute('aria-expanded', String(open));
}

function close() {
    if (document.body.classList.contains('menu-open')) {
        toggle(false);
        button.focus();
    }
}

button.addEventListener('click', () => {
    toggle(true);
    sidebar.querySelector('a').focus();
});
document.getElementById('backdrop').addEventListener('click', close);
document.addEventListener('keydown', (event) => event.key === 'Escape' && close());
// Leaving the drawer with the keyboard closes it.
sidebar.addEventListener('focusout', (event) => {
    if (event.relatedTarget && !sidebar.contains(event.relatedTarget)) {
        toggle(false);
    }
});
matchMedia('(min-width: 56.01rem)').addEventListener('change', () => toggle(false));

// Dialogs: <button data-dialog="id"> opens, <button data-close> closes, as does Escape.
for (const opener of document.querySelectorAll('[data-dialog]')) {
    opener.addEventListener('click', () => document.getElementById(opener.dataset.dialog).showModal());
}

for (const closer of document.querySelectorAll('dialog [data-close]')) {
    closer.addEventListener('click', () => closer.closest('dialog').close());
}

// A form is sent only once, and its button says what is happening (data-busy).
document.addEventListener('submit', ({ target, submitter }) => {
    if (submitter && target.method === 'post') {
        // After the submission: a disabled button would not be sent
        setTimeout(() => {
            submitter.disabled = true;

            if (submitter.dataset.busy) {
                submitter.textContent = submitter.dataset.busy;
            }
        });
    }
});
// Page restored by the "back" button of the browser.
addEventListener('pageshow', (event) => {
    if (event.persisted) {
        location.reload();
    }
});
