const boot = window.eaGoogleBoot;
const text = boot.text;

document.addEventListener('click', async event => {
    const copy = event.target.closest('[data-ea-copy]');
    if (copy) {
        const input = document.getElementById('ea-google-url');
        try { await navigator.clipboard.writeText(input.value); copy.textContent = text.copied; }
        catch { input.focus(); input.select(); }
    }

    const button = event.target.closest('[data-ea-validate]');
    if (!button || button.disabled) return;
    const status = document.querySelector('[data-ea-status]');
    const results = document.querySelector('[data-ea-results]');
    button.disabled = true;
    status.textContent = text.checking;
    results.replaceChildren();
    try {
        const response = await fetch(boot.validate, {method:'POST', credentials:'same-origin', headers:{'Accept':'application/json','X-CSRF-TOKEN':boot.csrf}});
        const report = await response.json();
        if (!response.ok) throw new Error(report.message || text.failed);
        status.textContent = `${report.exported} ${text.exported}. ${report.skipped} ${text.skipped}. ${report.warnings} ${text.warnings}.`;
        for (const issue of report.issues) {
            const card = document.createElement('article');
            card.className = 'ea-google-issue';
            const link = document.createElement('a');
            link.href = boot.edit.replace('__ID__', issue.parent_id);
            link.textContent = issue.sku;
            card.append(link);
            const list = document.createElement('ul');
            for (const [type, messages] of [['error',issue.errors],['warning',issue.warnings]]) {
                for (const message of messages) {
                    const item = document.createElement('li');
                    item.className = `ea-google-${type}`;
                    item.textContent = `${type === 'error' ? text.blocked : text.warning}: ${text[message] || message}`;
                    list.append(item);
                }
            }
            card.append(list);
            results.append(card);
        }
    } catch (error) {
        status.textContent = error.message || text.failed;
    } finally {
        button.disabled = false;
    }
});
