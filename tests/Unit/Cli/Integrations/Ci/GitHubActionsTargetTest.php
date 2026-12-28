<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Cli\Integrations\Ci;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Cli\Integrations\Ci\CiPlan;
use Psalm\LaravelPlugin\Cli\Integrations\Ci\GitHubActionsTarget;

#[CoversClass(GitHubActionsTarget::class)]
#[CoversClass(CiPlan::class)]
final class GitHubActionsTargetTest extends TestCase
{
    private string $tempDir;

    /** @var array<string, string> */
    private array $gitEnvironment = [];

    protected function setUp(): void
    {
        // A git hook exports some of these, and they override the cwd: `git init` below must not reach the enclosing repository.
        $localVariables = (string) \shell_exec('git rev-parse --local-env-vars 2>/dev/null');
        foreach (\explode("\n", \trim($localVariables)) as $name) {
            $value = \getenv($name);
            if ($value !== false) {
                $this->gitEnvironment[$name] = $value;
                \putenv($name);
            }
        }
        $this->tempDir = \sys_get_temp_dir() . \DIRECTORY_SEPARATOR . 'psalm-laravel-gha-' . \uniqid('', true);
        if (! \mkdir($this->tempDir) && ! \is_dir($this->tempDir)) {
            throw new \RuntimeException(\sprintf('Failed to create temp directory %s', $this->tempDir));
        }
    }

    protected function tearDown(): void
    {
        $this->removeRecursively($this->tempDir);

        foreach ($this->gitEnvironment as $name => $value) {
            \putenv($name . '=' . $value);
        }
    }

    #[Test]
    public function detects_github_directory(): void
    {
        $target = new GitHubActionsTarget();

        $this->assertFalse($target->detect($this->tempDir));

        \mkdir($this->tempDir . \DIRECTORY_SEPARATOR . '.github');

        $this->assertTrue($target->detect($this->tempDir));
    }

    #[Test]
    public function plan_returns_destination_under_workflows_dir(): void
    {
        $plan = (new GitHubActionsTarget())->plan($this->tempDir);

        $expected = $this->tempDir . \DIRECTORY_SEPARATOR . '.github'
            . \DIRECTORY_SEPARATOR . 'workflows'
            . \DIRECTORY_SEPARATOR . 'psalm.yml';

        $this->assertSame($expected, $plan->path);
        $this->assertFalse($plan->targetExists);
    }

    #[Test]
    public function plan_marks_target_existing_when_file_is_present(): void
    {
        $workflowsDir = $this->tempDir . \DIRECTORY_SEPARATOR . '.github' . \DIRECTORY_SEPARATOR . 'workflows';
        \mkdir($workflowsDir, 0755, true);
        \file_put_contents($workflowsDir . \DIRECTORY_SEPARATOR . 'psalm.yml', 'name: old');

        $plan = (new GitHubActionsTarget())->plan($this->tempDir);

        $this->assertTrue($plan->targetExists);
    }

    #[Test]
    public function plan_reads_from_override_when_provided(): void
    {
        $templatePath = $this->tempDir . \DIRECTORY_SEPARATOR . 'custom.yml';
        \file_put_contents($templatePath, "name: Custom Override\nbranches: [ main ]");

        $plan = (new GitHubActionsTarget($templatePath))->plan($this->tempDir);

        $this->assertSame("name: Custom Override\nbranches: [ 'main' ]", $plan->contents);
    }

    #[Test]
    public function plan_rejects_a_template_without_the_branch_line(): void
    {
        $templatePath = $this->tempDir . \DIRECTORY_SEPARATOR . 'no-branch.yml';
        \file_put_contents($templatePath, 'name: Psalm');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($templatePath);

        (new GitHubActionsTarget($templatePath))->plan($this->tempDir);
    }

    #[Test]
    public function plan_fails_with_actionable_message_when_template_missing(): void
    {
        $missingPath = $this->tempDir . \DIRECTORY_SEPARATOR . 'does-not-exist.yml';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($missingPath);

        (new GitHubActionsTarget($missingPath))->plan($this->tempDir);
    }

