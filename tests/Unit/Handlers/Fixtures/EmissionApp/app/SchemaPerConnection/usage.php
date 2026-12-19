<?php

declare(strict_types=1);

namespace SchemaPerConnectionFixture;

use SchemaPerConnectionFixture\Models\SubcontractAgreement;

/** @return array{int<0, max>, string} */
function readAgreement(SubcontractAgreement $agreement): array
{
    SubcontractAgreement::create(['version' => 1, 'status' => 'draft', 'nmae' => 'draft']);

    return [$agreement->version, $agreement->status];
}
