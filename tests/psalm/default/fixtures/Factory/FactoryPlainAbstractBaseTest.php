<?php declare(strict_types=1);

namespace App\Models {
    use Illuminate\Database\Eloquent\Model;

    final class Alpha extends Model
    {
    }

    final class Beta extends Model
    {
    }
}

namespace Database\Factories {
    use Illuminate\Database\Eloquent\Factories\Factory;

    /**
     * The common house base: abstract, no docblock, no `@extends`. `TModel` has no default, so Psalm reports
     * the base itself, once; the leaves below extend a class that has no templates and report nothing.
     */
    abstract class BaseFactory extends Factory // error: MissingTemplateParam "Database\Factories\BaseFactory has missing template params when extending Illuminate\Database\Eloquent\Factories\Factory, expecting at least 1"
    {
    }

    /**
     * Resolvable by the `Database\Factories\AlphaFactory` -> `App\Models\Alpha` convention, but
     * FactoryModelBindingHandler only binds a leaf whose DIRECT parent is `Factory` (the #677 abstract-base
     * guard), so the leaf keeps the base's unbound `Model` and the count default's union.
     */
    final class AlphaFactory extends BaseFactory
    {
        /** @return array<string, mixed> */
        #[\Override]
        public function definition(): array
        {
            return [];
        }
    }

    /** `$model` does not change that: the guard skips every leaf behind an abstract base. */
    final class GammaFactory extends BaseFactory
    {
        protected $model = \App\Models\Beta::class;

        /** @return array<string, mixed> */
        #[\Override]
        public function definition(): array
        {
            return [];
        }
    }

    /** No `$model` and no convention match: the same unbound result. */
    final class OrphanFactory extends BaseFactory
    {
        /** @return array<string, mixed> */
        #[\Override]
        public function definition(): array
        {
            return [];
        }
    }
}

namespace App\Sandbox\PlainAbstractBase {
    use Database\Factories\AlphaFactory;
    use Database\Factories\GammaFactory;
    use Database\Factories\OrphanFactory;

    $_alphaMake = (new AlphaFactory())->make();
                                                                                     \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Model', $_alphaMake);;

    $_alphaCreate = (new AlphaFactory())->create();
                                                                                       \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Model', $_alphaCreate);;

    $_gammaMake = (new GammaFactory())->make();
                                                                                     \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Model', $_gammaMake);;

    $_gammaCreate = (new GammaFactory())->create();
                                                                                       \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Model', $_gammaCreate);;

    $_orphanMake = (new OrphanFactory())->make();
                                                                                      \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Model', $_orphanMake);;

    $_orphanCreate = (new OrphanFactory())->create();
                                                                                        \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Model', $_orphanCreate);;
}
?>
