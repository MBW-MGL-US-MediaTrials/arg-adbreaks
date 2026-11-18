async function sendRequest(form, url, options, onSuccess) {
    const button = form.querySelector('[data-submit]');
    if (button.disabled) {
        return;
    }

    const status = form.querySelector('[data-response-status]');
    const output = form.querySelector('[data-response-json]');
    let httpStatus = '';
    button.disabled = true;
    form.setAttribute('aria-busy', 'true');
    status.setAttribute('role', 'status');
    status.textContent = 'Sending request...';
    output.textContent = '';

    try {
        const response = await fetch(url, {
            ...options,
            headers: { Accept: 'application/json', ...options.headers },
            cache: 'no-store',
        });
        httpStatus = `HTTP ${response.status} ${response.statusText}`.trim();
        status.textContent = httpStatus;
        const text = await response.text();
        output.textContent = text;
        let data;
        try {
            data = JSON.parse(text);
        } catch {
            throw new Error('The API response was not valid JSON. The raw body is shown below.');
        }
        output.textContent = JSON.stringify(data, null, 2);

        if (!response.ok) {
            status.textContent = `${httpStatus}. Request rejected; see the response below.`;
            status.setAttribute('role', 'alert');
            return;
        }

        onSuccess?.(data);
    } catch (error) {
        status.textContent = `${httpStatus ? `${httpStatus}. ` : ''}Request failed: ${error.message} Check the response or connection before trying again.`;
        status.setAttribute('role', 'alert');
    } finally {
        button.disabled = false;
        form.removeAttribute('aria-busy');
    }
}

const returnKey = (state) => `respondent-tool:return:${state}`;

export function initializeRespondentTool(root) {
    const intake = root.querySelector('[data-intake-form]');
    const stats = root.querySelector('[data-stats-form]');
    const preview = intake.querySelector('[data-payload-preview]');
    const entry = intake.querySelector('[data-entry-link]');
    const lookupField = stats.elements.namedItem('field');
    const lookupValue = stats.elements.namedItem('value');
    const browser = root.ownerDocument.defaultView;
    let lastCreated = null;

    const returnedState = root.dataset?.returnedState;
    const returned = returnedState ? browser.sessionStorage?.getItem(returnKey(returnedState)) : null;
    if (returned) {
        lastCreated = JSON.parse(returned);
        lookupValue.value = lastCreated[lookupField.value];
    }

    const value = (name) => intake.elements.namedItem(name).value;
    const payload = () => ({
        respondent_id: value('respondent_id'),
        ...(value('list') === '' ? {} : { list: value('list') }),
        test_cell: value('test_cell'),
        content_id: value('content_id'),
    });
    const updatePreview = () => {
        preview.textContent = JSON.stringify(payload(), null, 2);
    };
    intake.addEventListener('input', updatePreview);
    intake.addEventListener('change', updatePreview);
    browser.addEventListener('pageshow', () => {
        browser.setTimeout(updatePreview, 0);
    });
    updatePreview();

    intake.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (intake.querySelector('[data-submit]').disabled) {
            return;
        }

        const assignment = payload();
        const state = value('state');
        const body = JSON.stringify(assignment, null, 2);
        intake.querySelector('[data-request-json]').textContent = body;
        entry.hidden = true;
        entry.removeAttribute('href');
        await sendRequest(intake, intake.action, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body,
        }, (data) => {
            if (typeof data?.experience_id !== 'string') {
                throw new Error('The intake response is missing an experience_id.');
            }

            lastCreated = { respondent_id: assignment.respondent_id, experience_id: data.experience_id };
            browser.sessionStorage?.setItem(returnKey(state), JSON.stringify(lastCreated));
            const entryUrl = new URL(intake.dataset.entryUrl);
            entryUrl.searchParams.set('uuid', assignment.respondent_id);
            entryUrl.searchParams.set('state', state);
            entry.href = entryUrl.href;
            entry.hidden = false;
            lookupValue.value = lastCreated[lookupField.value];
        });
    });

    lookupField.addEventListener('change', () => {
        if (lastCreated) {
            lookupValue.value = lastCreated[lookupField.value];
        }
    });

    stats.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (stats.querySelector('[data-submit]').disabled) {
            return;
        }
        const url = new URL(stats.action);
        url.searchParams.set(lookupField.value, lookupValue.value);
        stats.querySelector('[data-request-json]').textContent = `GET ${url.href}`;
        await sendRequest(stats, url.href, { method: 'GET' });
    });
}
