<?php

namespace Tests\Feature;

use App\Actions\Repositories\ResearchCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResearchCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_cache_reuses_only_fresh_matching_evidence_and_preserves_old_references(): void
    {
        $cache = new ResearchCache;
        $context = str_repeat('a', 64);
        $url = 'https://example.org/docs';
        $old = $cache->remember('Which API?', '1.0', $context, [$url], 'Old response', '');
        $this->assertSame($old, $cache->findFresh('Which API?', '1.0', $context, 60)['digest']);
        $this->assertNull($cache->findFresh('Which API?', '2.0', $context, 60));
        $this->assertNull($cache->findFresh('Which API?', '1.0', str_repeat('b', 64), 60));

        $this->travel(61)->seconds();
        $this->assertNull($cache->findFresh('Which API?', '1.0', $context, 60));
        $new = $cache->remember('Which API?', '1.0', $context, [$url], 'New response', '');
        $this->assertSame($new, $cache->findFresh('Which API?', '1.0', $context, 60)['digest']);
        $this->assertStringContainsString('Old response', $cache->find($old)['evidence']);
        $this->assertDatabaseCount('context_research', 2);
    }

    public function test_a_same_second_correction_is_returned_by_fresh_lookup(): void
    {
        $this->freezeTime();
        $cache = new ResearchCache;
        $context = str_repeat('a', 64);
        $old = $cache->remember('Which API?', '1.0', $context, ['https://example.org/docs'], 'Old response', '');
        $new = $cache->remember('Which API?', '1.0', $context, ['https://example.org/docs'], 'Correction', '');

        $this->assertSame($cache->find($old)['checked_at'], $cache->find($new)['checked_at']);
        $this->assertSame($new, $cache->findFresh('Which API?', '1.0', $context, 60)['digest']);

        $restored = $cache->remember('Which API?', '1.0', $context, ['https://example.org/docs'], 'Old response', '');
        $this->assertSame($restored, $cache->findFresh('Which API?', '1.0', $context, 60)['digest']);
        $this->assertNotSame($old, $restored);
        $this->assertNotNull($cache->find($old));
    }
}
