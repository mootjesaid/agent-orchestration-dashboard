<?php

namespace App\Actions\Repositories;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ResearchCache
{
    /**
     * @param  list<string>  $sources  Official HTTPS sources selected by the caller
     */
    public function remember(
        string $question,
        string $version,
        string $contextDigest,
        array $sources,
        string $conclusion,
        string $uncertainty,
    ): string {
        $key = $this->lookupKey($question, $version, $contextDigest);
        if ($sources === [] || count($sources) > 16 || trim($conclusion) === ''
            || strlen($conclusion) > 16_384 || strlen($uncertainty) > 8_192) {
            throw new DomainException('Research evidence is missing or exceeds its size limit.');
        }
        foreach ($sources as $source) {
            $url = parse_url($source);
            if (strlen($source) > 2048 || filter_var($source, FILTER_VALIDATE_URL) === false
                || ($url['scheme'] ?? null) !== 'https' || isset($url['user']) || isset($url['pass'])) {
                throw new DomainException('Research sources require HTTPS URLs without credentials.');
            }
        }

        $sources = array_values(array_unique($sources));
        sort($sources, SORT_STRING);
        $checkedAt = now()->getTimestamp();
        $evidence = json_encode([
            'observation' => (string) Str::uuid(),
            'question' => trim($question),
            'version' => trim($version),
            'context' => $contextDigest,
            'sources' => $sources,
            'conclusion' => $conclusion,
            'uncertainty' => $uncertainty,
        ], JSON_THROW_ON_ERROR);
        $digest = hash('sha256', $checkedAt."\n".$evidence);

        DB::table('context_research')->insert([
            'digest' => $digest,
            'lookup_key' => $key,
            'checked_at' => $checkedAt,
            'evidence' => $evidence,
        ]);

        return $digest;
    }

    /** @return array{digest: string, checked_at: int, evidence: string}|null */
    public function findFresh(string $question, string $version, string $contextDigest, int $maxAgeSeconds): ?array
    {
        if ($maxAgeSeconds < 1) {
            throw new DomainException('Supply a positive research freshness window.');
        }

        $now = now()->getTimestamp();
        $row = DB::table('context_research')
            ->where('lookup_key', $this->lookupKey($question, $version, $contextDigest))
            ->whereBetween('checked_at', [$now - $maxAgeSeconds, $now])
            ->orderByDesc('checked_at')
            ->orderByDesc('id')
            ->first();

        return $row === null ? null : $this->evidence($row);
    }

    /** @return array{digest: string, checked_at: int, evidence: string}|null */
    public function find(string $digest): ?array
    {
        $row = DB::table('context_research')->where('digest', $digest)->first();

        return $row === null ? null : $this->evidence($row);
    }

    /** @return array{digest: string, checked_at: int, evidence: string} */
    private function evidence(\stdClass $row): array
    {
        return [
            'digest' => (string) $row->digest,
            'checked_at' => (int) $row->checked_at,
            'evidence' => (string) $row->evidence,
        ];
    }

    private function lookupKey(string $question, string $version, string $contextDigest): string
    {
        $question = trim($question);
        $version = trim($version);
        if ($question === '' || strlen($question) > 4096 || $version === '' || strlen($version) > 256
            || ! preg_match('/\A[a-f0-9]{64}\z/', $contextDigest)) {
            throw new DomainException('Research requires a bounded question, version and context digest.');
        }

        return hash('sha256', json_encode([1, $question, $version, $contextDigest], JSON_THROW_ON_ERROR));
    }
}
