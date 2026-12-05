<?php

declare(strict_types=1);

namespace App\Services\ClientTransfer\Support;

/**
 * Rewrites SEO-OPS internal references embedded in article content and article_meta
 * after media/articles/tasks were imported with new target IDs (P0-3, P0-4).
 *
 * Rules (deliberately narrow — never "remap every integer"):
 *  - SeoMedia ids:   HTML attribute data-seo-media-id, editor JSON keys
 *                    data-seo-media-id / seoMediaId / seo_media_id / media_id,
 *                    asset keys "local:{id}" and "wp-media:{id}".
 *  - Media paths:    /storage/<old path> → /storage/<new path> only when the
 *                    target allocated a different path for that media.
 *  - WordPress ids:  data-id, wp_attachment_id, wp:{id}, category_ids, wp_parent_id
 *                    are external and are NEVER touched.
 *  - Unresolvable internal media ids are removed (not left pointing at a random
 *    target row) and counted as missing references.
 */
final class ArticleReferenceRemapper
{
    private const MEDIA_ID_JSON_KEYS = ['data-seo-media-id', 'seoMediaId', 'seo_media_id', 'media_id'];

    /** @var array<int, int|null> */
    private array $mediaCache = [];

    /** @var array<string, int> */
    private array $stats = ['remapped' => 0, 'unresolved' => 0, 'paths' => 0];

    /**
     * @param  \Closure(string): ?int  $resolve  source ref ("media:12") → target id
     * @param  array<string, string>  $pathMap  source relative path → target relative path (only changed ones)
     */
    public function __construct(
        private readonly \Closure $resolve,
        private readonly array $pathMap = [],
    ) {}

    /**
     * @return array<string, int>
     */
    public function stats(): array
    {
        return $this->stats;
    }

    public function count(bool $resolved): void
    {
        $this->stats[$resolved ? 'remapped' : 'unresolved']++;
    }

    public function resetStats(): void
    {
        $this->stats = ['remapped' => 0, 'unresolved' => 0, 'paths' => 0];
    }

    public function mapMediaId(int|string|null $sourceId): ?int
    {
        if ($sourceId === null || ! is_numeric($sourceId) || (int) $sourceId <= 0) {
            return null;
        }
        $id = (int) $sourceId;
        if (! array_key_exists($id, $this->mediaCache)) {
            $this->mediaCache[$id] = ($this->resolve)('media:'.$id);
        }

        return $this->mediaCache[$id];
    }

    public function remapHtml(?string $html): ?string
    {
        if ($html === null || $html === '') {
            return $html;
        }

        if (stripos($html, 'data-seo-media-id') !== false) {
            $html = (string) preg_replace_callback(
                '/\s*\bdata-seo-media-id\s*=\s*(["\']?)(\d+)\1/i',
                function (array $m): string {
                    $target = $this->mapMediaId($m[2]);
                    if ($target === null) {
                        $this->stats['unresolved']++;

                        return '';
                    }
                    $this->stats['remapped']++;
                    $q = $m[1] === '' ? '"' : $m[1];
                    $lead = preg_match('/^\s/', $m[0]) === 1 ? ' ' : '';

                    return $lead.'data-seo-media-id='.$q.$target.$q;
                },
                $html,
            );
        }

        return $this->remapPaths($html);
    }

    public function remapPaths(string $text): string
    {
        if ($this->pathMap === [] || ! str_contains($text, 'seo_media')) {
            return $text;
        }
        foreach ($this->pathMap as $from => $to) {
            if ($from === $to || ! str_contains($text, $from)) {
                continue;
            }
            // Only whole path occurrences after a "/" (URL) or quote, never partial filenames.
            $count = 0;
            $text = (string) preg_replace('#(?<=[/"\'])'.preg_quote($from, '#').'(?=["\'?\#\s)<]|$)#', $to, $text, -1, $count);
            $this->stats['paths'] += $count;
        }

        return $text;
    }

    /**
     * Walks editor_document / blocks / meta JSON structures.
     */
    public function remapJson(mixed $value, ?string $key = null): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = $this->remapJson($v, is_string($k) ? $k : null);
            }

            return $out;
        }

        if ($key !== null && in_array($key, self::MEDIA_ID_JSON_KEYS, true) && (is_int($value) || (is_string($value) && ctype_digit($value)))) {
            if ((int) $value <= 0) {
                return $value;
            }
            $target = $this->mapMediaId($value);
            if ($target === null) {
                $this->stats['unresolved']++;

                return null;
            }
            $this->stats['remapped']++;

            return is_int($value) ? $target : (string) $target;
        }

        if (is_string($value)) {
            if (preg_match('/^(local|wp-media):(\d+)$/', $value, $m) === 1) {
                $target = $this->mapMediaId($m[2]);
                if ($target === null) {
                    $this->stats['unresolved']++;

                    return $value;
                }
                $this->stats['remapped']++;

                return $m[1].':'.$target;
            }
            if (str_contains($value, '<') && stripos($value, 'data-seo-media-id') !== false) {
                return $this->remapHtml($value);
            }

            return $this->remapPaths($value);
        }

        return $value;
    }

    /**
     * Remaps a JSON-encoded string column while keeping non-JSON values untouched.
     */
    public function remapJsonString(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return $raw;
        }
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $raw;
        }
        $remapped = $this->remapJson($decoded);
        if ($remapped === $decoded) {
            return $raw;
        }

        return json_encode($remapped, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function isLocalMediaUrl(string $url): bool
    {
        $url = trim($url);

        return $url !== '' && (str_contains($url, '/storage/uploads/seo_media/') || str_starts_with($url, 'uploads/seo_media/'));
    }
}
