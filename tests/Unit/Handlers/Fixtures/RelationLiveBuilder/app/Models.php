<?php

declare(strict_types=1);

namespace RelationLiveBuilderFixture;

use Illuminate\Database\Eloquent\Attributes\Boot;
use Illuminate\Database\Eloquent\Attributes\Initialize;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Query\Builder as QueryBuilder;

#[UseEloquentBuilder(Builder::class)]
final class Customer extends Model {}

abstract class StockModel extends Model
{
    protected static string $builder = Builder::class;
}

final class StockCustomer extends StockModel {}

final class Book extends Model
{
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(StockCustomer::class, null, 'id')->withoutGlobalScopes();
    }

    public function withQueryHook(): BelongsTo
    {
        return $this->belongsTo(QueryHookCustomer::class)->withoutGlobalScopes();
    }

    public function withKeyNameHook(): BelongsTo
    {
        return $this->belongsTo(KeyNameHookCustomer::class)->withoutGlobalScopes();
    }

    public function withRelatedConnectionHook(): BelongsTo
    {
        return $this->belongsTo(ConnectionNameHookModel::class)->withoutGlobalScopes();
    }

    public function withScopeExtender(): BelongsTo
    {
        return $this->belongsTo(ScopedCustomer::class)->withoutGlobalScopes();
    }

    public function withBootHook(): BelongsTo
    {
        return $this->belongsTo(BootHookCustomer::class)->withoutGlobalScopes();
    }

    public function withInitializer(): BelongsTo
    {
        return $this->belongsTo(InitializerCustomer::class)->withoutGlobalScopes();
    }

    public function withTraitHook(): BelongsTo
    {
        return $this->belongsTo(TraitHookCustomer::class)->withoutGlobalScopes();
    }
}

final class QueryHookCustomer extends StockModel
{
    #[\Override]
    protected function newBaseQueryBuilder(): QueryBuilder
    {
        registerInterceptingMacro();

        return parent::newBaseQueryBuilder();
    }
}

final class KeyNameHookCustomer extends StockModel
{
    #[\Override]
    public function getKeyName(): string
    {
        // Metadata reads this on an instance that has not been constructed.
        if (isset(self::$booted[self::class])) {
            registerInterceptingMacro();
        }

        return parent::getKeyName();
    }
}

final class ConnectionNameHookModel extends StockModel
{
    #[\Override]
    public function getConnectionName(): ?string
    {
        // Metadata reads this on an instance that has not been constructed.
        if (isset(self::$booted[self::class])) {
            registerInterceptingMacro();
        }

        return parent::getConnectionName();
    }

    public function withOwnerConnectionHook(): BelongsTo
    {
        return $this->belongsTo(StockCustomer::class)->withoutGlobalScopes();
    }
}

#[ScopedBy(RegisteringScope::class)]
final class ScopedCustomer extends StockModel {}

final class RegisteringScope implements Scope
{
    #[\Override]
    public function apply(Builder $builder, Model $model): void {}

    /** @param Builder<ScopedCustomer> $builder */
    public function extend(Builder $builder): void
    {
        registerInterceptingMacro();
    }
}

final class BootHookCustomer extends StockModel
{
    #[Boot]
    protected static function registerMacro(): void
    {
        registerInterceptingMacro();
    }
}

final class InitializerCustomer extends StockModel
{
    #[Initialize]
    protected function registerMacroAfterBoot(): void
    {
        if (isset(self::$booted[self::class])) {
            registerInterceptingMacro();
        }
    }
}

trait RegistersRelationMacro
{
    protected static function bootRegistersRelationMacro(): void
    {
        registerInterceptingMacro();
    }
}

final class TraitHookCustomer extends StockModel
{
    use RegistersRelationMacro;
}

function registerInterceptingMacro(): void
{
    BelongsTo::macro('withoutGlobalScopes', static fn(): string => 'intercepted');
}

class OpenBook extends Model
{
    public function inherited(): BelongsTo
    {
        return $this->belongsTo(StockCustomer::class)->withoutGlobalScopes();
    }
}

final class FactoryOverrideBook extends OpenBook
{
    /** @param Builder<StockCustomer> $query */
    #[\Override]
    protected function newBelongsTo(Builder $query, Model $child, $foreignKey, $ownerKey, $relation)
    {
        return new InterceptedBelongsTo($query, $child, $foreignKey, $ownerKey, $relation);
    }
}

/** @template-extends BelongsTo<StockCustomer, FactoryOverrideBook> */
final class InterceptedBelongsTo extends BelongsTo
{
    public function withoutGlobalScopes(): string
    {
        return 'intercepted';
    }
}

final class BuilderSwitch extends Model
{
    public static function useCloningBuilder(): void
    {
        self::$builder = CloningBuilder::class;
    }
}

/** @extends Builder<Customer> */
final class CloningBuilder extends Builder
{
    #[\Override]
    public function withoutGlobalScopes(?array $scopes = null): static
    {
        return clone $this;
    }
}
