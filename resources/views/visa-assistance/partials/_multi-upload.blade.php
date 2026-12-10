{{--
    Many files in one upload, for every Visa Assistance document form marked data-multi-upload (the Document
    Checklist, the signed agreement and the signed Acknowledgment). The agent picks any number of files at once (a
    bank statement scanned as 50+ pages); the page then sends them one at a time, each as the form's single "file",
    so no upload meets the server's per-request limits (20 files, 50 MB). It shows "Uploading 12 of 54", carries on
    past a file that is refused (too large, wrong type) and lists those at the end; once every file is in, the page
    reloads. Without JavaScript the form still posts its files[] (up to 20) the ordinary way.
--}}
<script>
    document.addEventListener('submit', async (event) => {
        const form = event.target.closest('form[data-multi-upload]');
        if (!form || form.dataset.uploading === '1') {
            if (form) event.preventDefault();
            return;
        }
        const input = form.querySelector('input[type=file][data-files]');
        const files = input ? Array.from(input.files) : [];
        if (!files.length) return; // the browser asks for a file (required)

        event.preventDefault();
        form.dataset.uploading = '1';
        const status = form.querySelector('[data-upload-status]');
        const buttons = form.querySelectorAll('button[type=submit]');
        buttons.forEach((button) => { button.disabled = true; button.classList.add('opacity-50'); });
        const say = (html, tone) => {
            if (!status) return;
            status.hidden = false;
            status.className = 'basis-full mt-2 text-[11px] font-semibold ' + ({ error: 'text-rose-700', done: 'text-emerald-700' }[tone] || 'text-navy-700');
            status.innerHTML = html;
        };
        const escape = (text) => String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const leaving = (e) => { e.preventDefault(); e.returnValue = ''; };
        window.addEventListener('beforeunload', leaving);

        const failed = [];
        let filed = 0;
        for (const [index, file] of files.entries()) {
            say(`Uploading ${index + 1} of ${files.length}: ${escape(file.name)}… Keep this page open.`);
            const data = new FormData(form);
            data.delete(input.name);
            data.delete('file');
            data.append('file', file, file.name);
            try {
                const response = await fetch(form.action, {
                    method: 'POST', body: data, credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (response.ok) { filed++; continue; }
                let message = response.status === 413 ? 'The file is too large for the server.' : `The server refused it (${response.status}).`;
                try {
                    const body = await response.json();
                    message = Object.values(body.errors || {})[0]?.[0] || body.message || message;
                } catch (e) { /* not JSON */ }
                failed.push({ name: file.name, message });
                // Signed out, or the file is locked: the rest would fail the same way.
                if ([401, 403, 419, 423].includes(response.status)) {
                    files.slice(index + 1).forEach((rest) => failed.push({ name: rest.name, message: 'Not sent: ' + message }));
                    break;
                }
            } catch (e) {
                failed.push({ name: file.name, message: 'The connection dropped.' });
            }
        }

        window.removeEventListener('beforeunload', leaving);
        if (!failed.length) {
            say(`${filed} ${filed === 1 ? 'file' : 'files'} filed. Refreshing…`, 'done');
            window.location.reload();
            return;
        }

        say(`${filed} of ${files.length} filed. Not filed:<ul class="mt-1 list-disc pl-4 font-normal">`
            + failed.map((f) => `<li><b>${escape(f.name)}</b>: ${escape(f.message)}</li>`).join('')
            + `</ul><button type="button" class="mt-1 underline" onclick="window.location.reload()">Refresh the page</button> to see what was filed, then upload the others again.`, 'error');
        delete form.dataset.uploading;
        buttons.forEach((button) => { button.disabled = false; button.classList.remove('opacity-50'); });
    });
</script>
