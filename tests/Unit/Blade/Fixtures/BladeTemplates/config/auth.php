<?php

declare(strict_types=1);

return [
    'defaults' => ['guard' => 'member', 'passwords' => 'members'],
    'guards' => [
        'member' => ['driver' => 'session', 'provider' => 'members'],
        'staff' => ['driver' => 'session', 'provider' => 'members'],
    ],
    'providers' => [
        'members' => ['driver' => 'eloquent', 'model' => Fx\User::class],
    ],
];
