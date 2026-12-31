// The latest lines are at the end of the file.
const log = document.getElementById('site-log');

if (log) {
    log.scrollTop = log.scrollHeight;
    document.getElementById('file').addEventListener('change', (event) => event.target.form.submit());
}
