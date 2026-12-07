--FILE--
<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

// Migration itself is CLI-only like its subclasses, so overriding its methods is not reported.
final class TenantMigration extends Migration
{
    #[\Override]
    public function getConnection(): ?string
    {
        return 'tenant';
    }

    #[\Override]
    public function shouldRun(): bool
    {
        return true;
    }
}
?>
--EXPECTF--
