<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application\Images;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Looks for freely licensed, high resolution photos of a product on Wikimedia Commons and Openverse.
 * Only licences that allow commercial use and modification are kept (CC0, public domain, CC BY, CC BY-SA),
 * and a result must actually mention the product (brand + model words) so a wrong photo is never attached.
 *
 * @phpstan-type Candidate array{url: string, width: int, license: string, author: string, source: string}
 */
final class FreeImageFinder
{
    private const UA = 'TechLiumCatalogImporter/1.0 (product photo import)';

    private const NOISE = '/\b(black|white|blue|bleu|noir|blanc|red|rouge|green|vert|orange|pink|rose|purple|violet|silver|gold|grey|gray|gris|beige|brown|yellow|jaune|mix|indigo|burgundy|transparent|clear|fc|fr|\d+\s?(gb|giga|go|tb|mm|w|m|cm|inch)|\d+[\/-]\d+)\b/u';

    private const GENERIC = ['case', 'cover', 'pro', 'max', 'plus', 'the', 'and', 'for', 'with', 'in', 'usb', 'cd'];

    /**
     * @return list<Candidate>
     */
    public function find(string $productName, int $wanted = 3, int $minWidth = 1000): array
    {
        $query = $this->cleanQuery($productName);
        // "flip7" is written "Flip 7" on Commons: try both spellings.
        $spaced = trim(preg_replace('/(?<=\p{L})(?=\d)|(?<=\d)(?=\p{L})/u', ' ', $query) ?? $query);
        $queries = array_values(array_unique([$query, $spaced]));
        $tokens = $this->tokens($query);

        if ($tokens === []) {
            return [];
        }

        $found = [];

        $sources = [];
        foreach ($queries as $q) {
            $sources[] = fn () => $this->commons($q);
        }
        $sources[] = fn () => $this->openverse($query);

        foreach ($sources as $source) {
            try {
                foreach ($source() as $row) {
                    if ($row['width'] >= $minWidth && $this->relevant($row['text'], $tokens)) {
                        unset($row['text']);
                        $found[$row['source'] ?: $row['url']] = $row;
                    }
                }
            } catch (Throwable) {
                // A failing source must not stop the other one.
            }

            if (count($found) >= $wanted) {
                break;
            }
        }

        return array_slice(array_values($found), 0, $wanted);
    }

    public function cleanQuery(string $name): string
    {
        $q = mb_strtolower($name);
        $q = str_replace('green lion', 'greenlion', $q);
        $q = preg_replace(self::NOISE, ' ', $q) ?? $q;
        $q = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $q) ?? $q;

        return trim(preg_replace('/\s+/', ' ', $q) ?? $q);
    }

    /**
     * @return list<string>
     */
    private function tokens(string $query): array
    {
        $tokens = array_filter(explode(' ', $query), fn (string $t) => mb_strlen($t) >= 2 && ! in_array($t, self::GENERIC, true));

        return array_values(array_unique($tokens));
    }

    /**
     * @param  list<string>  $tokens
     */
    private function relevant(string $text, array $tokens): bool
    {
        $text = mb_strtolower($text);
        $hay = preg_replace('/[^\p{L}\p{N}]/u', '', $text) ?? $text;
        $hits = 0;

        foreach ($tokens as $t) {
            if (str_contains($text, $t) || str_contains($hay, $t)) {
                $hits++;
            }
        }

        // The first word is the brand: it has to be there, plus most of the model words.
        $first = str_contains($text, $tokens[0]) || str_contains($hay, $tokens[0]);

        return $first && $hits >= max(1, (int) ceil(count($tokens) * 0.75));
    }

    /**
     * @return list<array{url: string, width: int, license: string, author: string, source: string, text: string}>
     */
    private function commons(string $query): array
    {
        $res = Http::withUserAgent(self::UA)->timeout(20)->get('https://commons.wikimedia.org/w/api.php', [
            'action' => 'query', 'format' => 'json', 'generator' => 'search', 'gsrnamespace' => 6,
            'gsrsearch' => $query.' filetype:bitmap', 'gsrlimit' => 15,
            'prop' => 'imageinfo', 'iiprop' => 'url|size|mime|extmetadata', 'iiurlwidth' => 2000,
        ])->json('query.pages') ?? [];

        $out = [];

        foreach ($res as $page) {
            $info = $page['imageinfo'][0] ?? null;
            $meta = $info['extmetadata'] ?? [];
            $license = (string) ($meta['LicenseShortName']['value'] ?? '');

            if (! $info || ! in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true) || ! $this->licenseAllowed($license)) {
                continue;
            }

            $out[] = [
                'url' => (string) ($info['thumburl'] ?? $info['url']),
                'width' => (int) ($info['thumbwidth'] ?? $info['width']),
                'license' => $license,
                'author' => trim(strip_tags((string) ($meta['Artist']['value'] ?? 'Wikimedia Commons'))),
                'source' => (string) ($info['descriptionurl'] ?? ''),
                'text' => (string) ($page['title'] ?? '').' '.strip_tags((string) ($meta['ImageDescription']['value'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * @return list<array{url: string, width: int, license: string, author: string, source: string, text: string}>
     */
    private function openverse(string $query): array
    {
        $res = Http::withUserAgent(self::UA)->timeout(20)->get('https://api.openverse.org/v1/images/', [
            'q' => $query, 'license_type' => 'commercial,modification', 'page_size' => 20, 'mature' => 'false',
        ])->json('results') ?? [];

        $out = [];

        foreach ($res as $r) {
            $license = strtoupper('CC '.($r['license'] ?? '').' '.($r['license_version'] ?? ''));

            if (! $this->licenseAllowed($license) || ! in_array(strtolower((string) ($r['filetype'] ?? '')), ['jpg', 'jpeg', 'png', 'webp'], true)) {
                continue;
            }

            $out[] = [
                'url' => (string) $r['url'],
                'width' => (int) ($r['width'] ?? 0),
                'license' => trim($license),
                'author' => (string) ($r['creator'] ?? 'Unknown'),
                'source' => (string) ($r['foreign_landing_url'] ?? ''),
                'text' => ($r['title'] ?? '').' '.implode(' ', array_column($r['tags'] ?? [], 'name')),
            ];
        }

        return $out;
    }

    private function licenseAllowed(string $license): bool
    {
        $l = strtolower($license);

        if ($l === '' || str_contains($l, 'nc') || str_contains($l, 'nd')) {
            return false;
        }

        return (bool) preg_match('/cc0|public domain|pdm|cc[- ]by/', $l);
    }
}
