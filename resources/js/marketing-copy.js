for (const control of document.querySelectorAll('[data-copy-source]')) {
    const source = document.getElementById(control.dataset.copySource);
    const feedback = document.getElementById(control.dataset.copyFeedback);
    const form = control instanceof HTMLFormElement ? control : null;
    const button = form ? form.querySelector('button[type="submit"]') : control;

    if (!source || !feedback || !button) continue;

    button.hidden = false;
    control.addEventListener(form ? 'submit' : 'click', async (event) => {
        event.preventDefault();
        const message = source.value ?? source.textContent;
        try {
            await navigator.clipboard.writeText(message);
        } catch {
            if (source.select) {
                source.focus();
                source.select();
            } else {
                const range = document.createRange();
                range.selectNodeContents(source);
                const selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
            }
            feedback.textContent = 'Teks dipilih. Gunakan perintah salin pada perangkat Anda.';
            return;
        }

        feedback.textContent = 'Teks disalin.';
        if (!form) return;

        try {
            const response = await fetch(form.action, {
                method: form.method,
                body: new FormData(form),
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) throw new Error('Unable to record copy');
        } catch {
            feedback.textContent = 'Teks disalin. Riwayat penggunaan belum tersimpan.';
        }
    });
}
