<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Blade;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Blade\ContractVar;
use Psalm\LaravelPlugin\Blade\ShadowManifest;
use Psalm\LaravelPlugin\Blade\ShadowResult;
use Psalm\LaravelPlugin\Blade\ViewDataContract;

#[CoversClass(ShadowManifest::class)]
final class ShadowManifestTest extends TestCase
{
    private string $shadowDir;

    private function emptyContract(): ViewDataContract
    {
        return new ViewDataContract([], false);
    }

    protected function setUp(): void
    {
        $this->shadowDir = \sys_get_temp_dir() . '/psalm-shadow-manifest-test-' . \getmypid();
        \mkdir($this->shadowDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $files = \glob($this->shadowDir . '/*');

        if ($files !== false) {
            foreach ($files as $file) {
                @\unlink($file);
            }
        }

        @\rmdir($this->shadowDir);
    }

    #[Test]
    public function prune_retires_superseded_metadata_without_unlinking_a_readers_generation(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $old = $manifest->store('/a.blade.php', 'old', 'compiled', new ShadowResult('<?php echo 1;', [1 => 1]), $this->emptyContract());
        $manifest->flush();
        $reader = new ShadowManifest($this->shadowDir);
        $reader->load();

        $new = $manifest->store('/a.blade.php', 'new', 'compiled', new ShadowResult('<?php echo 2;', [1 => 2]), $this->emptyContract());
        $manifest->prune(['/a.blade.php']);
        $manifest->flush();

        $reloaded = new ShadowManifest($this->shadowDir);
        $reloaded->load();
        $this->assertNull($reloaded->shadowEntry($old));
        $this->assertNotNull($reloaded->shadowEntry($new));
        $this->assertTrue($reader->isFresh('/a.blade.php', 'old'));
        $this->assertSame('<?php echo 1;', \file_get_contents($old));
    }

    #[Test]
    public function overlapping_writers_keep_each_generations_bytes_and_metadata_together(): void
    {
        $a = new ShadowManifest($this->shadowDir);
        $b = new ShadowManifest($this->shadowDir);
        $a->load();
        $b->load();
        $old = $a->store('/race.blade.php', 'old', 'compiled', new ShadowResult('<?php strlen([]);', [1 => 1]), $this->emptyContract());
        $new = $b->store('/race.blade.php', 'new', 'compiled', new ShadowResult("<?php strlen('ok');", [1 => 2]), $this->emptyContract());
        $b->flush();
        $a->flush();

        $reloaded = new ShadowManifest($this->shadowDir);
        $reloaded->load();
        $this->assertNotSame($old, $new);
        $this->assertSame('<?php strlen([]);', \file_get_contents($old));
        $this->assertSame("<?php strlen('ok');", \file_get_contents($new));
        $this->assertTrue($reloaded->isFresh('/race.blade.php', 'old'));
        $this->assertFalse($reloaded->isFresh('/race.blade.php', 'new'));
        $this->assertSame([1 => 1], $reloaded->shadowEntry($old)?->lineMap);
    }

    #[Test]
    public function load_tolerates_a_corrupt_manifest(): void
    {
        \file_put_contents($this->shadowDir . '/manifest.php', '<?php not valid php {{{');

        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();

        $this->assertFalse($manifest->isFresh('/x.blade.php', 'contents'));
    }

    #[Test]
    public function round_trip_compile_store_reload_fresh_and_edited(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();

        $manifest->store('/app/views/foo.blade.php', 'source v1', 'compiled', new ShadowResult('<?php ?>', [1 => 1]), $this->emptyContract());
        $manifest->flush();

        $reloaded = new ShadowManifest($this->shadowDir);
        $reloaded->load();

        $this->assertTrue($reloaded->isFresh('/app/views/foo.blade.php', 'source v1'));
        $this->assertFalse($reloaded->isFresh('/app/views/foo.blade.php', 'source v2 — edited'));
        $this->assertFalse($reloaded->isFresh('/app/views/never-stored.blade.php', 'source v1'));
    }

    /**
     * #1517: two manifests over the same directory that differ only in `$environment` (the
     * compiler-environment hash) must not consider each other's entries fresh — an application
     * whose Blade wiring changed between runs must recompile even though the template source did
     * not.
     */
    #[Test]
    public function a_different_environment_is_never_fresh_against_an_entry_written_with_another(): void
    {
        $manifest = new ShadowManifest($this->shadowDir, 'env-a');
        $manifest->load();

        $manifest->store('/app/views/foo.blade.php', 'source', 'compiled', new ShadowResult('<?php ?>', [1 => 1]), $this->emptyContract());
        $manifest->flush();

        $reloaded = new ShadowManifest($this->shadowDir, 'env-b');
        $reloaded->load();

        $this->assertFalse($reloaded->isFresh('/app/views/foo.blade.php', 'source'));
    }

    #[Test]
    public function not_fresh_when_the_shadow_file_was_deleted_out_from_under_the_manifest(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();

        $shadowPath = $manifest->store('/app/views/foo.blade.php', 'source v1', 'compiled', new ShadowResult('<?php ?>', [1 => 1]), $this->emptyContract());
        $manifest->flush();

        \unlink($shadowPath);

        $reloaded = new ShadowManifest($this->shadowDir);
        $reloaded->load();

        $this->assertFalse($reloaded->isFresh('/app/views/foo.blade.php', 'source v1'));
    }

    #[Test]
    public function the_line_map_and_suppressions_survive_a_reload(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();

        $shadowPath = $manifest->store(
            '/app/views/foo.blade.php',
            'source',
            'compiled',
            new ShadowResult('<?php ?>', [1 => 0, 2 => 4], [4 => ['UndefinedPropertyFetch']]),
            $this->emptyContract(),
        );
        $manifest->flush();

        // The remap reads both off the manifest for any template fresh enough to skip recompiling,
        // so a shape that does not survive `var_export` + `include` silently loses suppressions.
        $reloaded = new ShadowManifest($this->shadowDir);
        $reloaded->load();

        $entry = $reloaded->shadowEntry($shadowPath);

        $this->assertNotNull($entry);
        $this->assertSame('/app/views/foo.blade.php', $entry->templatePath);
        $this->assertSame([1 => 0, 2 => 4], $entry->lineMap);
        $this->assertSame([4 => ['UndefinedPropertyFetch']], $entry->suppressions);
    }

    #[Test]
    public function an_entry_written_by_an_older_shape_is_dropped_rather_than_half_read(): void
    {
        \file_put_contents(
            $this->shadowDir . '/manifest.php',
            "<?php\n\nreturn ['/shadow.php' => ['/a.blade.php', [1 => 1], null, 'hash']];\n",
        );

        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();

        $this->assertNull($manifest->shadowEntry('/shadow.php'));
        $this->assertFalse($manifest->isFresh('/a.blade.php', 'a'));
    }

    #[Test]
    public function the_template_contract_survives_a_reload(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();

        $shadowPath = $manifest->store(
            '/app/views/foo.blade.php',
            'source',
            'compiled',
            new ShadowResult('<?php ?>', []),
            new ViewDataContract(
                [
                    'user' => new ContractVar('user', '\App\Models\User', 3, false),
                    'title' => new ContractVar('title', 'mixed', 1, true),
                ],
                true,
            ),
        );
        $manifest->flush();

        // A template fresh enough to skip recompiling is never re-parsed, so a contract that does
        // not survive `var_export` + `include` silently stops validating that template's callers.
        $reloaded = new ShadowManifest($this->shadowDir);
        $reloaded->load();

        $contract = $reloaded->contractFor($shadowPath);

        $this->assertNotNull($contract);
        $this->assertTrue($contract->propsUnknown);
        $this->assertSame(['user', 'title'], \array_keys($contract->vars));
        $this->assertSame('\App\Models\User', $contract->vars['user']->typeString);
        $this->assertSame(3, $contract->vars['user']->declarationLine);
        $this->assertFalse($contract->vars['user']->optional);
        $this->assertTrue($contract->vars['title']->optional);
    }

    #[Test]
    public function the_read_set_and_the_data_includes_survive_a_reload(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();

        $shadowPath = $manifest->store(
            '/app/views/foo.blade.php',
            'source',
            'compiled',
            new ShadowResult('<?php ?>', []),
            new ViewDataContract([], false, ['name', 'title'], false),
            [['partial'], false],
        );
        $manifest->flush();

        // A template fresh enough to skip recompiling is never re-parsed, so a read set that does not
        // survive `var_export` + `include` reports every key its callers pass.
        $reloaded = new ShadowManifest($this->shadowDir);
        $reloaded->load();

        $contract = $reloaded->contractFor($shadowPath);

        $this->assertNotNull($contract);
        $this->assertSame(['name', 'title'], $contract->readVariables);
        $this->assertFalse($contract->readsUnknown);
        $this->assertSame([['partial'], false], $reloaded->dataIncludesFor($shadowPath));
    }

    /**
     * Flipping the rule on against a cache warmed while it was off must not leave every template
     * permanently "fresh with no data includes collected".
     */
    #[Test]
    public function an_entry_stored_without_data_includes_is_not_fresh_when_they_are_required(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();

        $manifest->store('/a.blade.php', 'a', 'compiled', new ShadowResult('<?php ?>', []), $this->emptyContract());
        $manifest->flush();

        $reloaded = new ShadowManifest($this->shadowDir);
        $reloaded->load();

        $this->assertTrue($reloaded->isFresh('/a.blade.php', 'a'));
        $this->assertFalse($reloaded->isFresh('/a.blade.php', 'a', ShadowManifest::SLOT_DATA_INCLUDES));
    }

    #[Test]
    public function a_given_compiled_hash_must_match_the_one_the_entry_was_built_from(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();

        $manifest->store('/a.blade.php', 'a', ShadowManifest::compiledHash('<?php echo 1;'), new ShadowResult('<?php ?>', []), $this->emptyContract());
        $manifest->flush();

        $reloaded = new ShadowManifest($this->shadowDir);
        $reloaded->load();

        $this->assertTrue($reloaded->isFresh('/a.blade.php', 'a', 0, ShadowManifest::compiledHash('<?php echo 1;')));
        $this->assertFalse($reloaded->isFresh('/a.blade.php', 'a', 0, ShadowManifest::compiledHash('<?php echo 2;')));
        $this->assertTrue($reloaded->isFresh('/a.blade.php', 'a'), 'without a hash, the fingerprint alone decides');
    }

    /** Every output of one source shares the shadow path: a run that wrote another one and died before flush() leaves this. */
    #[Test]
    public function an_entry_is_not_fresh_over_the_shadow_another_output_wrote(): void
    {
        $first = ShadowManifest::compiledHash('<?php echo 1;');
        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();
        $manifest->store('/a.blade.php', 'a', $first, new ShadowResult('<?php echo 1;', [1 => 1]), $this->emptyContract());
        $manifest->flush();

        $crashed = new ShadowManifest($this->shadowDir);
        $crashed->load();
        $crashed->store('/a.blade.php', 'a', ShadowManifest::compiledHash('<?php echo 2;'), new ShadowResult("<?php\necho 2;", [1 => 1, 2 => 1]), $this->emptyContract());

        $reloaded = new ShadowManifest($this->shadowDir);
        $reloaded->load();

        $this->assertFalse($reloaded->isFresh('/a.blade.php', 'a', 0, $first));
    }

    /** PHP's tokenizer reads `<?` as code only with `short_open_tag` on, so the same bytes give another read set. */
    #[Test]
    public function the_short_open_tag_setting_is_part_of_the_fingerprint(): void
    {
        $script = 'require ' . \var_export(\dirname(__DIR__, 3) . '/vendor/autoload.php', true) . '; echo (new \\'
            . ShadowManifest::class . '("/shadows"))->shadowPathFor("/a.blade.php", "<? echo \$name; ?>");';
        $paths = [];

        foreach (['0', '1'] as $setting) {
            $paths[] = \shell_exec(\escapeshellarg(\PHP_BINARY) . ' -d short_open_tag=' . $setting . ' -r ' . \escapeshellarg($script));
        }

        $this->assertStringStartsWith('/shadows/', (string) $paths[0]);
        $this->assertStringStartsWith('/shadows/', (string) $paths[1]);
        $this->assertNotSame($paths[0], $paths[1]);
    }

    #[Test]
    public function store_throws_and_leaves_a_pre_existing_shadow_untouched_when_the_directory_is_unwritable(): void
    {
        // Mode bits are a noop on Windows and a no-effect guard when running as root, so skip
        // there rather than false-pass (matches AddCommandTest::write_fails_and_preserves_error_when_tmp_cannot_be_written()).
        if (\DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('POSIX mode bits are required to force file_put_contents failure.');
        }

        if (\function_exists('posix_geteuid') && \posix_geteuid() === 0) {
            $this->markTestSkipped('Running as root bypasses directory write permissions.');
        }

        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();

        $templatePath = '/app/views/foo.blade.php';
        $shadowPath = $manifest->shadowPathFor($templatePath, 'source');

        // The pre-existing shadow file is directly writable; only CREATING a fresh file in
        // the directory is blocked. A non-atomic write truncates the existing file in place
        // and succeeds silently; the temp-then-rename pattern must fail up front instead,
        // before touching the file store() is about to replace.
        \file_put_contents($shadowPath, 'original');
        \chmod($this->shadowDir, 0o555);

        $thrown = null;

        try {
            $manifest->store($templatePath, 'source', 'compiled', new ShadowResult('<?php ?>', [1 => 1]), $this->emptyContract());
        } catch (\RuntimeException $runtimeException) {
            $thrown = $runtimeException;
        } finally {
            \chmod($this->shadowDir, 0o777);
        }

        $this->assertInstanceOf(\RuntimeException::class, $thrown);
        $this->assertSame('original', \file_get_contents($shadowPath));
        $this->assertSame([], \glob($this->shadowDir . '/*.tmp.*'));
        // The bare path is not actionable on its own; the OS's own reason (e.g. permission
        // denied) must be appended so this doesn't read the same as every other failure mode.
        $this->assertStringContainsString(': ', $thrown->getMessage());
        $this->assertGreaterThan(\strlen("cannot write shadow file '{$shadowPath}'"), \strlen($thrown->getMessage()));
    }

    #[Test]
    public function cleanup_deletes_only_unlisted_shadows_unused_for_a_week(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $listed = $this->storeShadow($manifest, 'listed');
        $other = new ShadowManifest($this->shadowDir);
        $unused = $this->storeShadow($other, 'unused');
        $recent = $this->storeShadow($other, 'recent');
        $foreign = $this->shadowDir . '/notes.php';
        $leftovers = [
            $unused . '.tmp.123',
            $this->shadowDir . '/manifest.php.tmp.123',
            // The name releases before 4.22.4 gave a shadow.
            $this->shadowDir . '/' . \sha1('/a.blade.php') . '-' . \hash('xxh128', 'a') . '.php',
        ];

        foreach ([$foreign, ...$leftovers] as $file) {
            \file_put_contents($file, 'x');
        }

        foreach ([$listed, $unused, $foreign, ...$leftovers] as $file) {
            \touch($file, \time() - 10 * 86_400);
        }

        // Its mtime can lag two days behind the last use.
        \touch($recent, \time() - 8 * 86_400);

        $manifest->deleteUnusedShadows();

        $this->assertFileExists($listed);
        $this->assertFileExists($recent);
        $this->assertFileExists($foreign);
        $this->assertFileDoesNotExist($unused);

        foreach ($leftovers as $file) {
            $this->assertFileDoesNotExist($file);
        }
    }

    #[Test]
    public function cleanup_runs_at_most_once_a_day(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->deleteUnusedShadows();
        $unused = $this->storeShadow(new ShadowManifest($this->shadowDir), 'unused');
        \touch($unused, \time() - 10 * 86_400);

        $manifest->deleteUnusedShadows();
        $this->assertFileExists($unused);

        \touch($this->shadowDir . '/last-cleanup', \time() - 86_401);
        \clearstatcache();
        $manifest->deleteUnusedShadows();
        $this->assertFileDoesNotExist($unused);
    }

    #[Test]
    public function a_shadow_replaced_or_reused_now_counts_as_used_now(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $replaced = $this->storeShadow($manifest, 'old');
        $reused = $manifest->store('/b.blade.php', 'b', 'compiled', new ShadowResult('<?php ?>', []), $this->emptyContract());
        \touch($replaced, \time() - 10 * 86_400);
        \touch($reused, \time() - 10 * 86_400);

        $this->assertTrue($manifest->isFresh('/b.blade.php', 'b'));
        $this->storeShadow($manifest, 'new');
        $manifest->prune(['/a.blade.php', '/b.blade.php']);

        // Lists neither file, as a run on another branch would.
        (new ShadowManifest($this->shadowDir))->deleteUnusedShadows();

        $this->assertFileExists($replaced);
        $this->assertFileExists($reused);
    }

    /** psalm-mcp starts over when a file it scanned has an mtime after its own start. */
    #[Test]
    public function reusing_a_shadow_does_not_make_it_look_written_now(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $shadow = $this->storeShadow($manifest, 'a');
        \touch($shadow, \time() - 10 * 86_400);
        // A server started this morning, and another run reuses its shadow.
        $startedAt = \time() - 43_200;

        $this->assertTrue($manifest->isFresh('/a.blade.php', 'a'));

        \clearstatcache();
        $this->assertLessThan($startedAt, \filemtime($shadow));
        $this->assertGreaterThan(\time() - 2 * 86_400, \filemtime($shadow));
    }

    /** What touch() leaves when another run deletes the shadow just before it. */
    #[Test]
    public function an_empty_shadow_is_not_fresh_whatever_its_age(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $shadow = $this->storeShadow($manifest, 'a');
        \file_put_contents($shadow, '');
        \clearstatcache();
        $this->assertFalse($manifest->isFresh('/a.blade.php', 'a'));

        \touch($shadow, \time() - 3 * 86_400);
        \clearstatcache();
        $this->assertFalse($manifest->isFresh('/a.blade.php', 'a'));
    }

    private function storeShadow(ShadowManifest $manifest, string $source): string
    {
        return $manifest->store('/a.blade.php', $source, 'compiled', new ShadowResult('<?php ?>', []), $this->emptyContract());
    }

    /** An unreadable view directory hides templates, but not the replaced shadows of the others. */
    #[Test]
    public function prune_with_an_incomplete_list_retires_replaced_entries_and_keeps_unlisted_templates(): void
    {
        $previous = new ShadowManifest($this->shadowDir);
        $replaced = $this->storeShadow($previous, 'old');
        $hidden = $previous->store('/hidden.blade.php', 'h', 'compiled', new ShadowResult('<?php ?>', []), $this->emptyContract());
        $previous->flush();

        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();
        $this->storeShadow($manifest, 'new');
        $manifest->prune(['/a.blade.php'], false);

        $this->assertNull($manifest->shadowEntry($replaced));
        $this->assertNotNull($manifest->shadowEntry($hidden));
        $this->assertFileExists($hidden);
    }

    #[Test]
    public function prune_unlinks_orphan_shadows_and_drops_their_entries(): void
    {
        $manifest = new ShadowManifest($this->shadowDir);
        $manifest->load();

        $shadowA = $manifest->store('/a.blade.php', 'a', 'compiled', new ShadowResult('<?php ?>', []), $this->emptyContract());
        $shadowB = $manifest->store('/b.blade.php', 'b', 'compiled', new ShadowResult('<?php ?>', []), $this->emptyContract());
        $manifest->flush();

        $manifest->prune(['/a.blade.php']);
        $manifest->flush();

        $this->assertFileExists($shadowA);
        $this->assertFileDoesNotExist($shadowB);

        $reloaded = new ShadowManifest($this->shadowDir);
        $reloaded->load();

        $this->assertTrue($reloaded->isFresh('/a.blade.php', 'a'));
        $this->assertFalse($reloaded->isFresh('/b.blade.php', 'b'));
    }
}
