<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Fixtures\Models;

/**
 * Inherits `$connection` from its abstract base; table `subcontract_agreements` by convention.
 *
 * @internal fixture used by ModelMetadataRegistryTest
 */
final class SubcontractAgreement extends ConnectionBaseModel {}
