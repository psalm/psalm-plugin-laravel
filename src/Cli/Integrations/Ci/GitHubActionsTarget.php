<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Cli\Integrations\Ci;

/**
 * CI adapter for GitHub Actions.
 *
 * Writes the bundled `resources/ci/github-actions/psalm.yml` template into
 * `.github/workflows/psalm.yml` in the target project, with the push branch set
 * to the project's default branch. The template is shipped as a separate file
 * (not an inlined heredoc) so contributors can edit it with YAML tooling.
 */
final class GitHubActionsTarget implements CiTargetInterface
{
    /**
     * Path inside the plugin package to the bundled workflow template,
     * relative to the plugin root.
     */
    private const TEMPLATE_RELATIVE_PATH = 'resources/ci/github-actions/psalm.yml';

    /**
     * Destination inside the user's project, relative to $projectRoot.
     * Matches the single-workflow-file shape described in issue #811.
     */
    private const WORKFLOW_RELATIVE_PATH = '.github/workflows/psalm.yml';

    /** The line of the bundled template that receives the default branch. */
    private const BRANCH_PLACEHOLDER = 'branches: [ main ]';

    /**
     * @psalm-mutation-free
     */
    public function __construct(
        /**
         * Override the bundled template path. Tests use this to point at a
         * fixture; production callers let the default resolve the plugin's
         * own shipped file via dirname(__DIR__, 4).
         */
        private readonly ?string $templatePathOverride = null,
    ) {}

    /**
     * @psalm-pure
     */
    #[\Override]
    public function id(): string
    {
        return 'github';
    }

    /**
     * @psalm-pure
     */
    #[\Override]
    public function displayName(): string
    {
        return 'GitHub Actions';
    }

    /**
     * @psalm-impure
     */
    #[\Override]
    public function detect(string $projectRoot): bool
    {
        return \is_dir($this->joinPath($projectRoot, '.github'));
    }

    /**
     * @psalm-impure
     */
    #[\Override]
    public function plan(string $projectRoot): CiPlan
    {
        $templatePath = $this->resolveTemplatePath();

        // file_get_contents returns false on failure instead of throwing.
        // An empty string is a successful read of a zero-byte file, but we
        // still reject it because an empty workflow would break CI on the
        // next push with a confusing "invalid workflow" error. Split the two
        // branches: only the `false` case has a meaningful error_get_last();
        // for `''` it could be a stale message from an earlier @-suppressed
        // call anywhere in the process.
        $contents = @\file_get_contents($templatePath);
        if ($contents === false) {
            $error = \error_get_last();
            $reason = isset($error['message']) ? ': ' . $error['message'] : '';
            throw new \RuntimeException(\sprintf(
                'Bundled GitHub Actions template at %s is unreadable%s',
                $templatePath,
                $reason,
            ));
        }

        if ($contents === '') {
            throw new \RuntimeException(\sprintf('Bundled GitHub Actions template at %s is empty', $templatePath));
        }

        if (!\str_contains($contents, self::BRANCH_PLACEHOLDER)) {
            throw new \RuntimeException(\sprintf(
                'Bundled GitHub Actions template at %s has no "%s" line',
                $templatePath,
                self::BRANCH_PLACEHOLDER,
            ));
        }

        $destination = $this->joinPath($projectRoot, self::WORKFLOW_RELATIVE_PATH);
        $branch = $this->detectDefaultBranch($projectRoot);
        $note = $branch === null
            ? \sprintf(
                'Could not detect the default branch, so the workflow runs on pushes to "main". If yours differs, edit "branches:" in %s.',
                self::WORKFLOW_RELATIVE_PATH,
            )
            : \sprintf('The workflow runs on pushes to "%s" and on every pull request.', $branch);

        return new CiPlan(
            $destination,
            \str_replace(self::BRANCH_PLACEHOLDER, \sprintf("branches: [ '%s' ]", $branch ?? 'main'), $contents),
            \file_exists($destination),
            $note,
        );
    }

    /**
     * `origin/HEAD`, else the only local branch, else null.
     *
     * @psalm-impure
     */
    private function detectDefaultBranch(string $projectRoot): ?string
    {
        // for-each-ref leaves out a dangling origin/HEAD, which symbolic-ref would still report.
        $process = @\proc_open(
            ['git', 'for-each-ref', '--format=%(refname) %(symref)', 'refs/remotes/origin/HEAD', 'refs/heads'],
            [['null'], ['pipe', 'w'], ['null']],
            $pipes,
            $projectRoot,
        );
        if (!\is_resource($process)) {
            return null;
        }

        $refs = (string) \stream_get_contents($pipes[1]);
        \fclose($pipes[1]);
        \proc_close($process);

        $name = match (true) {
            \preg_match('~^refs/remotes/origin/HEAD refs/remotes/origin/(\S+)$~m', $refs, $matches) === 1 => $matches[1],
            \preg_match_all('~^refs/heads/(\S+) ~m', $refs, $matches) === 1 => $matches[1][0],
            default => '',
        };

        // The name lands in the workflow: keep out Actions glob characters and YAML syntax.
        return \preg_match('~\A[A-Za-z0-9_][A-Za-z0-9._/-]*\z~', $name) === 1 ? $name : null;
    }

    /**
     * @psalm-mutation-free
     */
    private function resolveTemplatePath(): string
    {
        if ($this->templatePathOverride !== null) {
            return $this->templatePathOverride;
        }

        // This file lives at src/Cli/Integrations/Ci/GitHubActionsTarget.php;
        // four dirname() steps reach the plugin root regardless of whether the
        // plugin is installed via Composer (vendor/psalm/plugin-laravel/) or
        // symlinked from a local clone.
        return (
            \dirname(__DIR__, 4)
            . \DIRECTORY_SEPARATOR
            . \str_replace('/', \DIRECTORY_SEPARATOR, self::TEMPLATE_RELATIVE_PATH)
        );
    }

    /**
     * @param non-empty-string $relative
     * @return non-empty-string
     * @psalm-pure
     */
    private function joinPath(string $root, string $relative): string
    {
        return (
            \rtrim($root, \DIRECTORY_SEPARATOR)
            . \DIRECTORY_SEPARATOR
            . \str_replace('/', \DIRECTORY_SEPARATOR, $relative)
        );
    }
}
