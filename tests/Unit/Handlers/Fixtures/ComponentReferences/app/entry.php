<?php

declare(strict_types=1);

use App\View\Components;

// Without Blade analysis no tag names a component.
return [Components\Alert::class, Components\Panel::class, Components\DynamicName::class, Components\DynamicInclude::class];
