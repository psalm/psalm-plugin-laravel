<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;

\fwrite(\STDERR, "bootstrap/app.php included\n");

return Application::configure(basePath: \dirname(__DIR__))->create();
