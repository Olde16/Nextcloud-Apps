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
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeE621TagsSettings);
} else {
    initializeE621TagsSettings();
}
