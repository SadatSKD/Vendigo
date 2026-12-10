import '../css/assistant.css';

const monu = document.getElementById('vendigo-monu');

if (monu) {
    const panel = monu.querySelector('.monu-panel');
    const launcher = monu.querySelector('[data-monu-launcher]');
    const refresh = monu.querySelector('[data-monu-refresh]');
    const close = monu.querySelector('[data-monu-close]');
    const messages = monu.querySelector('[data-monu-messages]');
    const suggestions = monu.querySelector('[data-monu-suggestions]');
    const form = monu.querySelector('[data-monu-form]');
    const input = monu.querySelector('[data-monu-input]');
    const send = monu.querySelector('[data-monu-send]');
    const identityKey = 'vendigo_monu_identity';
    const historyKey = 'vendigo_monu_chat';
    let chat = [];
    let busy = false;
    let activeRequest = null;
    let chatVersion = 0;
    const greeting = { role: 'assistant', text: 'Hi! I am Vendigo Monu. Ask me about the app, a machine request, or where to find something.' };

    // A role or account switch must not show the previous person's chat.
    try {
        const identity = `${monu.dataset.monuRole}:${monu.dataset.monuIdentity}`;
        if (sessionStorage.getItem(identityKey) !== identity) sessionStorage.removeItem(historyKey);
        sessionStorage.setItem(identityKey, identity);
        const saved = JSON.parse(sessionStorage.getItem(historyKey) || 'null');
        if (saved && Array.isArray(saved.messages)) {
            chat = saved.messages.filter((item) => item && ['user', 'assistant'].includes(item.role)
                && typeof item.text === 'string').slice(-12);
        }
        if (saved?.open) panel.hidden = false;
    } catch { /* Private browsing can disable storage; chat still works on this page. */ }

    const safeUrl = (href) => {
        try {
            const url = new URL(href, window.location.origin);
            return url.origin === window.location.origin && ['http:', 'https:'].includes(url.protocol)
                ? `${url.pathname}${url.search}${url.hash}` : null;
        } catch { return null; }
    };

    const persist = () => {
        try { sessionStorage.setItem(historyKey, JSON.stringify({ messages: chat.slice(-12), open: !panel.hidden })); } catch { /* optional */ }
    };

    const append = (item) => {
        const row = document.createElement('div');
        row.className = `monu-message monu-message-${item.role}`;
        const body = document.createElement('p');
        body.textContent = item.text;
        row.append(body);
        if (item.role === 'assistant' && Array.isArray(item.links)) {
            const linkRow = document.createElement('div');
            linkRow.className = 'monu-links';
            item.links.slice(0, 3).forEach((link) => {
                if (typeof link?.label !== 'string') return;
                const href = safeUrl(link.url);
                if (!href) return;
                const anchor = document.createElement('a');
                anchor.href = href;
                anchor.textContent = `${link.label} ↗`;
                linkRow.append(anchor);
            });
            row.append(linkRow);
        }
        messages.append(row);
        messages.scrollTop = messages.scrollHeight;
    };

    if (chat.length === 0) {
        chat = [greeting];
    }
    chat.forEach(append);
    monu.classList.add('monu-ready');
    launcher.setAttribute('aria-expanded', String(!panel.hidden));

    const setOpen = (open) => {
        panel.hidden = !open;
        launcher.setAttribute('aria-expanded', String(open));
        launcher.setAttribute('aria-label', open ? 'Close Vendigo Monu chat' : 'Open Vendigo Monu chat');
        if (open) {
            input.focus();
            messages.scrollTop = messages.scrollHeight;
        } else launcher.focus();
        persist();
    };

    launcher.addEventListener('click', () => setOpen(panel.hidden));
    refresh.addEventListener('click', () => {
        // Discard the old exchange, including a reply that may still be loading.
        chatVersion++;
        activeRequest?.abort();
        activeRequest = null;
        busy = false;
        send.disabled = false;
        chat = [greeting];
        messages.replaceChildren();
        append(greeting);
        suggestions.hidden = false;
        input.value = '';
        persist();
        input.focus();
    });
    close.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !panel.hidden) setOpen(false);
    });

    const ask = async (question) => {
        const text = question.trim();
        if (busy || text.length < 2 || text.length > 1000) return;
        const requestVersion = chatVersion;
        const controller = new AbortController();
        activeRequest = controller;
        busy = true;
        send.disabled = true;
        input.value = '';
        suggestions.hidden = true;
        const previous = chat.slice(-6).map(({ role, text: turnText }) => ({ role, text: turnText }));
        const userTurn = { role: 'user', text };
        chat.push(userTurn);
        append(userTurn);
        persist();

        const waiting = { role: 'assistant', text: 'Monu is thinking…' };
        append(waiting);
        const waitingRow = messages.lastElementChild;

        try {
            const response = await fetch(monu.dataset.monuEndpoint, {
                method: 'POST',
                signal: controller.signal,
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': monu.dataset.monuCsrf },
                body: JSON.stringify({ message: text, history: previous, page: monu.dataset.monuPage }),
            });
            if (!response.ok) {
                if (response.status === 419) throw new Error('This page expired. Refresh it and try again.');
                if (response.status === 429) throw new Error('Monu is busy. Please try again in a minute.');
                throw new Error('Monu cannot answer right now. Please try again.');
            }
            const answer = await response.json();
            if (requestVersion !== chatVersion) return;
            if (typeof answer.answer !== 'string') throw new Error('Monu could not read that answer. Please try again.');
            const assistantTurn = { role: 'assistant', text: answer.answer, links: answer.links || [] };
            chat.push(assistantTurn);
            waitingRow.remove();
            append(assistantTurn);
            persist();
        } catch (error) {
            if (requestVersion !== chatVersion) return;
            waitingRow.remove();
            append({ role: 'assistant', text: error.message || 'Monu is unavailable. Please try again.' });
        } finally {
            if (requestVersion !== chatVersion) return;
            activeRequest = null;
            busy = false;
            send.disabled = false;
            input.focus();
        }
    };

    form.addEventListener('submit', (event) => { event.preventDefault(); void ask(input.value); });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) { event.preventDefault(); void ask(input.value); }
    });
    suggestions.querySelectorAll('[data-monu-suggest]').forEach((button) => {
        button.addEventListener('click', () => { setOpen(true); void ask(button.dataset.monuSuggest); });
    });
}
