document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.hostcheck').forEach(async (element) => {
        const published = element.dataset.published;

        if (published !== '1') {
            element.textContent = 'Unpublished';
            element.classList.add('text-muted');
            return;
        }

        const host = element.dataset.host;
        const url = `https://${host}/index.php?option=com_virtualdomains`;

        try {
            const response = await fetch(url);

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            let data = await response.json();

            // Legacy endpoint may return a JSON string
            if (typeof data === 'string') {
                data = JSON.parse(data);
            }

            if (host === data.hostname) {
                element.textContent = 'OK';
                element.classList.add('text-success');
            } else {
                element.textContent = "Redirection won't work!";
                element.classList.add('text-danger');
            }

            console.log(`${host} = ${data.hostname}`);
        } catch (error) {
            element.textContent = 'Foreign Host or redirection!';
            element.classList.add('text-danger');

            console.error(`Host check failed for ${host}`, error);
        }
    });
});