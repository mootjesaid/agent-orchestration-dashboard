<?php

namespace App\Actions\Repositories;

use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

class GitBroker
{
    private const OUTPUT_LIMIT = 4_194_304;

    private const PREPARATION_LOCK = 'git-broker:registrations';

    public function register(string $repository, string $workspaceRoot): string
    {
        $id = (string) Str::uuid();

        Cache::lock(self::PREPARATION_LOCK, 120)->block(3, function () use ($id, $repository, $workspaceRoot): void {
            [$repository, $common, $workspaceRoot] = $this->repositoryPaths($repository, $workspaceRoot);
            $this->assertRegistrationSeparation($repository, $common, $workspaceRoot);

            try {
                DB::table('registered_repositories')->insert([
                    'id' => $id,
                    'root' => $repository,
                    'root_key' => hash('sha256', $this->pathKey($repository)),
                    'common_directory' => $common,
                    'workspace_root' => $workspaceRoot,
                    'directory_identity' => $this->directoryIdentity([$repository, $common, $workspaceRoot]),
                    'created_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException $exception) {
                throw new DomainException('The repository is already registered.', previous: $exception);
            }
        });

        return $id;
    }

    public function prepareRegistered(string $registration, string $base, string $branch): string
    {
        $registered = DB::table('registered_repositories')->where('id', $registration)->first();
        if ($registered === null) {
            throw new DomainException('Select a registered repository.');
        }

        $expectedPaths = [(string) $registered->root, (string) $registered->common_directory, (string) $registered->workspace_root];

        return $this->prepareClone($expectedPaths[0], $expectedPaths[2], $base, $branch, $expectedPaths, (string) $registered->directory_identity);
    }

    public function prepare(string $repository, string $workspaceRoot, string $base, string $branch): string
    {
        return $this->prepareClone($repository, $workspaceRoot, $base, $branch);
    }

    /**
     * Read exact regular text candidates from an immutable tree without a checkout.
     *
     * @param  list<string>  $paths
     * @return array<string, string|false|null>
     */
    public function readRegisteredCommit(string $registration, string $base, array $paths): array
    {
        $base = $this->baseHash($base);
        if (count($paths) > 128) {
            throw new DomainException('Too many context candidates.');
        }

        return Cache::lock(self::PREPARATION_LOCK, 120)->block(3, function () use ($registration, $base, $paths): array {
            $registered = DB::table('registered_repositories')->where('id', $registration)->first();
            if ($registered === null) {
                throw new DomainException('Select a registered repository.');
            }
            $expected = [(string) $registered->root, (string) $registered->common_directory, (string) $registered->workspace_root];
            $current = $this->repositoryPaths($expected[0], $expected[2]);
            if (array_map($this->pathKey(...), $current) !== array_map($this->pathKey(...), $expected)
                || $this->directoryIdentity($current) !== (string) $registered->directory_identity) {
                throw new DomainException('A registered directory changed.');
            }
            $repository = $current[0];
            if (trim($this->git($repository, ['rev-parse', '--verify', $base.'^{commit}'])) !== $base) {
                throw new DomainException('Context requires the exact full ID of a local commit.');
            }

            $files = [];
            $totalBytes = 0;
            $deadline = microtime(true) + 10;
            foreach ($paths as $path) {
                if (microtime(true) >= $deadline) {
                    throw new DomainException('Context collection exceeded its deadline.');
                }
                if ($path === '' || strlen($path) > 512 || preg_match('~(?:^|/)(?:\.{1,2}|\.git)(?:/|$)|[\x00-\x1f\\\\:]|^/|//|/$~i', $path)) {
                    throw new DomainException('Context requires a repository-relative Git path.');
                }
                $entry = $this->git($repository, ['ls-tree', '-z', '--full-tree', $base, '--', ':(literal)'.$path]);
                if (! preg_match('/\A100(?:644|755) blob ([a-f0-9]{40}|[a-f0-9]{64})\t(.*)\x00\z/s', $entry, $matches)
                    || $matches[2] !== $path) {
                    $files[$path] = $entry === '' ? null : false;

                    continue;
                }
                $size = (int) trim($this->git($repository, ['cat-file', '-s', $matches[1]]));
                $totalBytes += $size;
                if ($size > 65_536 || $totalBytes > 524_288) {
                    throw new DomainException('Context exceeded its text size limit.');
                }
                $files[$path] = $this->git($repository, ['cat-file', 'blob', $matches[1]]);
            }

            return $files;
        });
    }

    /** @param null|array{string, string, string} $expectedPaths */
    private function prepareClone(string $repository, string $workspaceRoot, string $base, string $branch, ?array $expectedPaths = null, ?string $expectedIdentity = null): string
    {
        $base = $this->baseHash($base);

        return Cache::lock(self::PREPARATION_LOCK, 120)->block(3, function () use ($repository, $workspaceRoot, $base, $branch, $expectedPaths, $expectedIdentity): string {
            $currentPaths = $this->repositoryPaths($repository, $workspaceRoot);
            if ($expectedPaths !== null && array_map($this->pathKey(...), $currentPaths) !== array_map($this->pathKey(...), $expectedPaths)) {
                throw new DomainException('The registered repository or workspace root changed.');
            }
            if ($expectedIdentity !== null && $this->directoryIdentity($currentPaths) !== $expectedIdentity) {
                throw new DomainException('A registered directory was replaced.');
            }
            [$repository, $common, $workspaceRoot] = $currentPaths;
            $this->assertRegistrationSeparation($repository, $common, $workspaceRoot);
            $this->validateBranch($repository, $branch);

            if (trim($this->git($repository, ['cat-file', '-t', $base])) !== 'commit') {
                throw new DomainException('The approved base must directly identify a local commit.');
            }

            if (trim($this->git($repository, ['for-each-ref', '--count=1', '--format=%(refname)', '--contains='.$base, 'refs/heads'])) === '') {
                throw new DomainException('The approved base must be reachable from a local branch.');
            }

            $workspace = $workspaceRoot.DIRECTORY_SEPARATOR.'task-'.Str::uuid();
            if (! @mkdir($workspace, 0700)) {
                throw new DomainException('The broker could not reserve a new task directory.');
            }

            try {
                $this->git($workspaceRoot, ['clone', '--no-local', '--no-checkout', '--no-recurse-submodules', '--', $repository, $workspace], 30);
                $this->git($workspace, ['remote', 'remove', 'origin']);
                $this->standaloneDirectory($workspace);
                $this->git($workspace, ['switch', '--no-guess', '-c', $branch, $base]);
                $this->assertExpectedHead($workspace, $base, $branch);
            } catch (DomainException $exception) {
                throw new DomainException($exception->getMessage()." The workspace was retained at $workspace", previous: $exception);
            }

            return $workspace;
        });
    }

    private function assertRegistrationSeparation(string $repository, string $common, string $workspaceRoot): void
    {
        $registrations = DB::table('registered_repositories')->select('root', 'common_directory', 'workspace_root')->cursor();
        foreach ($registrations as $registered) {
            foreach ([(string) $registered->root, (string) $registered->common_directory] as $protectedRoot) {
                if ($this->overlaps($workspaceRoot, $protectedRoot)) {
                    throw new DomainException('The workspace root overlaps a registered repository or its Git metadata.');
                }
            }

            $registeredWorkspace = (string) $registered->workspace_root;
            if ($this->overlaps($repository, $registeredWorkspace) || $this->overlaps($common, $registeredWorkspace)) {
                throw new DomainException('The repository or its Git metadata overlaps a registered workspace root.');
            }
        }
    }

    /** @return array{string, string, string} */
    private function repositoryPaths(string $repository, string $workspaceRoot): array
    {
        clearstatcache(clear_realpath_cache: true);
        $repository = $this->directory($repository);
        $workspaceRoot = $this->workspaceRoot($workspaceRoot);
        $top = $this->directory(trim($this->git($repository, ['rev-parse', '--show-toplevel'])));
        if (! $this->samePath($top, $repository)) {
            throw new DomainException('Select the repository root.');
        }

        $common = $this->commonDirectory($repository);
        foreach ([$repository, $common] as $protectedRoot) {
            if ($this->overlaps($workspaceRoot, $protectedRoot)) {
                throw new DomainException('Select a dedicated workspace root separate from the repository and its Git metadata.');
            }
        }

        return [$repository, $common, $workspaceRoot];
    }

    /** @param array{string, string, string} $paths */
    private function directoryIdentity(array $paths): string
    {
        $identities = [];
        foreach ($paths as $path) {
            $stat = @stat($path);
            if ($stat === false) {
                throw new DomainException('Could not identify a registered directory.');
            }

            $fileId = (string) $stat['ino'];
            if (DIRECTORY_SEPARATOR === '\\') {
                $fileId = $this->windowsFileId($path);
            }
            if ($fileId === '0') {
                throw new DomainException('The filesystem did not provide a directory identity.');
            }
            $identities[] = $stat['dev'].':'.$fileId;
        }

        return hash('sha256', implode('|', $identities));
    }

    private function windowsFileId(string $path): string
    {
        $systemRoot = getenv('SystemRoot');
        if ($systemRoot === false || $systemRoot === '' || str_starts_with($path, '\\\\')) {
            throw new DomainException('A local Windows filesystem is required to identify the directory.');
        }

        $process = new Process([$systemRoot.'\\System32\\fsutil.exe', 'file', 'queryfileid', $path], timeout: 5);
        try {
            $exit = $process->run();
        } catch (RuntimeException $exception) {
            throw new DomainException('Could not query the Windows directory ID.', previous: $exception);
        }

        if ($exit !== 0 || ! preg_match('/\b0x([0-9a-f]+)\s*\z/i', $process->getOutput(), $matches)) {
            throw new DomainException('Could not query the Windows directory ID.');
        }

        return strtolower(ltrim($matches[1], '0')) ?: '0';
    }

    /**
     * @return array{diff: string, untracked: list<string>}
     */
    public function inspect(string $workspaceRoot, string $workspace, string $base, string $branch): array
    {
        $workspaceRoot = $this->workspaceRoot($workspaceRoot);
        $workspace = $this->directory($workspace);
        $base = $this->baseHash($base);

        if (! $this->samePath(dirname($workspace), $workspaceRoot) || ! Str::isUuid(substr(basename($workspace), 5)) || ! str_starts_with(basename($workspace), 'task-')) {
            throw new DomainException('Select a task clone directly under the approved workspace root.');
        }

        $this->validateBranch($workspace, $branch);
        $this->standaloneDirectory($workspace);
        $this->assertExpectedHead($workspace, $base, $branch);

        $scratch = $workspaceRoot.DIRECTORY_SEPARATOR.'inspect-'.Str::uuid();
        if (! @mkdir($scratch, 0700)) {
            throw new DomainException('The broker could not reserve an inspection directory.');
        }

        $index = $scratch.DIRECTORY_SEPARATOR.'index';
        try {
            $this->git($workspace, ['read-tree', $base], index: $index);
            $diff = $this->git($workspace, ['diff', '--binary', '--no-ext-diff', '--no-textconv', '--submodule=short', $base, '--'], index: $index);
            $paths = $this->git($workspace, ['ls-files', '--others', '--exclude-standard', '-z', '--'], index: $index);
            $this->assertExpectedHead($workspace, $base, $branch);
        } finally {
            foreach ([$index, $index.'.lock'] as $temporaryFile) {
                if (is_file($temporaryFile)) {
                    unlink($temporaryFile);
                }
            }
            rmdir($scratch);
        }

        return ['diff' => $diff, 'untracked' => $paths === '' ? [] : explode("\0", substr($paths, 0, -1))];
    }

    private function assertExpectedHead(string $workspace, string $base, string $branch): void
    {
        if (trim($this->git($workspace, ['symbolic-ref', 'HEAD'])) !== 'refs/heads/'.$branch
            || trim($this->git($workspace, ['rev-parse', '--verify', 'HEAD'])) !== $base) {
            throw new DomainException('The task clone no longer has the expected branch and base.');
        }
    }

    private function standaloneDirectory(string $workspace): void
    {
        $metadata = $workspace.DIRECTORY_SEPARATOR.'.git';
        $objects = $metadata.DIRECTORY_SEPARATOR.'objects';
        if (! is_dir($metadata) || ! $this->samePath($this->directory($metadata), $metadata)
            || ! $this->samePath($this->commonDirectory($workspace), $metadata)
            || ! is_dir($objects) || ! $this->samePath($this->directory($objects), $objects)
            || ! $this->samePath($this->directory(trim($this->git($workspace, ['rev-parse', '--show-toplevel']))), $workspace)
            || file_exists($metadata.'/objects/info/alternates')
            || trim($this->git($workspace, ['remote'])) !== '') {
            throw new DomainException('The workspace must have private Git metadata and no alternates or remotes.');
        }
    }

    private function commonDirectory(string $repository): string
    {
        return $this->directory(trim($this->git($repository, ['rev-parse', '--path-format=absolute', '--git-common-dir'])));
    }

    private function baseHash(string $base): string
    {
        if (! preg_match('/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/i', $base)) {
            throw new DomainException('Supply the exact full commit hash.');
        }

        return strtolower($base);
    }

    private function validateBranch(string $directory, string $branch): void
    {
        if (! preg_match('~\Afeature/[a-zA-Z0-9][a-zA-Z0-9/._-]*\z~', $branch)) {
            throw new DomainException('Supply a feature branch under feature/.');
        }

        $this->git($directory, ['check-ref-format', 'refs/heads/'.$branch]);
    }

    private function directory(string $path): string
    {
        $directory = realpath($path);
        if ($directory === false || ! is_dir($directory)) {
            throw new DomainException('Select an existing directory.');
        }

        return $directory;
    }

    private function workspaceRoot(string $path): string
    {
        $root = $this->directory($path);
        $application = $this->directory(base_path());

        if ($this->overlaps($root, $application)) {
            throw new DomainException('Select a dedicated workspace root separate from the orchestrator application.');
        }

        return $root;
    }

    private function overlaps(string $left, string $right): bool
    {
        return $this->within($left, $right) || $this->within($right, $left);
    }

    private function within(string $path, string $root): bool
    {
        $path = $this->pathKey($path);
        $root = $this->pathKey($root);

        return $path === $root || str_starts_with($path, $root.'/');
    }

    private function samePath(string $left, string $right): bool
    {
        return $this->pathKey($left) === $this->pathKey($right);
    }

    private function pathKey(string $path): string
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower(str_replace('\\', '/', $path));
        }

        return rtrim($path, '/');
    }

