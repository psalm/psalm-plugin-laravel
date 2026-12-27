<?php

declare(strict_types=1);

use App\Registry;

echo \count(Registry::components());
echo App\SameFile::component();
