<?php

declare(strict_types=1);

return [
    'routes' => [
        [
            'name' => 'adminsettings#save',
            'url' => '/admin/settings',
            'verb' => 'POST',
        ],
        [
            'name' => 'issues#index',
            'url' => '/admin/issues',
            'verb' => 'GET',
        ],
        [
            'name' => 'issues#recheck',
            'url' => '/admin/issues/recheck',
            'verb' => 'POST',
        ],
        [
            'name' => 'issues#trash',
            'url' => '/admin/issues/trash',
            'verb' => 'POST',
        ],
    ],
];
