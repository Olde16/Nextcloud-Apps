<?php

declare(strict_types=1);

script('e621tags', 'admin');
style('e621tags', 'admin');

$sources = [
    'e621' => [
        'label' => 'e621',
        'usernameKey' => 'username',
        'usernameField' => 'username',
        'tokenKey' => 'token_configured',
        'tokenField' => 'token',
        'clearField' => 'clearE621Token',
        'artistGroup' => 'artist',
    ],
    'e6ai' => [
        'label' => 'Floofgens',
        'usernameKey' => 'e6ai_username',
        'usernameField' => 'e6aiUsername',
        'tokenKey' => 'e6ai_token_configured',
        'tokenField' => 'e6aiToken',
        'clearField' => 'clearE6aiToken',
        'artistGroup' => 'director',
    ],
];
?>

<div class="section e621tags-admin">
    <div class="e621tags-header">
        <h2>Tagging App for e621 &amp; Floofgens</h2>
        <p>
            Configure e621 &amp; Floofgens tagging and access.
        </p>
    </div>

    <form
        id="e621tags-admin-form"
        method="post"
        action="<?php p($_['save_url']); ?>"
    >
        <input
            type="hidden"
            name="requesttoken"
            value=""
        >

        <div class="e621tags-grid">

            <section class="e621tags-card e621tags-card-wide">
                <div class="e621tags-card-header">
                    <div>
                        <h3>General Settings</h3>
                        <p>
                            Global settings for tag processing.
                        </p>
                    </div>
                </div>

                <div class="e621tags-setting">
                    <div class="e621tags-setting-text">
                        <strong>Standard Tags</strong>
                        <span>
                            Activate or deactivate all describing
                            Tag-Groups of both APIs.
                        </span>
                    </div>

                    <input
                        type="hidden"
                        name="normalTagsEnabled"
                        value="0"
                    >

                    <label class="e621tags-switch">
                        <input
                            type="checkbox"
                            id="normal_tags_enabled"
                            aria-label="Standard tags"
                            name="normalTagsEnabled"
                            value="1"
                            <?php if ($_['normal_tags_enabled']) { ?>checked<?php } ?>
                        >
                        <span class="e621tags-switch-slider"></span>
                    </label>
                </div>

                <div class="e621tags-setting">
                    <div class="e621tags-setting-text">
                        <strong>Batch-Size</strong>
                        <span>
                            Maximum number of files processed per scan-job.
                        </span>
                    </div>

                    <input
                        type="number"
                        id="batch_size"
                        aria-label="Batch size"
                        required
                        name="batchSize"
                        value="<?php p($_['batch_size']); ?>"
                        min="1"
                        max="100"
                        step="1"
                        class="e621tags-number"
                    >
                </div>

                <div class="e621tags-info">
                    <strong>Marker-Tag</strong>
                    <span>
                        „Tagged by e621TagSystem“ is appended to every file that is processed.
                    </span>
                </div>
            </section>

            <?php foreach ($sources as $source => $settings) { ?>
                <section class="e621tags-card">
                    <div class="e621tags-card-header">
                        <h3><?php p($settings['label']); ?></h3>
                        <p><?php p($settings['label']); ?> tags and login data.</p>
                    </div>

                    <div class="e621tags-api-switch">
                        <input type="hidden" name="<?php p($source . 'Enabled'); ?>" value="0">
                        <label class="e621tags-switch-label">
                            <input
                                type="checkbox"
                                id="<?php p($source . '_enabled'); ?>"
                                name="<?php p($source . 'Enabled'); ?>"
                                value="1"
                                <?php if ($_[$source . '_enabled']) { ?>checked<?php } ?>
                            >
                            <span><?php p($settings['label']); ?> processing enabled</span>
                        </label>
                    </div>

                    <div class="e621tags-fields">
                        <label for="<?php p($source . '_username'); ?>">
                            <?php p($settings['label']); ?> Username
                        </label>
                        <input
                            type="text"
                            id="<?php p($source . '_username'); ?>"
                            name="<?php p($settings['usernameField']); ?>"
                            value="<?php p($_[$settings['usernameKey']]); ?>"
                            autocomplete="username"
                            class="e621tags-input"
                        >

                        <label for="<?php p($source . '_token'); ?>">
                            <?php p($settings['label']); ?> API Token
                        </label>
                        <input
                            type="password"
                            id="<?php p($source . '_token'); ?>"
                            name="<?php p($settings['tokenField']); ?>"
                            autocomplete="new-password"
                            aria-describedby="<?php p($source . '_token_status'); ?>"
                            class="e621tags-input"
                        >
                        <?php if ($source === 'e6ai') { ?>
                            <small>Use your Floofgens account and API key, not your former e6AI login.</small>
                        <?php } ?>
                        <small id="<?php p($source . '_token_status'); ?>">
                            <?php p($_[$settings['tokenKey']]
                                ? 'Token saved. Leave blank to keep it.'
                                : 'No API token saved.'); ?>
                        </small>
                        <?php if ($_[$settings['tokenKey']]) { ?>
                            <label class="e621tags-switch-label">
                                <input
                                    type="checkbox"
                                    name="<?php p($settings['clearField']); ?>"
                                    value="1"
                                >
                                Clear saved API token
                            </label>
                        <?php } ?>
                    </div>

                    <div class="e621tags-group">
                        <h4>Tag-Groups</h4>
                        <div class="e621tags-option-list">
                            <?php foreach ([
                                'general',
                                $settings['artistGroup'],
                                'character',
                                'copyright',
                                'species',
                                'invalid',
                                'lore',
                                'meta',
                                'rating',
                            ] as $group) {
                                $id = $source . '_' . $group;
                                $name = $source . ucfirst($group);
                                ?>
                                <div class="e621tags-option<?php if ($group === 'rating') { ?> e621tags-option-rating<?php } ?>">
                                    <span><?php p(ucfirst($group)); ?></span>
                                    <input type="hidden" name="<?php p($name); ?>" value="0">
                                    <label class="e621tags-switch">
                                        <input
                                            type="checkbox"
                                            id="<?php p($id); ?>"
                                            name="<?php p($name); ?>"
                                            aria-label="<?php p($settings['label'] . ' ' . ucfirst($group)); ?>"
                                            data-source="<?php p($source); ?>"
                                            data-group="<?php p($group); ?>"
                                            value="1"
                                            <?php if ($_[$id]) { ?>checked<?php } ?>
                                        >
                                        <span class="e621tags-switch-slider"></span>
                                    </label>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                </section>
            <?php } ?>
        </div>

        <div class="e621tags-actions">
            <button
                type="submit"
                class="primary"
            >
                Save Settings
            </button>
        </div>
    </form>

    <section
        id="e621tags-issues"
        class="e621tags-card e621tags-issues"
        data-list-url="<?php p($_['issues_url']); ?>"
        data-recheck-url="<?php p($_['issues_recheck_url']); ?>"
        data-trash-url="<?php p($_['issues_trash_url']); ?>"
    >
        <div class="e621tags-card-header">
            <h3>Files requiring attention</h3>
            <p>Unrecognized filenames and HTTP 404 responses. Selected files can be rechecked or moved to the Nextcloud trash bin.</p>
        </div>
        <div class="e621tags-issue-toolbar">
            <button type="button" id="e621tags-issue-select-all">Select all</button>
            <button type="button" id="e621tags-issue-clear">Clear selection</button>
            <button type="button" id="e621tags-issue-reload">Refresh</button>
            <button type="button" id="e621tags-issue-recheck" disabled>Recheck selected</button>
            <button type="button" id="e621tags-issue-trash" class="danger" disabled>Move selected to trash</button>
            <span id="e621tags-issue-selection" aria-live="polite"></span>
        </div>
        <p id="e621tags-issue-status" role="status" aria-live="polite"></p>
        <div class="e621tags-issue-table-wrap">
            <table class="e621tags-issue-table">
                <thead>
                    <tr>
                        <th scope="col">Select</th>
                        <th scope="col">File / path</th>
                        <th scope="col">Source</th>
                        <th scope="col">Issue</th>
                        <th scope="col">Reported</th>
                    </tr>
                </thead>
                <tbody id="e621tags-issue-rows"></tbody>
            </table>
        </div>
        <button type="button" id="e621tags-issue-more" hidden>Load more</button>
    </section>
</div>
