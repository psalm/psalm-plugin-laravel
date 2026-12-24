<?php

declare(strict_types=1);

namespace BladeIssueRemapFixture;

/** The project-file control for the template `==` in `loose-equality.blade.php`: this one reports. */
final class LooseEquality
{
    public function is(string $q): bool
    {
        return $q == 'project-file';
    }
}
