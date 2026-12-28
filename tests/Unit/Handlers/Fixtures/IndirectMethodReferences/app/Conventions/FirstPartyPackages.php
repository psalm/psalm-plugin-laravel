<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Conventions;

use Illuminate\Database\Eloquent\Model;
use Laravel\Ai\Contracts\Tool as AiTool;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;
use Laravel\Jetstream\Contracts\DeletesUsers;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Resource;
use Laravel\Mcp\Server\Tool;
use Laravel\Scout\Searchable;

final class CreateNewUser implements CreatesNewUsers
{
    public function __construct(private readonly InjectedIntoFortify $readByCreate) {}

    public function create(): InjectedIntoFortify
    {
        return $this->readByCreate;
    }

    public function unusedActionHelper(): void {}
}

final class InjectedIntoFortify
{
    public function __construct() {}
}

final class ResetUserPassword implements ResetsUserPasswords
{
    public function reset(): void {}
}

final class UpdateUserPassword implements UpdatesUserPasswords
{
    public function update(): void {}
}

final class UpdateProfile implements UpdatesUserProfileInformation
{
    public function update(): void {}
}

final class DeleteUser implements DeletesUsers
{
    public function delete(): void {}
}

final class SearchableModel extends Model
{
    use Searchable;

    /** @return array<string, string> */
    public function toSearchableArray(): array
    {
        return [];
    }

    public function searchableAs(): string
    {
        return 'models';
    }

    public function shouldBeSearchable(): bool
    {
        return true;
    }

    public function searchIndexShouldBeUpdated(): bool
    {
        return true;
    }

    public function getScoutKey(): int
    {
        return 1;
    }

    public function getScoutKeyName(): string
    {
        return 'id';
    }

    public function getScoutKeyType(): string
    {
        return 'int';
    }

    public function searchableUsing(): string
    {
        return 'engine';
    }

    public function makeSearchableUsing(): string
    {
        return 'collection';
    }

    public function wasSearchableBeforeUpdate(): bool
    {
        return true;
    }

    public function wasSearchableBeforeDelete(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    public function scoutMetadata(): array
    {
        return [];
    }

    public function unusedSearchHelper(): void {}
}

/** Scout's trait through a trait of the application. */
trait IndexedInSearch
{
    use Searchable;

    public function shouldBeSearchable(): bool
    {
        return true;
    }
}

final class ModelSearchableThroughTrait extends Model
{
    use IndexedInSearch;

    /** @return array<string, string> */
    public function toSearchableArray(): array
    {
        return [];
    }

    public function unusedSearchHelper(): void {}
}

final class UnindexedModel extends Model
{
    /** @return array<string, string> */
    public function toSearchableArray(): array
    {
        return [];
    }
}

final class HookedMcpTool extends Tool
{
    public function __construct(private readonly InjectedIntoMcpConstructor $readByHandle) {}

    public function handle(InjectedIntoMcpHandle $dependency): InjectedIntoMcpConstructor
    {
        \assert(\is_object($dependency));

        return $this->readByHandle;
    }

    public function shouldRegister(InjectedIntoShouldRegister $dependency): bool
    {
        return \is_object($dependency);
    }

    public function unusedToolHelper(): void {}
}

final class HookedMcpResource extends Resource
{
    public function handle(): string
    {
        return 'resource';
    }
}

final class HookedMcpPrompt extends Prompt
{
    public function handle(): string
    {
        return 'prompt';
    }
}

final class InjectedIntoMcpConstructor
{
    public function __construct() {}
}

final class InjectedIntoMcpHandle
{
    public function __construct() {}
}

final class InjectedIntoShouldRegister
{
    public function __construct() {}
}

final class NamedAiTool implements AiTool
{
    public function name(): string
    {
        return 'named';
    }
}

/** @return list<string> */
function consumeFirstPartyPackages(): array
{
    return [
        CreateNewUser::class,
        ResetUserPassword::class,
        UpdateUserPassword::class,
        UpdateProfile::class,
        DeleteUser::class,
        SearchableModel::class,
        ModelSearchableThroughTrait::class,
        UnindexedModel::class,
        HookedMcpTool::class,
        HookedMcpResource::class,
        HookedMcpPrompt::class,
        NamedAiTool::class,
    ];
}
