function initializeE621TagsSettings() {
    const form = document.querySelector('#e621tags-admin-form');

    if (!form) {
        return;
    }

    const tokenField = form.querySelector('input[name="requesttoken"]');
    const requestToken = document.head.dataset.requesttoken;

    if (tokenField && requestToken) {
        tokenField.value = requestToken;
    }

    const normalTagsCheckbox = form.querySelector('#normal_tags_enabled');
    const groupCheckboxes = form.querySelectorAll('input[data-source][data-group]');
    const sourceCheckboxes = [
        form.querySelector('#e621_enabled'),
        form.querySelector('#e6ai_enabled'),
    ];

    function syncHiddenField(checkbox) {
        const hiddenField = form.querySelector(
            `input[type="hidden"][name="${checkbox.name}"]`
        );

        if (hiddenField) {
            hiddenField.value = checkbox.checked ? '1' : '0';
        }
    }

    function updateState() {
        groupCheckboxes.forEach((checkbox) => {
            const source = form.querySelector(`#${checkbox.dataset.source}_enabled`);
            const sourceEnabled = source && source.checked;
            const normalTagsEnabled = normalTagsCheckbox && normalTagsCheckbox.checked;
            checkbox.disabled = !sourceEnabled ||
                (checkbox.dataset.group !== 'rating' && !normalTagsEnabled);
            // Disabled inputs aren't submitted. Keep their saved values.
            syncHiddenField(checkbox);
        });
    }

    groupCheckboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', () => syncHiddenField(checkbox));
    });

    [...sourceCheckboxes, normalTagsCheckbox].forEach((checkbox) => {
        if (checkbox) {
            checkbox.addEventListener('change', updateState);
        }
    });

    form.addEventListener('submit', updateState);
    updateState();
    initializeE621TagsIssues();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeE621TagsSettings);
} else {
    initializeE621TagsSettings();
}

