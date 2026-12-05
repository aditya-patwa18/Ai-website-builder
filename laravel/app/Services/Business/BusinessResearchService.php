<?php

namespace App\Services\Business;

use App\Models\Project;
use App\Models\ProjectAsset;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser as PdfParser;

class BusinessResearchService
{
    private const SOCIAL_HOSTS = [
        'instagram.com',
        'www.instagram.com',
        'facebook.com',
        'www.facebook.com',
        'fb.com',
        'linkedin.com',
        'www.linkedin.com',
        'x.com',
        'twitter.com',
        'www.tiktok.com',
        'tiktok.com',
    ];

    public function research(Project $project): array
    {
        $inputs = $project->business_inputs ?? [];
        $businessName = trim((string) ($inputs['businessName'] ?? ''));
        $city = trim((string) ($inputs['city'] ?? ''));
        $googleUrl = trim((string) ($inputs['googleBusinessUrl'] ?? ''));
        $socialLinks = $this->normalizeLinks($inputs['socialLinks'] ?? []);
        $notes = trim((string) ($inputs['notes'] ?? ''));

        $verifiedFacts = [];
        if ($businessName !== '') {
            $verifiedFacts['businessName'] = $businessName;
        }
        if ($city !== '') {
            $verifiedFacts['city'] = $city;
        }
        if ($notes !== '') {
            $verifiedFacts['ownerNotes'] = $notes;
        }

        $extractedDocuments = [];
        $uploadedPhotos = [];
        $webSnippets = [];
        $blockedSources = [];
        $sources = [];

        $phonesBySource = [];
        $emailsBySource = [];

        foreach ($project->assets()->get() as $asset) {
            if ($asset->asset_type === 'photo') {
                $uploadedPhotos[] = [
                    'id' => $asset->id,
                    'name' => $asset->original_name,
                    'url' => url($asset->public_url),
                ];
                continue;
            }

            $text = $asset->extracted_text;
            if ($text === null || $text === '') {
                $text = $this->extractAssetText($asset);
                if ($text !== '') {
                    $asset->extracted_text = $text;
                    $asset->save();
                }
            }

            if ($text !== '') {
                $label = "Uploaded file ({$asset->original_name})";
                $extractedDocuments[] = "### {$label}\n{$text}";
                $sources[] = ['type' => 'file', 'label' => $asset->original_name];
                $this->collectContactSignals($text, $label, $phonesBySource, $emailsBySource);
            }
        }

        $allUrls = [];
        if ($googleUrl !== '') {
            $allUrls[] = ['url' => $googleUrl, 'label' => 'Google Business Listing'];
        }
        foreach ($socialLinks as $link) {
            $allUrls[] = ['url' => $link, 'label' => $this->hostLabel($link)];
        }

        foreach ($allUrls as $item) {
            $url = $item['url'];
            $label = $item['label'];
            $fetch = $this->fetchUrlGracefully($url);

            if ($fetch['blocked']) {
                $blockedSources[] = [
                    'url' => $url,
                    'label' => $label,
                    'reason' => $fetch['reason'],
                ];
                $sources[] = ['type' => 'link_blocked', 'label' => $label, 'url' => $url];
                continue;
            }

            if (! empty($fetch['text'])) {
                $snippet = substr($fetch['text'], 0, 2500);
                $webSnippets[] = "### Source: {$label} ({$url})\n{$snippet}";
                $sources[] = ['type' => 'link', 'label' => $label, 'url' => $url];
                $this->collectContactSignals($fetch['text'], $label, $phonesBySource, $emailsBySource);
            }
        }

        $disambiguation = [];
        if ($businessName !== '') {
            $query = trim($businessName . ($city !== '' ? " {$city}" : ''));
            $searchResults = $this->searchWeb($query);

            foreach ($searchResults as $idx => $res) {
                $webSnippets[] = "- [{$res['title']}]({$res['url']}): {$res['snippet']}";
                $sources[] = ['type' => 'web_search', 'label' => $res['title'], 'url' => $res['url']];
                $this->collectContactSignals($res['title'] . ' ' . $res['snippet'], "Web Search: {$res['title']}", $phonesBySource, $emailsBySource);
            }

            $disambiguation = $this->detectMultipleBusinesses($businessName, $searchResults);
        }

        $conflicts = [];
        $uniquePhones = $this->uniqueSignals($phonesBySource);
        if (count($uniquePhones) > 1) {
            $conflicts[] = [
                'field' => 'phone',
                'label' => 'Phone Number',
                'values' => $uniquePhones,
            ];
        } elseif (count($uniquePhones) === 1) {
            $verifiedFacts['phone'] = $uniquePhones[0]['value'];
        }

        $uniqueEmails = $this->uniqueSignals($emailsBySource);
        if (count($uniqueEmails) > 1) {
            $conflicts[] = [
                'field' => 'email',
                'label' => 'Email Address',
                'values' => $uniqueEmails,
            ];
        } elseif (count($uniqueEmails) === 1) {
            $verifiedFacts['email'] = $uniqueEmails[0]['value'];
        }

        if (! empty($socialLinks)) {
            $verifiedFacts['socialLinks'] = $socialLinks;
        }
        if ($googleUrl !== '') {
            $verifiedFacts['googleBusinessUrl'] = $googleUrl;
        }

        $pendingQuestions = [];
        if (! empty($blockedSources)) {
            $blockedList = implode(', ', array_map(fn ($b) => $b['label'], $blockedSources));
            $pendingQuestions[] = "These social/external links blocked automated reading ({$blockedList}). Paste any bio, services, or hours from them if you'd like them included.";
        }
        if (empty($uniquePhones) && empty($uniqueEmails) && $businessName !== '') {
            $pendingQuestions[] = 'No verified phone number or email was found in your sources. Add your contact details if you want them shown on the site (we never invent contact info).';
        }

        $needsClarification = ! empty($disambiguation) || ! empty($conflicts);

        return [
            'verifiedFacts' => $verifiedFacts,
            'uploadedPhotos' => $uploadedPhotos,
            'extractedDocuments' => $extractedDocuments,
            'webSnippets' => $webSnippets,
            'sources' => $sources,
            'blockedSources' => $blockedSources,
            'disambiguation' => $disambiguation,
            'conflicts' => $conflicts,
            'pendingQuestions' => $pendingQuestions,
            'needsClarification' => $needsClarification,
        ];
    }

