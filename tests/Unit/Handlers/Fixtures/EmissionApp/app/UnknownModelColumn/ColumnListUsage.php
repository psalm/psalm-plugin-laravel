<?php

declare(strict_types=1);

namespace ColumnListFixture;

use ColumnListFixture\Models\SettingPost;
use ColumnListFixture\Models\TenantPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use KnownAttributeFixture\Models\Author;
use KnownAttributeFixture\Models\DynamicSchemaThing;
use KnownAttributeFixture\Models\KnownThing;
use KnownAttributeFixture\Models\Post;

/**
 * Literal `$columns` lists of Eloquent reads (#2346). A `typocol_` literal must be flagged, a
 * `silentcol_` literal sits on a shape the rule must decline.
 */
function issue_examples(): void
{
    Post::query()->findSole(1, ['id', 'typocol_findsole']);
    Post::findOr(1, ['typocol_findor'], static fn(): null => null);
    Post::query()->first(['typocol_first']);
}

function static_reads(): void
{
    KnownThing::find(1, ['typocol_find']);
    KnownThing::findOrFail(1, ['typocol_findorfail']);
    KnownThing::findOrNew(1, ['typocol_findornew']);
    KnownThing::findMany([1, 2], ['typocol_findmany']);
    KnownThing::firstOrFail(['typocol_firstorfail']);
    KnownThing::firstOr(['typocol_firstor'], static fn(): null => null);
    KnownThing::sole(['typocol_sole']);
    KnownThing::get(['typocol_staticget']);
    KnownThing::all(['typocol_all']);
}

function query_chains(): void
{
    KnownThing::query()->get(['name', 'typocol_get', 'email']);
    KnownThing::query()->paginate(15, ['typocol_paginate']);
    KnownThing::query()->simplePaginate(15, ['typocol_simplepaginate']);
    KnownThing::query()->cursorPaginate(15, ['typocol_cursorpaginate']);
    KnownThing::where('name', 'x')->whereIn('id', [1])->with([])->latest()->limit(5)->get(['typocol_chain']);
    KnownThing::query()->find(id: 1, columns: ['typocol_named']);
    KnownThing::query()->get([DB::raw('count(*) as silentcol_raw'), 'name as silentcol_alias', 'typocol_mixed']);
}

function global_scopes_do_not_silence_the_check(): void
{
    TenantPost::where('title', 'x')->get(['typocol_scoped']);
    TenantPost::withoutGlobalScopes()->where('title', 'x')->get(['typocol_unscoped']);
    TenantPost::withTrashed()->first(['typocol_softdeletes']);
}

/** @param list<string> $dynamic */
function silent_literal_shapes(array $dynamic, string $column): void
{
    KnownThing::query()->get(['*']);
    KnownThing::query()->get(['id', 'name', 'createdAt', 'updated_at']);
    KnownThing::query()->get(['known_things.*', 'known_things.silentcol_qualified', 'count(silentcol_function)']);
    KnownThing::query()->get(['name->silentcol_json_path']);
    KnownThing::query()->get(['key' => 'silentcol_keyed']);
    KnownThing::query()->get([...$dynamic, $column]);
    KnownThing::query()->get($dynamic);
    KnownThing::findOr(1, static fn(): null => null);
}

/** @param Builder<Post> $builder */
function silent_query_shapes(Builder $builder, Author $author, bool $flag): void
{
    Post::query()->join('authors', 'authors.id', '=', 'posts.author_id')->get(['silentcol_join']);
    Post::query()->from('posts_archive')->where('id', 1)->get(['silentcol_from']);
    Post::query()->select('id')->get(['silentcol_dead_after_select']);
    Post::query()->when($flag, static fn(Builder $q): Builder => $q->select('id'))->get(['silentcol_when']);
    Post::on('other')->get(['silentcol_unlisted_root']);
    DB::table('posts')->get(['silentcol_query_builder']);
    // A builder in a variable may already carry a join, a FROM or a select.
    $builder->where('title', 'x')->get(['silentcol_variable']);
    $author->posts()->get(['silentcol_relation']);
}

function silent_models(): void
{
    SettingPost::get(['silentcol_setting_key']);
    DynamicSchemaThing::query()->get(['silentcol_empty_schema']);
}
