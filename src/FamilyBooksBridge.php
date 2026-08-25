<?php

declare(strict_types=1);

namespace PottsDescendantStoryBook;

use Fisharebest\Webtrees\Webtrees;
use Throwable;

/**
 * Read-only compatibility bridge for Potts Family Books 1.0.6 and later.
 *
 * Live books remain owned by Potts Family Books under data/family-books/.
 * This bridge never edits that catalogue. It builds a request-local index of
 * explicit webtrees person shortcodes so descendant profiles can link to the
 * same visible book chapters with optional, clearly attributed excerpts.
 */
final class FamilyBooksBridge
{
    private const BOOK_DATA_DIR = 'family-books';
    private const MAX_EXCERPT_LENGTH = 520;
    private const CONTEXT_RADIUS = 1100;

    private ?string $rootOverride;
    private string $status = 'unresolved';

    /** @var array<string,array<string,list<array<string,mixed>>>> */
    private array $indexCache = [];

    /** @var array<string,mixed>|null */
    private ?array $settingsCache = null;

    /** @var array<string,array{status:string,note:string,updated:string}>|null */
    private ?array $chapterNotesCache = null;

    public function __construct(?string $rootPath = null)
    {
        $this->rootOverride = $rootPath !== null ? rtrim($rootPath, '/\\') : null;
    }

    public function isAvailable(): bool
    {
        $root = $this->rootPath();
        $booksFile = $root . DIRECTORY_SEPARATOR . 'books.json';

        if (!is_dir($root) || !is_file($booksFile) || !is_readable($booksFile)) {
            $this->status = 'unavailable';
            return false;
        }

        $this->status = 'available';
        return true;
    }

    public function status(): string
    {
        if ($this->status === 'unresolved') {
            $this->isAvailable();
        }

        return $this->status;
    }

    /**
     * @return list<array{
     *   key:string,
     *   book_slug:string,
     *   book_title:string,
     *   book_subtitle:string,
     *   book_author:string,
     *   book_editor:string,
     *   book_year:string,
     *   chapter_slug:string,
     *   chapter_title:string,
     *   book_url:string,
     *   chapter_url:string,
     *   excerpt:string,
     *   visibility:string
     * }>
     */
    public function referencesFor(
        string $xref,
        bool $manager,
        string $baseUrl,
        bool $includeExcerpts
    ): array {
        $xref = trim($xref);
        if ($xref === '' || !$this->isAvailable()) {
            return [];
        }

        $index = $this->index($manager);
        $matches = $index[$xref] ?? $index[strtoupper($xref)] ?? [];
        if ($matches === []) {
            return [];
        }

        $references = [];
        foreach ($matches as $match) {
            $bookSlug = (string) ($match['book_slug'] ?? '');
            $chapterSlug = (string) ($match['chapter_slug'] ?? '');
            $key = $bookSlug . '|' . $chapterSlug;

            $bookUrl = $baseUrl !== '' ? $this->urlWithQuery($baseUrl, ['book' => $bookSlug]) : '';
            $chapterUrl = $baseUrl !== '' ? $this->urlWithQuery($baseUrl, [
                'book' => $bookSlug,
                'chapter' => $chapterSlug,
            ]) : '';

            $rawHtml = (string) ($match['raw_html'] ?? '');
            $offset = max(0, (int) ($match['offset'] ?? 0));
            $display = trim((string) ($match['display'] ?? ''));

            $references[] = [
                'key' => $key,
                'book_slug' => $bookSlug,
                'book_title' => (string) ($match['book_title'] ?? ''),
                'book_subtitle' => (string) ($match['book_subtitle'] ?? ''),
                'book_author' => (string) ($match['book_author'] ?? ''),
                'book_editor' => (string) ($match['book_editor'] ?? ''),
                'book_year' => (string) ($match['book_year'] ?? ''),
                'chapter_slug' => $chapterSlug,
                'chapter_title' => (string) ($match['chapter_title'] ?? ''),
                'book_url' => $bookUrl,
                'chapter_url' => $chapterUrl,
                'excerpt' => $includeExcerpts ? $this->excerptFromHtml($rawHtml, $offset, $display, $xref) : '',
                'visibility' => (string) ($match['visibility'] ?? 'published'),
            ];
        }

        usort($references, static function (array $left, array $right): int {
            $book = strnatcasecmp((string) ($left['book_title'] ?? ''), (string) ($right['book_title'] ?? ''));
            if ($book !== 0) {
                return $book;
            }

            return strnatcasecmp((string) ($left['chapter_title'] ?? ''), (string) ($right['chapter_title'] ?? ''));
        });

        return $references;
    }