    /**
     * @param  non-empty-list<string>  $arguments
     */
    private function git(string $directory, array $arguments, int $timeout = 5, ?string $index = null): string
    {
        $environment = [];
        foreach (array_keys(getenv()) as $name) {
            if (str_starts_with(strtoupper($name), 'GIT_')) {
                $environment[$name] = false;
            }
        }

        $environment = array_replace($environment, [
            'GIT_ALLOW_PROTOCOL' => $arguments[0] === 'clone' ? 'file' : '',
            'GIT_CONFIG_GLOBAL' => '/dev/null',
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_NO_LAZY_FETCH' => '1',
            'GIT_NO_REPLACE_OBJECTS' => '1',
            'GIT_OPTIONAL_LOCKS' => '0',
            'GIT_TERMINAL_PROMPT' => '0',
        ]);
        if ($index !== null) {
            $environment['GIT_INDEX_FILE'] = $index;
        }

        $command = ['git', '-c', 'core.hooksPath=/dev/null', '-c', 'protocol.allow=never', '-c', 'core.fsmonitor=false', '-c', 'core.sparseCheckout=false', ...$arguments];
        $process = new Process($command, $directory, $environment, timeout: $timeout);
        $bytes = 0;

        try {
            $exit = $process->run(function (string $type, string $chunk) use (&$bytes): void {
                $bytes += strlen($chunk);
                if ($bytes > self::OUTPUT_LIMIT) {
                    throw new DomainException('Git output exceeded the broker limit.');
                }
            });

            if ($exit !== 0) {
                throw new DomainException("Git rejected the {$arguments[0]} operation.");
            }

            return $process->getOutput();
        } catch (RuntimeException $exception) {
            throw new DomainException('Git could not complete the broker operation.', previous: $exception);
        } finally {
            $process->stop(0);
        }
    }
}
