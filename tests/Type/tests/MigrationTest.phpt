--FILE--
<?php declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;

// Named-class form (legacy; still supported).
class CreateExampleTable extends Migration
{
    /**
     * Run the migrations.
     * @return void
     */
    public function up()
    {
        //
    }

    /**
     * Reverse the migrations.
     * @return void
     */
    public function down()
    {
        //
    }
}

// Laravel calls up() from outside, so a non-public one is an ordinary method.
class NonPublicMigration extends Migration
{
    protected function up()
    {
        return 1;
    }
}

// Anonymous-class form (Laravel 11+ default emitted by `php artisan make:migration`).
return new class extends Migration {
    /**
     * Run the migrations.
     * @return void
     */
    public function up()
    {
        //
    }

    /**
     * Reverse the migrations.
     * @return void
     */
    public function down()
    {
        //
    }
};
?>
--EXPECTF--
MissingReturnType on line %d: Method NonPublicMigration::up does not have a return type, expecting 1