function initializeE621TagsIssues() {
    const section = document.querySelector('#e621tags-issues');
    if (!section) {
        return;
    }

    const rows = section.querySelector('#e621tags-issue-rows');
    const status = section.querySelector('#e621tags-issue-status');
    const selectionLabel = section.querySelector('#e621tags-issue-selection');
    const selectAllButton = section.querySelector('#e621tags-issue-select-all');
    const clearButton = section.querySelector('#e621tags-issue-clear');
    const reloadButton = section.querySelector('#e621tags-issue-reload');
    const recheckButton = section.querySelector('#e621tags-issue-recheck');
    const trashButton = section.querySelector('#e621tags-issue-trash');
    const moreButton = section.querySelector('#e621tags-issue-more');
    const items = new Map();
    const selected = new Set();
    const results = new Map();
    let next = '0';
    let busy = false;
    let trashEnabled = false;

    const outcomeLabels = {
        queued: 'Recheck queued. Refresh after the background job runs.',
        already_queued: 'A recheck is already queued.',
        invalid_filename: 'Still no recognizable post ID in the filename.',
        source_disabled: 'The source is disabled.',
        recheck_failed: 'Could not queue the recheck. Check the Nextcloud log.',
        changed: 'The issue changed; refresh the list.',
        not_accessible_or_changed: 'File unavailable in your source folders or moved; file kept.',
        not_permitted: 'No delete permission; file kept.',
        verification_failed: 'Could not verify the HTTP 404; file kept.',
        trash_unavailable: 'This storage could not move the file to trash.',
        trash_disabled: 'The trash bin is disabled.',
        failed: 'Trash move failed. Check the Nextcloud log.',
        moved_cleanup_failed: 'Moved to trash, but list cleanup failed. Check the Nextcloud log.',
    };

    async function request(url, options = {}) {
        const response = await fetch(url, {
            credentials: 'same-origin',
            ...options,
            headers: {
                'Accept': 'application/json',
                'requesttoken': document.head.dataset.requesttoken || window.OC?.requestToken || '',
                ...options.headers,
            },
        });

        if (!response.ok) {
            throw new Error('Request failed (HTTP ' + response.status + ').');
        }

        return response.json();
    }

    function updateControls() {
        selectAllButton.disabled = busy || (items.size === 0 && next === null);
        clearButton.disabled = busy || selected.size === 0;
        reloadButton.disabled = busy;
        recheckButton.disabled = busy || selected.size === 0;
        trashButton.disabled = busy || !trashEnabled || selected.size === 0;
        moreButton.hidden = next === null;
        moreButton.disabled = busy;
        selectionLabel.textContent = selected.size + ' selected · ' + items.size + ' loaded';
        rows.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => {
            checkbox.disabled = busy;
            checkbox.checked = selected.has(checkbox.value);
        });
    }

    function render() {
        rows.replaceChildren();

        for (const [fileId, item] of items) {
            const row = rows.insertRow();
            const check = document.createElement('input');
            check.type = 'checkbox';
            check.value = fileId;
            check.checked = selected.has(fileId);
            check.setAttribute('aria-label', 'Select file ' + fileId);
            check.addEventListener('change', () => {
                if (check.checked) {
                    selected.add(fileId);
                } else {
                    selected.delete(fileId);
                }
                updateControls();
            });
            row.insertCell().append(check);

            const path = row.insertCell();
            path.className = 'e621tags-issue-path';
            path.append(document.createTextNode(item.path));
            const id = document.createElement('small');
            id.textContent = 'File ID: ' + fileId;
            path.append(id);

            row.insertCell().textContent = item.source === 'e6ai' ? 'Floofgens' : 'e621';
            const issue = row.insertCell();
            issue.textContent = item.reason === 'invalid_filename'
                ? 'No recognizable post ID in filename'
                : 'HTTP 404 · Post ' + item.post_id;

            if (results.has(fileId)) {
                const result = document.createElement('small');
                result.className = 'e621tags-issue-result';
                result.textContent = results.get(fileId);
                path.append(result);
            }

            row.insertCell().textContent = new Date(item.reported_at * 1000).toLocaleString();
        }

        updateControls();
    }

    async function loadPage() {
        if (next === null) {
            return;
        }

        const url = new URL(section.dataset.listUrl, window.location.origin);
        url.searchParams.set('after', next);
        const data = await request(url);
        trashEnabled = data.trashEnabled;

        for (const item of data.items) {
            items.set(item.file_id, item);
        }

        next = data.next;
    }

    async function withBusy(action) {
        if (busy) {
            return;
        }

        busy = true;
        updateControls();

        try {
            await action();
        } catch (error) {
            status.textContent = error.message || 'An unexpected error occurred.';
        } finally {
            busy = false;
            render();
        }
    }

    async function refresh() {
        items.clear();
        selected.clear();
        results.clear();
        next = '0';
        await loadPage();
        status.textContent = !trashEnabled
            ? 'The Nextcloud trash bin is disabled. Rechecking is still available.'
            : (items.size === 0 ? 'No reported files.' : 'Review or recheck the reported files.');
    }

    moreButton.addEventListener('click', () => withBusy(loadPage));
    reloadButton.addEventListener('click', () => withBusy(refresh));
    clearButton.addEventListener('click', () => {
        selected.clear();
        updateControls();
    });

    selectAllButton.addEventListener('click', () => withBusy(async () => {
        status.textContent = 'Loading all reported files…';

        while (next !== null) {
            await loadPage();
        }

        for (const fileId of items.keys()) {
            selected.add(fileId);
        }

        status.textContent = selected.size + ' files selected.';
    }));

    function getSelection() {
        return [...selected].map((fileId) => ({
            file_id: fileId,
            revision: items.get(fileId).revision,
        }));
    }

    async function processSelection(url, selection, recheck) {
        let completed = 0;
        let resolved = 0;
        let failed = 0;

        for (let index = 0; index < selection.length; index += 5) {
            status.textContent = 'Processing ' + Math.min(index + 5, selection.length) + ' of ' + selection.length + '…';
            const data = await request(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ selection: selection.slice(index, index + 5) }),
            });

            for (const result of data.results) {
                selected.delete(result.file_id);

                if (result.status === 'moved') {
                    completed++;
                    items.delete(result.file_id);
                } else if (result.status === 'resolved' || result.status === 'gone') {
                    resolved++;
                    items.delete(result.file_id);
                } else {
                    if (result.status === 'queued' || result.status === 'already_queued') {
                        completed++;
                    } else {
                        failed++;
                    }
                    results.set(result.file_id, outcomeLabels[result.status] || 'Operation could not be completed.');
                }
            }
        }

        status.textContent = completed + (recheck ? ' rechecks queued' : ' moved to trash') +
            ' · ' + resolved + ' no longer listed · ' + failed + ' require attention.' +
            (recheck ? ' Refresh after the background jobs have run.' : '');
    }

    recheckButton.addEventListener('click', () => {
        const selection = getSelection();
        if (selection.length > 0) {
            withBusy(() => processSelection(section.dataset.recheckUrl, selection, true));
        }
    });

    trashButton.addEventListener('click', () => {
        const selection = getSelection();

        if (selection.length === 0 || !window.confirm(
            'Move ' + selection.length + ' selected file(s) to the Nextcloud trash bin? ' +
            'Only files that still match the reported issue will be moved.'
        )) {
            return;
        }

        withBusy(() => processSelection(section.dataset.trashUrl, selection, false));
    });

    withBusy(refresh);
}
