<?php

declare(strict_types=1);

return [
    'defaults' => ['guard' => 'web', 'passwords' => 'admins'],

    'guards' => [
        'web' => ['driver' => 'session', 'provider' => 'admins'],
        'member' => ['driver' => 'session', 'provider' => 'members'],
    ],

    'providers' => [
        'admins' => ['driver' => 'eloquent', 'model' => RequestUserFixture\Admin::class],
        'members' => ['driver' => 'eloquent', 'model' => RequestUserFixture\Member::class],
    ],
];