    /** @return array<string,list<array<string,mixed>>> */
    private function index(bool $manager): array
    {
        $cacheKey = $manager ? 'manager' : 'public';
        if (isset($this->indexCache[$cacheKey])) {
            return $this->indexCache[$cacheKey];
        }

        $index = [];
        $books = $this->loadBooks();
        $settings = $this->loadSettings();
        $showExampleBook = (bool) ($settings['show_example_book'] ?? true);

        foreach ($books as $book) {
            if (!is_array($book)) {
                continue;
            }

            $bookSlug = $this->cleanSlug((string) ($book['slug'] ?? ''));
            if ($bookSlug === '') {
                continue;
            }

            // Potts Family Books hides its example book for managers and
            // visitors alike when that library setting is switched off.
            if (!$showExampleBook && $this->isExampleBookSlug($bookSlug)) {
                continue;
            }

            $bookPublished = $this->isBookPublished($book);
            if (!$manager && !$bookPublished) {
                continue;
            }

            $chapters = is_array($book['chapters'] ?? null) ? $book['chapters'] : [];
            foreach ($chapters as $chapter) {
                if (!is_array($chapter)) {
                    continue;
                }

                $chapterSlug = $this->cleanSlug((string) ($chapter['slug'] ?? ''));
                if ($chapterSlug === '') {
                    continue;
                }

                $chapterPublished = $this->isChapterPublished($bookSlug, $chapter);
                if (!$manager && !$chapterPublished) {
                    continue;
                }

                $chapterFile = $this->chapterFile($bookSlug, $chapterSlug);
                if ($chapterFile === null || !is_readable($chapterFile)) {
                    continue;
                }

                $rawHtml = (string) file_get_contents($chapterFile);
                if ($rawHtml === '') {
                    continue;
                }

                $mentions = $this->personShortcodes($rawHtml);
                foreach ($mentions as $mention) {
                    $xref = (string) ($mention['xref'] ?? '');
                    if ($xref === '') {
                        continue;
                    }

                    $reference = [
                        'book_slug' => $bookSlug,
                        'book_title' => $this->cleanText((string) ($book['title'] ?? $bookSlug)),
                        'book_subtitle' => $this->cleanText((string) ($book['subtitle'] ?? '')),
                        'book_author' => $this->cleanText((string) ($book['author'] ?? '')),
                        'book_editor' => $this->cleanText((string) ($book['editor'] ?? '')),
                        'book_year' => $this->cleanText((string) ($book['year'] ?? '')),
                        'chapter_slug' => $chapterSlug,
                        'chapter_title' => $this->cleanText((string) ($chapter['title'] ?? $chapterSlug)),
                        'raw_html' => $rawHtml,
                        'offset' => (int) ($mention['offset'] ?? 0),
                        'display' => $this->cleanText((string) ($mention['display'] ?? '')),
                        'visibility' => ($bookPublished && $chapterPublished) ? 'published' : 'manager_draft',
                    ];

                    $normalised = strtoupper($xref);
                    $dedupeKey = $bookSlug . '|' . $chapterSlug;
                    if (!isset($index[$normalised])) {
                        $index[$normalised] = [];
                    }

                    $alreadyIndexed = false;
                    foreach ($index[$normalised] as $existing) {
                        if (($existing['book_slug'] ?? '') . '|' . ($existing['chapter_slug'] ?? '') === $dedupeKey) {
                            $alreadyIndexed = true;
                            break;
                        }
                    }

                    if (!$alreadyIndexed) {
                        $index[$normalised][] = $reference;
                    }
                }
            }
        }

        $this->indexCache[$cacheKey] = $index;
        if ($this->status !== 'error') {
            $this->status = 'active';
        }

        return $this->indexCache[$cacheKey];
    }

    /** @return list<array<string,mixed>> */
    private function loadBooks(): array
    {
        $file = $this->rootPath() . DIRECTORY_SEPARATOR . 'books.json';
        if (!is_readable($file)) {
            $this->status = 'unavailable';
            return [];
        }

        try {
            $decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            $this->status = 'error';
            return [];
        }

        if (!is_array($decoded)) {
            $this->status = 'error';
            return [];
        }

        $books = $decoded['books'] ?? $decoded;
        return is_array($books) ? array_values(array_filter($books, 'is_array')) : [];
    }

