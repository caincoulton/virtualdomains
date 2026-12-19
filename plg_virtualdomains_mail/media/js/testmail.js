document.addEventListener('DOMContentLoaded', () => {
    const button = document.getElementById('vd-mail-test');
    if (!button) {
        return;
    }

    const result = document.getElementById('vd-mail-test-result');
    const form = button.closest('form');
    button.addEventListener('click', async () => {
        const values = new FormData(form);
        const data = new FormData();
        data.append(button.dataset.token, '1');
        for (const name of ['mailfrom', 'fromname', 'replyto', 'replytoname', 'mailonline',
            'mailer', 'sendmail', 'smtphost', 'smtpport', 'smtpsecure', 'smtpauth', 'smtpuser', 'smtppass']) {
            const value = values.get(`jform[params][plugins][mail][${name}]`);
            if (value !== null) {
                data.append(`mail[${name}]`, value);
            }
        }

        button.disabled = true;
        result.textContent = '';
        result.className = '';
        try {
            const response = await fetch(button.dataset.url, { method: 'POST', body: data });
            const json = await response.json();
            if (!response.ok || !json.success || !json.data || !json.data[0] || !json.data[0].message) {
                throw new Error(json.message || button.dataset.error);
            }
            result.className = json.data[0].type === 'warning' ? 'alert alert-warning mt-3' : 'alert alert-success mt-3';
            result.textContent = json.data[0].message;
        } catch (error) {
            result.className = 'alert alert-danger mt-3';
            result.textContent = error.message || button.dataset.error;
        } finally {
            button.disabled = false;
        }
    });
});