    private function extractAssetText(ProjectAsset $asset): string
    {
        $fullPath = Storage::disk('public')->path($asset->storage_path);
        if (! file_exists($fullPath)) {
            return '';
        }

        $ext = strtolower(pathinfo($asset->original_name, PATHINFO_EXTENSION));
        try {
            if ($ext === 'pdf') {
                $parser = new PdfParser();
                $pdf = $parser->parseFile($fullPath);
                return trim($pdf->getText());
            }

            if (in_array($ext, ['txt', 'csv', 'tsv', 'json', 'md'], true)) {
                return trim((string) file_get_contents($fullPath));
            }
        } catch (\Throwable $e) {
            Log::warning("Failed to extract text from asset {$asset->id}: {$e->getMessage()}");
        }

        return '';
    }

    private function fetchUrlGracefully(string $url): array
    {
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return ['blocked' => false, 'text' => '', 'reason' => 'Invalid URL'];
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'en-US,en;q=0.9',
                ])
                ->get($url);

            $status = $response->status();
            $body = $response->body();

            if (in_array($status, [401, 403, 429, 999], true)) {
                return [
                    'blocked' => true,
                    'text' => '',
                    'reason' => "Site blocked automated access (HTTP {$status}).",
                ];
            }

            $lower = strtolower($body);
            $looksLikeLoginWall = (
                in_array($host, self::SOCIAL_HOSTS, true) &&
                (str_contains($lower, 'log in') || str_contains($lower, 'login') || str_contains($lower, 'sign up') || str_contains($lower, 'checkpoint'))
            ) || str_contains($lower, 'cf-browser-verification') || str_contains($lower, 'captcha');

            if ($looksLikeLoginWall && strlen(strip_tags($body)) < 800) {
                return [
                    'blocked' => true,
                    'text' => '',
                    'reason' => 'Social site requires login or anti-bot verification.',
                ];
            }

            if (! $response->successful()) {
                return [
                    'blocked' => true,
                    'text' => '',
                    'reason' => "Unable to fetch URL (HTTP {$status}).",
                ];
            }

            $extracted = $this->extractHtmlMetadataAndText($body);
            if ($extracted === '' && in_array($host, self::SOCIAL_HOSTS, true)) {
                return [
                    'blocked' => true,
                    'text' => '',
                    'reason' => 'Social page returned no readable public content.',
                ];
            }

            return ['blocked' => false, 'text' => $extracted, 'reason' => null];
        } catch (\Throwable $e) {
            return [
                'blocked' => in_array($host, self::SOCIAL_HOSTS, true),
                'text' => '',
                'reason' => 'Connection failed or timed out: ' . $e->getMessage(),
            ];
        }
    }

    private function extractHtmlMetadataAndText(string $html): string
    {
        $parts = [];

        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            $parts[] = 'Title: ' . html_entity_decode(trim(strip_tags($m[1])));
        }

        if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']+)["\']/is', $html, $m)) {
            $parts[] = 'Description: ' . html_entity_decode(trim($m[1]));
        }

        // Extract JSON-LD structured data if present
        if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $matches)) {
            foreach ($matches[1] as $jsonRaw) {
                $decoded = json_decode(trim($jsonRaw), true);
                if (is_array($decoded)) {
                    $parts[] = 'Structured Data: ' . json_encode($decoded, JSON_UNESCAPED_SLASHES);
                }
            }
        }

        $clean = preg_replace('/<(script|style|noscript)[^>]*>.*?<\/\1>/is', ' ', $html) ?? $html;
        $text = html_entity_decode(strip_tags($clean));
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');

        if ($text !== '') {
            $parts[] = 'Page Text: ' . substr($text, 0, 2000);
        }

        return implode("\n", $parts);
    }

    private function searchWeb(string $query): array
    {
        $googleKey = trim((string) config('ai.google_search.api_key'));
        $googleCx = trim((string) config('ai.google_search.cx'));

        if ($googleKey !== '' && $googleCx !== '') {
            try {
                $resp = Http::timeout(10)->get('https://www.googleapis.com/customsearch/v1', [
                    'key' => $googleKey,
                    'cx' => $googleCx,
                    'q' => $query,
                    'num' => 6,
                ]);
                if ($resp->successful()) {
                    $items = $resp->json('items') ?? [];
                    return array_map(fn ($item) => [
                        'title' => $item['title'] ?? '',
                        'url' => $item['link'] ?? '',
                        'snippet' => $item['snippet'] ?? '',
                    ], $items);
                }
            } catch (\Throwable $e) {
                Log::warning('Google Custom Search failed: ' . $e->getMessage());
            }
        }

        // Fallback: DuckDuckGo HTML search (no API key required)
        try {
            $resp = Http::timeout(10)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                ])
                ->asForm()
                ->post('https://html.duckduckgo.com/html/', ['q' => $query]);

            if (! $resp->successful()) {
                return [];
            }

            $html = $resp->body();
            $results = [];
            if (preg_match_all('/<a[^>]+class="result__a"[^>]+href="([^"]+)"[^>]*>(.*?)<\/a>.*?<a[^>]+class="result__snippet"[^>]*>(.*?)<\/a>/is', $html, $matches, PREG_SET_ORDER)) {
                foreach (array_slice($matches, 0, 6) as $m) {
                    $results[] = [
                        'url' => html_entity_decode($m[1]),
                        'title' => trim(strip_tags(html_entity_decode($m[2]))),
                        'snippet' => trim(strip_tags(html_entity_decode($m[3]))),
                    ];
                }
            }

            return $results;
        } catch (\Throwable $e) {
            Log::warning('DuckDuckGo search failed: ' . $e->getMessage());
            return [];
        }
    }

    private function detectMultipleBusinesses(string $businessName, array $searchResults): array
    {
        if (count($searchResults) < 2) {
            return [];
        }

        $candidates = [];
        $seenDomains = [];
        $needle = strtolower($businessName);

        foreach ($searchResults as $idx => $res) {
            $title = $res['title'] ?? '';
            $url = $res['url'] ?? '';
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $host = preg_replace('/^www\./', '', $host) ?? $host;

            // Skip aggregator directories when looking for distinct business entities unless they represent distinct locations
            if ($host === '' || isset($seenDomains[$host])) {
                continue;
            }
            if (str_contains(strtolower($title), $needle)) {
                $seenDomains[$host] = true;
                $candidates[] = [
                    'id' => 'cand_' . ($idx + 1),
                    'name' => $title,
                    'url' => $url,
                    'domain' => $host,
                    'snippet' => $res['snippet'] ?? '',
                ];
            }
        }

        // Only trigger disambiguation if 2+ distinct non-social domains appear with different descriptions
        $nonSocial = array_values(array_filter($candidates, fn ($c) => ! in_array($c['domain'], self::SOCIAL_HOSTS, true)));
        if (count($nonSocial) >= 2) {
            return array_slice($nonSocial, 0, 4);
        }

        return [];
    }

    private function collectContactSignals(string $text, string $sourceLabel, array &$phonesBySource, array &$emailsBySource): void
    {
        if (preg_match_all('/(?:\+?\d{1,3}[\s.-]?)?(?:\(?\d{3}\)?[\s.-]?)\d{3}[\s.-]?\d{4}/', $text, $phoneMatches)) {
            foreach ($phoneMatches[0] as $rawPhone) {
                $digits = preg_replace('/\D+/', '', $rawPhone);
                if (strlen($digits) >= 10 && strlen($digits) <= 15) {
                    $phonesBySource[$digits] = [
                        'value' => trim($rawPhone),
                        'source' => $sourceLabel,
                    ];
                }
            }
        }

        if (preg_match_all('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $text, $emailMatches)) {
            foreach ($emailMatches[0] as $email) {
                $norm = strtolower(trim($email));
                $emailsBySource[$norm] = [
                    'value' => $norm,
                    'source' => $sourceLabel,
                ];
            }
        }
    }

    private function uniqueSignals(array $byKey): array
    {
        return array_values($byKey);
    }

    private function normalizeLinks(mixed $links): array
    {
        if (is_string($links)) {
            $links = preg_split('/[\r\n,]+/', $links) ?: [];
        }
        if (! is_array($links)) {
            return [];
        }

        return array_values(array_filter(array_map('trim', $links), fn ($l) => $l !== ''));
    }

    private function hostLabel(string $url): string
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        return $host !== '' ? preg_replace('/^www\./', '', $host) : 'External Link';
    }
}