    /** @return array<string,mixed> */
    private function loadSettings(): array
    {
        if ($this->settingsCache !== null) {
            return $this->settingsCache;
        }

        $file = $this->rootPath() . DIRECTORY_SEPARATOR . 'settings.json';
        if (!is_readable($file)) {
            return $this->settingsCache = [];
        }

        try {
            $decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return $this->settingsCache = [];
        }

        if (!is_array($decoded)) {
            return $this->settingsCache = [];
        }

        $settings = $decoded['settings'] ?? $decoded;
        return $this->settingsCache = is_array($settings) ? $settings : [];
    }

    private function isExampleBookSlug(string $bookSlug): bool
    {
        return $bookSlug === 'example-english-royal-family';
    }

    /** @param array<string,mixed> $book */
    private function isBookPublished(array $book): bool
    {
        if (!array_key_exists('published', $book)) {
            return true;
        }

        return !($book['published'] === false || $book['published'] === '0' || $book['published'] === 0);
    }

    /** @param array<string,mixed> $chapter */
    private function isChapterPublished(string $bookSlug, array $chapter): bool
    {
        if (array_key_exists('published', $chapter)
            && ($chapter['published'] === false || $chapter['published'] === '0' || $chapter['published'] === 0)) {
            return false;
        }

        $chapterSlug = $this->cleanSlug((string) ($chapter['slug'] ?? ''));
        if ($bookSlug === '' || $chapterSlug === '') {
            return false;
        }

        $notes = $this->loadChapterNotes();
        $note = $notes[$bookSlug . '/' . $chapterSlug] ?? ['status' => 'needs-review'];

        return (string) ($note['status'] ?? '') === 'published';
    }

    /** @return array<string,array{status:string,note:string,updated:string}> */
    private function loadChapterNotes(): array
    {
        if ($this->chapterNotesCache !== null) {
            return $this->chapterNotesCache;
        }

        $file = $this->rootPath() . DIRECTORY_SEPARATOR . 'chapter-notes.json';
        if (!is_readable($file)) {
            return $this->chapterNotesCache = [];
        }

        try {
            $decoded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return $this->chapterNotesCache = [];
        }

        if (!is_array($decoded)) {
            return $this->chapterNotesCache = [];
        }

        $notes = is_array($decoded['chapters'] ?? null) ? $decoded['chapters'] : $decoded;
        $clean = [];
        $validStatuses = ['draft', 'needs-review', 'needs-source', 'image-missing', 'ready', 'published'];

        foreach ($notes as $key => $note) {
            if (!is_string($key) || !is_array($note)) {
                continue;
            }

            $key = trim(str_replace('\\', '/', $key));
            if (preg_match('/^[a-z0-9-]+\/[a-z0-9-]+$/', $key) !== 1) {
                continue;
            }

            $status = (string) ($note['status'] ?? 'needs-review');
            if (!in_array($status, $validStatuses, true)) {
                $status = 'needs-review';
            }

            $clean[$key] = [
                'status' => $status,
                'note' => $this->cleanText((string) ($note['note'] ?? '')),
                'updated' => $this->cleanText((string) ($note['updated'] ?? '')),
            ];
        }

        return $this->chapterNotesCache = $clean;
    }

