<?php

declare(strict_types=1);

// Only the plugin knows the class of the service: InvalidArgument with it, MixedArgument without it.
echo \strlen(app('files'));
