<?php

namespace Tests\Feature\Actions\Repositories;

use App\Actions\Repositories\CollectContextSnapshot;
use App\Actions\Repositories\GitBroker;
use DomainException;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class GitBrokerTest extends TestCase
{
    use RefreshDatabase;

    private ?string $fixture = null;

    protected function tearDown(): void
    {
        if ($this->fixture !== null && realpath($this->fixture) === $this->fixture) {
            (new Filesystem)->deleteDirectory($this->fixture);
        }

        parent::tearDown();
    }

    public function test_registered_prepare_uses_the_persisted_workspace_root(): void
    {
        [$repository, $workspaceRoot, $base] = $this->fixture();

        $this->artisan('git-broker:register', [
            'repository' => $repository.'/.', 'workspaceRoot' => $workspaceRoot,
        ])->assertSuccessful();

        $id = DB::table('registered_repositories')->value('id');
        $this->assertIsString($id);
        $this->assertDatabaseHas('registered_repositories', [
            'id' => $id,
            'root' => realpath($repository),
            'common_directory' => realpath($repository.'/.git'),
            'workspace_root' => realpath($workspaceRoot),
        ]);

        $this->artisan('git-broker:prepare-registered', [
            'registration' => $id, 'base' => $base, 'branch' => 'feature/registered',
        ])->assertSuccessful();

        $workspaces = glob($workspaceRoot.'/task-*', GLOB_ONLYDIR);
        $this->assertIsArray($workspaces);
        $this->assertCount(1, $workspaces);
        $this->assertSame($base, $this->git($workspaces[0], ['rev-parse', 'HEAD']));
    }

    public function test_registration_cannot_be_replaced_by_registering_the_same_root_again(): void
    {
        [$repository, $workspaceRoot] = $this->fixture();
        $broker = new GitBroker;
        $broker->register($repository, $workspaceRoot);

        try {
            $broker->register($repository.'/.', $workspaceRoot);
            $this->fail('Expected duplicate registration to be rejected.');
        } catch (DomainException $exception) {
            $this->assertSame('The repository is already registered.', $exception->getMessage());
        }

        $this->assertDatabaseCount('registered_repositories', 1);
    }

    public function test_registered_prepare_rejects_a_changed_git_common_directory(): void
    {
        [$repository, $workspaceRoot, $base] = $this->fixture();
        $broker = new GitBroker;
        $id = $broker->register($repository, $workspaceRoot);
        $this->git($repository, ['init', '--separate-git-dir', dirname($repository).'/moved-metadata']);

        try {
            $broker->prepareRegistered($id, $base, 'feature/registered');
            $this->fail('Expected a changed common directory to be rejected.');
        } catch (DomainException $exception) {
            $this->assertSame('The registered repository or workspace root changed.', $exception->getMessage());
        }

        $this->assertSame([], glob($workspaceRoot.'/task-*'));
    }

    public function test_registered_prepare_rejects_replacing_a_repository_at_the_same_path(): void
    {
        [$repository, $workspaceRoot, $base] = $this->fixture();
        $broker = new GitBroker;
        $id = $broker->register($repository, $workspaceRoot);
        $originalPath = $repository.'-original';
        $this->assertTrue(rename($repository, $originalPath));
        $this->git(dirname($repository), ['clone', '--no-local', '--', $originalPath, $repository]);

        try {
            $broker->prepareRegistered($id, $base, 'feature/registered');
            $this->fail('Expected the replacement repository to be rejected.');
        } catch (DomainException $exception) {
            $this->assertSame('A registered directory was replaced.', $exception->getMessage());
        }

        $this->assertSame([], glob($workspaceRoot.'/task-*'));
    }

    public function test_registration_keeps_workspaces_separate_from_other_registered_repositories(): void
    {
        [$repository, $workspaceRoot] = $this->fixture();
        $broker = new GitBroker;
        $broker->register($repository, $workspaceRoot);

        $otherRepository = $repository.'-other';
        $nestedWorkspace = $repository.'/nested-workspace';
        mkdir($nestedWorkspace);
        $this->git(dirname($repository), ['clone', '--no-local', '--', $repository, $otherRepository]);

        try {
            $broker->register($otherRepository, $nestedWorkspace);
            $this->fail('Expected a workspace inside a registered repository to be rejected.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('workspace root overlaps a registered repository', $exception->getMessage());
        }

        $nestedRepository = $workspaceRoot.'/nested-repository';
        $otherWorkspace = $workspaceRoot.'-other';
        mkdir($otherWorkspace);
        $this->git(dirname($repository), ['clone', '--no-local', '--', $repository, $nestedRepository]);

        try {
            $broker->register($nestedRepository, $otherWorkspace);
            $this->fail('Expected a repository inside a registered workspace root to be rejected.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('overlaps a registered workspace root', $exception->getMessage());
        }

        $this->assertDatabaseCount('registered_repositories', 1);
    }

    public function test_ad_hoc_prepare_rejects_a_workspace_inside_another_registered_repository(): void
    {
        [$repository, $workspaceRoot, $base] = $this->fixture();
        $broker = new GitBroker;
        $broker->register($repository, $workspaceRoot);
        $otherRepository = $repository.'-other';
        $this->git(dirname($repository), ['clone', '--no-local', '--', $repository, $otherRepository]);
        $nestedWorkspace = $repository.'/nested-workspace';
        mkdir($nestedWorkspace);

        try {
            $broker->prepare($otherRepository, $nestedWorkspace, $base, 'feature/sample');
            $this->fail('Expected preparation inside a registered repository to be rejected.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('workspace root overlaps a registered repository', $exception->getMessage());
        }

        $this->assertSame([], glob($nestedWorkspace.'/task-*'));
    }

    public function test_artisan_prepares_a_private_clone_and_inspects_changes_without_touching_the_source(): void
    {
        [$repository, $workspaceRoot, $base] = $this->fixture();
        file_put_contents($repository.'/tracked.txt', "source dirt\n");
        file_put_contents($repository.'/source-only.txt', 'source untracked');
        $sourceConfig = file_get_contents($repository.'/.git/config');

        $this->artisan('git-broker:prepare', [
            'repository' => $repository, 'workspaceRoot' => $workspaceRoot, 'base' => $base, 'branch' => 'feature/sample',
        ])->assertSuccessful();

        $workspaces = glob($workspaceRoot.'/task-*', GLOB_ONLYDIR);
        $this->assertIsArray($workspaces);
        $this->assertCount(1, $workspaces);
        $workspace = $workspaces[0];
        $this->assertSame("original\n", str_replace("\r\n", "\n", (string) file_get_contents($workspace.'/tracked.txt')));
        $this->assertFileDoesNotExist($workspace.'/source-only.txt');
        $this->assertDirectoryExists($workspace.'/.git');
        $this->assertFileDoesNotExist($workspace.'/.git/objects/info/alternates');
        $this->assertSame('', $this->git($workspace, ['remote']));
        $this->assertSame('feature/sample', $this->git($workspace, ['branch', '--show-current']));

        $this->git($workspace, ['update-index', '--assume-unchanged', 'tracked.txt']);
        file_put_contents($workspace.'/tracked.txt', "task change\n");
        file_put_contents($workspace.'/new space.txt', 'untracked');

        $snapshot = (new GitBroker)->inspect($workspaceRoot, $workspace, $base, 'feature/sample');
        $this->assertStringContainsString('+task change', $snapshot['diff']);
        $this->assertSame(['new space.txt'], $snapshot['untracked']);
        $this->artisan('git-broker:inspect', [
            'workspaceRoot' => $workspaceRoot, 'workspace' => $workspace, 'base' => $base, 'branch' => 'feature/sample',
        ])->expectsOutput(json_encode($snapshot, JSON_THROW_ON_ERROR))->assertSuccessful();

        file_put_contents($workspace.'/tracked.txt', "legacy \xE9\n");
        $legacy = (new GitBroker)->inspect($workspaceRoot, $workspace, $base, 'feature/sample');
        $this->assertStringContainsString("legacy \xE9", $legacy['diff']);
        $this->artisan('git-broker:inspect', [
            'workspaceRoot' => $workspaceRoot, 'workspace' => $workspace, 'base' => $base, 'branch' => 'feature/sample',
        ])->expectsOutput(json_encode([
            'encoding' => 'base64',
            'diff' => base64_encode($legacy['diff']),
            'untracked' => [base64_encode('new space.txt')],
        ], JSON_THROW_ON_ERROR))->assertSuccessful();

        $this->assertSame("source dirt\n", file_get_contents($repository.'/tracked.txt'));
        $this->assertSame($sourceConfig, file_get_contents($repository.'/.git/config'));
        $this->assertSame('main', $this->git($repository, ['branch', '--show-current']));
        $this->assertSame($base, $this->git($repository, ['rev-parse', 'HEAD']));
    }

    public function test_prepare_rejects_a_protected_branch_before_creating_a_clone(): void
    {
        [$repository, $workspaceRoot, $base] = $this->fixture();

        try {
            (new GitBroker)->prepare($repository, $workspaceRoot, $base, 'main');
            $this->fail('Expected the primary branch to be rejected.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('feature branch', $exception->getMessage());
        }

        $this->assertSame([], glob($workspaceRoot.'/task-*'));
    }

    public function test_prepare_rejects_a_workspace_root_inside_the_repository(): void
    {
        [$repository, , $base] = $this->fixture();
        $nested = $repository.'/nested';
        mkdir($nested);

        try {
            (new GitBroker)->prepare($repository, $nested, $base, 'feature/sample');
            $this->fail('Expected overlapping directories to be rejected.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('dedicated workspace root', $exception->getMessage());
        }

        $this->assertSame([], glob($nested.'/task-*'));
    }

    public function test_inspect_rejects_an_unexpected_branch_and_keeps_the_clone(): void
    {
        [$repository, $workspaceRoot, $base] = $this->fixture();
        $broker = new GitBroker;
        $workspace = $broker->prepare($repository, $workspaceRoot, $base, 'feature/sample');
        $this->git($workspace, ['branch', '-m', 'feature/renamed']);
        file_put_contents($workspace.'/preserved.txt', 'dirty');

        try {
            $broker->inspect($workspaceRoot, $workspace, $base, 'feature/sample');
            $this->fail('Expected the branch identity change to be rejected.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('expected branch and base', $exception->getMessage());
        }

        $this->assertSame('dirty', file_get_contents($workspace.'/preserved.txt'));
    }

    public function test_prepare_rejects_a_base_without_a_local_branch_before_reserving_a_clone(): void
    {
        [$repository, $workspaceRoot, $base] = $this->fixture();
        $this->git($repository, ['switch', '--detach', $base]);
        $this->git($repository, ['-c', 'user.name=Broker Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Detached base']);
        $detached = $this->git($repository, ['rev-parse', 'HEAD']);
        $this->git($repository, ['switch', 'main']);

        try {
            (new GitBroker)->prepare($repository, $workspaceRoot, $detached, 'feature/sample');
            $this->fail('Expected an unreferenced base to be rejected.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('reachable from a local branch', $exception->getMessage());
        }

        $this->assertSame([], glob($workspaceRoot.'/task-*'));
    }

    public function test_context_uses_pinned_objects_and_invalidates_only_relevant_research_inputs(): void
    {
        [$repository, $workspaces, $base] = $this->fixture();
        $broker = new GitBroker;
        $registration = $broker->register($repository, $workspaces);
        $collector = new CollectContextSnapshot($broker);
        $first = $collector->collect($registration, $base, ['tracked.txt']);

        file_put_contents($repository.'/tracked.txt', 'local edit');
        file_put_contents($repository.'/AGENTS.md', 'unpinned instructions');
        $this->assertSame($first, $collector->collect($registration, $base, ['tracked.txt']));

        $this->git($repository, ['-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '--allow-empty', '-m', 'Unrelated revision']);
        $unrelated = $collector->collect($registration, $this->git($repository, ['rev-parse', 'HEAD']), ['tracked.txt']);
        $this->assertNotSame($first['digest'], $unrelated['digest']);
        $this->assertSame($first['research_context_digest'], $unrelated['research_context_digest']);

        $this->git($repository, ['add', '--', 'AGENTS.md']);
        $this->git($repository, ['-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Add instructions']);
        $changed = $collector->collect($registration, $this->git($repository, ['rev-parse', 'HEAD']), ['tracked.txt']);
        $this->assertSame(['AGENTS.md' => 'unpinned instructions'], $changed['instructions']);
        $this->assertNotSame($first['research_context_digest'], $changed['research_context_digest']);
    }

    public function test_context_excludes_embedded_credentials_and_link_objects(): void
    {
        [$repository, $workspaces] = $this->fixture();
        $broker = new GitBroker;
        $registration = $broker->register($repository, $workspaces);
        $collector = new CollectContextSnapshot($broker);
        file_put_contents($repository.'/AGENTS.md', '{"api_key":"fixture-should-never-be-captured"}');
        $this->git($repository, ['add', '--', 'AGENTS.md']);
        $object = $this->git($repository, ['rev-parse', ':AGENTS.md']);
        $this->git($repository, ['update-index', '--add', '--cacheinfo', '120000,'.$object.',CLAUDE.md']);
        $this->git($repository, ['-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Add excluded sources']);
        $snapshot = $collector->collect($registration, $this->git($repository, ['rev-parse', 'HEAD']), ['tracked.txt']);

        $this->assertFalse($snapshot['manifest']['complete']);
        $this->assertSame(['source_excluded', 'source_excluded'], $snapshot['manifest']['issues']);
        $this->assertSame([], $snapshot['instructions']);
        $this->assertNull($snapshot['research_context_digest']);

        file_put_contents($repository.'/AGENTS.md', '{"\u0061pi_key":"fixture-still-excluded"}');
        $this->git($repository, ['add', '--', 'AGENTS.md']);
        $this->git($repository, ['-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Escape credential key']);
        $snapshot = $collector->collect($registration, $this->git($repository, ['rev-parse', 'HEAD']), ['tracked.txt']);

        $this->assertFalse($snapshot['manifest']['complete']);
        $this->assertSame([], $snapshot['instructions']);

    }

    public function test_context_command_outputs_manifest_with_nested_override_precedence(): void
    {
        [$repository, $workspaces] = $this->fixture();
        $broker = new GitBroker;
        $registration = $broker->register($repository, $workspaces);
        mkdir($repository.'/nested');
        file_put_contents($repository.'/AGENTS.md', 'root guidance');
        file_put_contents($repository.'/nested/AGENTS.md', 'superseded guidance');
        file_put_contents($repository.'/nested/AGENTS.override.md', 'active guidance');
        file_put_contents($repository.'/nested/example.txt', 'evidence');
        $this->git($repository, ['add', '--', 'AGENTS.md', 'nested']);
        $this->git($repository, ['-c', 'user.name=Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Add scope']);
        $base = $this->git($repository, ['rev-parse', 'HEAD']);
        $snapshot = (new CollectContextSnapshot($broker))->collect($registration, $base, ['nested/example.txt']);
        $this->assertSame([
            'AGENTS.md' => 'root guidance',
            'nested/AGENTS.override.md' => 'active guidance',
        ], $snapshot['instructions']);
        $this->assertTrue($snapshot['manifest']['entries'][1]['superseded']);
        unset($snapshot['instructions']);

        $this->artisan('context:snapshot', [
            'registration' => $registration, 'base' => $base, 'files' => ['nested/example.txt'],
        ])->expectsOutput(json_encode($snapshot, JSON_THROW_ON_ERROR))->assertSuccessful();
    }

    public function test_context_rejects_an_abbreviated_sha256_commit_id(): void
    {
        [$repository, $workspaces, $base] = $this->fixture('sha256');
        $broker = new GitBroker;
        $registration = $broker->register($repository, $workspaces);
        $collector = new CollectContextSnapshot($broker);
        $this->assertTrue($collector->collect($registration, $base, ['tracked.txt'])['manifest']['complete']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('exact full ID');
        $collector->collect($registration, substr($base, 0, 40), ['tracked.txt']);
    }

    /**
     * @return array{string, string, string}
     */
    private function fixture(string $objectFormat = 'sha1'): array
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'git-broker-test-'.Str::uuid();
        mkdir($root, 0700);
        $this->fixture = realpath($root) ?: throw new DomainException('Unable to create fixture.');
        $repository = $this->fixture.'/source space';
        $workspaces = $this->fixture.'/workspace space';
        mkdir($repository);
        mkdir($workspaces);
        $this->git($repository, ['init', '--initial-branch=main', '--object-format='.$objectFormat]);
        file_put_contents($repository.'/tracked.txt', "original\n");
        $this->git($repository, ['add', '--', 'tracked.txt']);
        $this->git($repository, ['-c', 'user.name=Broker Fixture', '-c', 'user.email=fixture@example.invalid', 'commit', '-m', 'Fixture base']);

        return [$repository, $workspaces, $this->git($repository, ['rev-parse', 'HEAD'])];
    }

    /**
     * @param  list<string>  $arguments
     */
    private function git(string $directory, array $arguments): string
    {
        $process = new Process(['git', '-c', 'core.hooksPath=/dev/null', '-c', 'commit.gpgsign=false', ...$arguments], $directory, timeout: 10);

        return trim($process->mustRun()->getOutput());
    }
}