    /** @return list<array{xref:string,display:string,offset:int}> */
    private function personShortcodes(string $html): array
    {
        $mentions = [];
        $seen = [];

        if (preg_match_all('/\[\[\s*([^|\]\s]+)\s*(?:\|\s*([^\]]*))?\]\]/u', $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
            return [];
        }

        foreach ($matches as $match) {
            $xref = trim((string) ($match[1][0] ?? ''));
            if ($xref === '' || in_array(strtolower($xref), ['book-image', 'image', 'media'], true)) {
                continue;
            }

            // A GEDCOM XREF is deliberately accepted without assuming I/F/S/M
            // prefixes, because modern webtrees sites may use neutral X IDs.
            if (preg_match('/^[A-Za-z][A-Za-z0-9:_-]*$/', $xref) !== 1) {
                continue;
            }

            $displayRaw = trim((string) ($match[2][0] ?? ''));
            $displayParts = $displayRaw !== '' ? explode('|', $displayRaw) : [];
            $display = trim((string) ($displayParts[0] ?? ''));
            $offset = max(0, (int) ($match[0][1] ?? 0));
            $dedupe = strtoupper($xref);

            if (isset($seen[$dedupe])) {
                continue;
            }

            $seen[$dedupe] = true;
            $mentions[] = [
                'xref' => $xref,
                'display' => $display,
                'offset' => $offset,
            ];
        }

        return $mentions;
    }

    private function excerptFromHtml(string $html, int $offset, string $display, string $xref): string
    {
        if ($html === '') {
            return '';
        }

        $start = max(0, $offset - self::CONTEXT_RADIUS);
        $length = min(strlen($html) - $start, self::CONTEXT_RADIUS * 2);
        $context = substr($html, $start, max(0, $length));

        $context = preg_replace('/<script\b[^>]*>.*?<\/script>/isu', ' ', $context) ?? $context;
        $context = preg_replace('/<style\b[^>]*>.*?<\/style>/isu', ' ', $context) ?? $context;
        $context = preg_replace('/\[\[\s*book-image\s*\|[^\]]+\]\]/iu', ' ', $context) ?? $context;
        $context = preg_replace_callback('/\[\[\s*([^|\]\s]+)\s*(?:\|\s*([^\]]*))?\]\]/u', static function (array $match): string {
            $xrefValue = trim((string) ($match[1] ?? ''));
            $displayRaw = trim((string) ($match[2] ?? ''));
            if ($displayRaw === '') {
                return $xrefValue;
            }

            $parts = explode('|', $displayRaw);
            $label = trim((string) ($parts[0] ?? ''));
            return $label !== '' ? $label : $xrefValue;
        }, $context) ?? $context;
        $context = preg_replace('/<\s*(?:br|\/p|\/div|\/section|\/article|\/li|\/h[1-6])\s*[^>]*>/iu', "\n\n", $context) ?? $context;
        $context = html_entity_decode(strip_tags($context), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $context = preg_replace('/[\t ]+/u', ' ', $context) ?? $context;
        $context = preg_replace('/\h*\R\h*/u', "\n", $context) ?? $context;
        $context = preg_replace('/\n{3,}/u', "\n\n", $context) ?? $context;
        $context = trim($context);

        if ($context === '') {
            return '';
        }

        $needle = $display !== '' ? $display : $xref;
        $paragraphs = preg_split('/\n{2,}/u', $context) ?: [$context];
        $selected = '';
        foreach ($paragraphs as $paragraph) {
            if ($needle !== '' && mb_stripos($paragraph, $needle) !== false) {
                $selected = trim($paragraph);
                break;
            }
        }

        if ($selected === '') {
            $selected = trim(implode(' ', $paragraphs));
        }

        return $this->truncateAround($selected, $needle, self::MAX_EXCERPT_LENGTH);
    }

    private function chapterFile(string $bookSlug, string $chapterSlug): ?string
    {
        $root = realpath($this->rootPath());
        $file = realpath($this->rootPath() . DIRECTORY_SEPARATOR . $bookSlug . DIRECTORY_SEPARATOR . $chapterSlug . '.html');

        if ($root === false || $file === false || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file)) {
            return null;
        }

        return $file;
    }

    private function rootPath(): string
    {
        if ($this->rootOverride !== null) {
            return $this->rootOverride;
        }

        $dataDir = '';
        try {
            if (defined(Webtrees::class . '::DATA_DIR')) {
                $dataDir = (string) Webtrees::DATA_DIR;
            }
        } catch (Throwable) {
            $dataDir = '';
        }

        if ($dataDir === '') {
            $dataDir = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR;
        }

        return rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $dataDir), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . self::BOOK_DATA_DIR;
    }

    /** @param array<string,string> $query */
    private function urlWithQuery(string $baseUrl, array $query): string
    {
        if ($baseUrl === '') {
            return '';
        }

        $separator = str_contains($baseUrl, '?') ? '&' : '?';
        return $baseUrl . $separator . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private function cleanSlug(string $value): string
    {
        $value = strtolower(trim($value));
        return preg_match('/^[a-z0-9][a-z0-9-]*$/', $value) === 1 ? $value : '';
    }

    private function cleanText(string $value): string
    {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/[\t ]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s*\R\s*/u', ' ', $value) ?? $value;

        return trim($value);
    }

    private function truncateAround(string $text, string $needle, int $limit): string
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) <= $limit) {
            return $text;
        }

        $position = $needle !== '' ? mb_stripos($text, $needle) : false;
        $start = $position === false ? 0 : max(0, (int) $position - (int) floor($limit * 0.35));
        $excerpt = mb_substr($text, $start, $limit);

        if ($start > 0) {
            $space = mb_strpos($excerpt, ' ');
            if ($space !== false && $space < 80) {
                $excerpt = mb_substr($excerpt, $space + 1);
            }
            $excerpt = '…' . ltrim($excerpt);
        }

        if ($start + $limit < mb_strlen($text)) {
            $space = mb_strrpos($excerpt, ' ');
            if ($space !== false && $space > mb_strlen($excerpt) - 80) {
                $excerpt = mb_substr($excerpt, 0, $space);
            }
            $excerpt = rtrim($excerpt, " \t\n\r\0\x0B,;:-") . '…';
        }

        return $excerpt;
    }
}
