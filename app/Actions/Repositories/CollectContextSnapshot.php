<?php

namespace App\Actions\Repositories;

use DomainException;

final class CollectContextSnapshot
{
    /** @var list<string> */
    private const INSTRUCTION_NAMES = ['AGENTS.override.md', 'AGENTS.md', 'CLAUDE.md'];

    public function __construct(private GitBroker $broker) {}

    /**
     * @param  list<string>  $files  Required repository-relative evidence files
     * @param  list<string>  $selectedInstructions  Relevant rule or skill documents selected for this scope
     * @return array{digest: string, research_context_digest: string|null, manifest: array<string, mixed>, instructions: array<string, string>}
     */
    public function collect(string $registration, string $base, array $files, array $selectedInstructions = []): array
    {
        if ($files === [] || count($files) > 32 || count($selectedInstructions) > 32) {
            throw new DomainException('Context scope exceeds the file limit.');
        }

        $required = [];
        $discovery = ['.ai/rules/index.md' => ''];
        foreach ($files as $file) {
            $this->assertAllowedPath($file);
            $required[$file] = 'evidence';
            $directory = '';
            $segments = explode('/', $file);
            array_pop($segments);
            foreach (['', ...$segments] as $segment) {
                $directory .= $segment === '' ? '' : $segment.'/';
                foreach (self::INSTRUCTION_NAMES as $name) {
                    $discovery[$directory.$name] = rtrim($directory, '/');
                }
            }
        }
        foreach ($selectedInstructions as $file) {
            $this->assertAllowedPath($file);
            if (! preg_match('~\A(?:\.ai/rules/.+\.md|(?:.+/)?SKILL\.md)\z~i', $file)) {
                throw new DomainException('Select a scoped rule or skill Markdown file.');
            }
            $required[$file] = 'selected';
            $discovery[$file] = null;
        }
        $paths = array_map(strval(...), array_keys($required + $discovery));
        sort($paths, SORT_STRING);
        $contents = $this->broker->readRegisteredCommit($registration, $base, $paths);

        $entries = [];
        $instructions = [];
        $issues = [];
        foreach ($paths as $path) {
            $content = $contents[$path];
            if ($content === null && ! isset($required[$path])) {
                continue;
            }
            if (! is_string($content) || ! $this->isEligibleText($content)) {
                $issues[] = $content === null ? 'required_source_missing' : 'source_excluded';

                continue;
            }
            $instruction = array_key_exists($path, $discovery);
            $superseded = $instruction && $this->isSuperseded($path, $contents);
            $entries[] = [
                'path' => $path,
                'kind' => $instruction ? 'instruction' : 'evidence',
                'scope' => $instruction ? $discovery[$path] : $path,
                'sha256' => hash('sha256', $content),
                'superseded' => $superseded,
            ];
            if ($instruction && ! $superseded && trim($content) !== '') {
                $instructions[$path] = $content;
            }
        }

        $scope = array_values(array_unique($files));
        sort($scope, SORT_STRING);
        $manifest = [
            'version' => 1,
            'registration' => $registration,
            'base' => strtolower($base),
            'scope_digest' => hash('sha256', json_encode($scope, JSON_THROW_ON_ERROR)),
            'entries' => $entries,
            'issues' => $issues,
            'complete' => $issues === [],
        ];

        return [
            'digest' => hash('sha256', json_encode($manifest, JSON_THROW_ON_ERROR)),
            'research_context_digest' => $issues === [] ? hash('sha256', json_encode([
                $manifest['version'], $registration, $scope, $entries,
            ], JSON_THROW_ON_ERROR)) : null,
            'manifest' => $manifest,
            'instructions' => $instructions,
        ];
    }

    /** @param array<string, string|false|null> $contents */
    private function isSuperseded(string $path, array $contents): bool
    {
        if (basename($path) !== 'AGENTS.md') {
            return false;
        }

        $override = $contents[substr($path, 0, -strlen('AGENTS.md')).'AGENTS.override.md'] ?? null;

        return is_string($override) && trim($override) !== '' && $this->isEligibleText($override);
    }

    private function assertAllowedPath(string $path): void
    {
        if (strlen($path) > 512 || preg_match('//u', $path) !== 1
            || preg_match('~(?:^|/)(?:\.env(?:$|[./])|\.git(?:$|/)|\.ssh(?:$|/)|\.codex(?:$|/)|\.aws(?:$|/)|\.mcp\.json(?:$|/)|auth\.json(?:$|/)|credentials?(?:[./]|$)|secrets?(?:[./]|$)|id_(?:rsa|ed25519)(?:[./]|$))|\.(?:pem|key|p12|pfx)\z~i', $path)) {
            throw new DomainException('The selected context path is excluded.');
        }
    }

    private function isEligibleText(string $content): bool
    {
        if (str_contains($content, "\0") || preg_match('//u', $content) !== 1) {
            return false;
        }

        // Inspect escaped ASCII credential keys in embedded JSON as well as plain text.
        $screened = preg_replace_callback(
            '/\\\\u00([0-7][0-9a-f])/i',
            static fn (array $match): string => pack('H*', $match[1]),
            $content,
        );

        return $screened !== null
            && preg_match('~-----BEGIN [A-Z ]*PRIVATE KEY-----|\b(?:sk-(?:proj-)?[A-Za-z0-9_-]{20,}|gh[pousr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}|(?:AKIA|ASIA)[A-Z0-9]{16})\b~i', $screened) === 0
            && preg_match('~(?:^|[\s{,])["\']?[A-Z0-9_-]*(?:TOKEN|PASSWORD|SECRET|API[_-]?KEY)["\']?\s*[:=]\s*["\']?[^\s"\',}\]]+~i', $screened) === 0;
    }
}