    #[Test]
    public function plan_rejects_empty_template_rather_than_writing_broken_workflow(): void
    {
        // A zero-byte template is a valid file but would produce an empty
        // workflow, which GitHub then rejects with "invalid workflow file".
        // Surface the broken install at add-time instead of at next-push time.
        $emptyTemplate = $this->tempDir . \DIRECTORY_SEPARATOR . 'empty.yml';
        \file_put_contents($emptyTemplate, '');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('is empty');

        (new GitHubActionsTarget($emptyTemplate))->plan($this->tempDir);
    }

    #[Test]
    public function plan_targets_the_default_branch_of_origin(): void
    {
        $this->initRepository('feature');
        $this->git('update-ref', 'refs/remotes/origin/trunk', 'HEAD');
        $this->git('symbolic-ref', 'refs/remotes/origin/HEAD', 'refs/remotes/origin/trunk');

        $this->assertPlanTargets('trunk');
    }

    #[Test]
    public function plan_targets_the_only_local_branch_without_origin(): void
    {
        $this->initRepository('release/1.x');

        $this->assertPlanTargets('release/1.x');
    }

    /** @return iterable<string, array{list<string>}> */
    public static function undetectableBranches(): iterable
    {
        yield 'not a repository' => [[]];
        yield 'several local branches' => [['master', 'develop']];
        yield 'name with unsafe characters' => [["it's"]];
    }

    /** @param list<string> $branches */
    #[Test]
    #[DataProvider('undetectableBranches')]
    public function plan_falls_back_to_main_and_says_so(array $branches): void
    {
        if ($branches !== []) {
            $this->initRepository($branches[0]);
            foreach (\array_slice($branches, 1) as $branch) {
                $this->git('branch', $branch);
            }
        }

        $plan = (new GitHubActionsTarget())->plan($this->tempDir);

        $this->assertStringContainsString("branches: [ 'main' ]", $plan->contents);
        $this->assertStringContainsString('Could not detect the default branch', (string) $plan->note);
    }

    private function assertPlanTargets(string $branch): void
    {
        $plan = (new GitHubActionsTarget())->plan($this->tempDir);

        $template = \file_get_contents(\dirname(__DIR__, 5) . '/resources/ci/github-actions/psalm.yml');
        $this->assertIsString($template);
        $this->assertSame(
            \str_replace('branches: [ main ]', \sprintf("branches: [ '%s' ]", $branch), $template),
            $plan->contents,
        );
        $this->assertStringContainsString(\sprintf('"%s"', $branch), (string) $plan->note);
    }

    private function initRepository(string $branch): void
    {
        $this->git('init', '--quiet');
        $this->git('symbolic-ref', 'HEAD', 'refs/heads/' . $branch);
        $this->git('commit', '--quiet', '--allow-empty', '--message=initial');
    }

    private function git(string ...$arguments): void
    {
        // Keeps the developer's signing and hook settings out of the throwaway repository.
        $command = [
            'git',
            '-c', 'user.name=Test',
            '-c', 'user.email=test@example.com',
            '-c', 'commit.gpgsign=false',
            '-c', 'core.hooksPath=/dev/null',
            ...$arguments,
        ];
        $process = \proc_open($command, [['null'], ['null'], ['pipe', 'w']], $pipes, $this->tempDir);
        $this->assertIsResource($process);
        $errors = \stream_get_contents($pipes[2]);
        \fclose($pipes[2]);
        $this->assertSame(0, \proc_close($process), (string) $errors);
    }

    private function removeRecursively(string $path): void
    {
        if (! \file_exists($path)) {
            return;
        }

        if (\is_file($path) || \is_link($path)) {
            @\unlink($path);
            return;
        }

        $entries = \scandir($path);
        if ($entries === false) {
            @\rmdir($path);
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $this->removeRecursively($path . \DIRECTORY_SEPARATOR . $entry);
        }

        @\rmdir($path);
    }
}
