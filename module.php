<?php

declare(strict_types=1);

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleGlobalInterface;
use Fisharebest\Webtrees\Module\ModuleGlobalTrait;
use Fisharebest\Webtrees\Module\ModuleMenuInterface;
use Fisharebest\Webtrees\Module\ModuleMenuTrait;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\View;
use PottsDescendantStoryBook\FamilyBooksBridge;
use PottsDescendantStoryBook\LifeStoryBridge;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

require_once __DIR__ . '/src/LifeStoryBridge.php';
require_once __DIR__ . '/src/FamilyBooksBridge.php';

return new class extends AbstractModule implements ModuleCustomInterface, ModuleMenuInterface, ModuleGlobalInterface, RequestHandlerInterface {
    use ModuleCustomTrait;
    use ModuleMenuTrait;
    use ModuleGlobalTrait;

    private const ROUTE_URL = '/tree/{tree}/potts-descendant-story-book';
    private const CUSTOM_VERSION = '0.4.0';
    private const MAX_PROFILES = 750;
    private const DEFAULT_GENERATIONS = 4;
    private const MAX_GENERATIONS = 8;

    /** @var array<string,array<int,Individual>> */
    private array $childrenCache = [];

    /** @var array<string,array<int,array<string,mixed>>> */
    private array $partnershipCache = [];

    /** @var array<string,array<int,array<string,string>>> */
    private array $factCache = [];

    /** @var array<string,string> */
    private array $lifeLabelCache = [];

    private ?LifeStoryBridge $lifeStoryBridge = null;
    private ?FamilyBooksBridge $familyBooksBridge = null;
    private int $lifeStoryProfileCount = 0;
    private int $lifeStoryFallbackCount = 0;
    private int $familyBookProfileCount = 0;
    private int $familyBookReferenceCount = 0;

    /** @var array<string,array<string,mixed>> */
    private array $familyBookSources = [];

    public function title(): string
    {
        return I18N::translate('Potts Descendant Story Book');
    }

    public function description(): string
    {
        return I18N::translate('Create a narrative book that follows an ancestor through their descendant family branches.');
    }

    public function customModuleAuthorName(): string
    {
        return 'Jason Potts';
    }

    public function customModuleVersion(): string
    {
        return self::CUSTOM_VERSION;
    }

    public function customModuleSupportUrl(): string
    {
        return 'https://github.com/PottsNet/potts-descendant-story-book';
    }

    public function customModuleLatestVersionUrl(): string
    {
        return 'https://raw.githubusercontent.com/PottsNet/potts-descendant-story-book/main/latest-version.txt';
    }

    public function boot(): void
    {
        Registry::routeFactory()->routeMap()->get(static::class, self::ROUTE_URL, $this);
        View::registerNamespace($this->name(), $this->resourcesFolder() . 'views/');
    }

    public function resourcesFolder(): string
    {
        return __DIR__ . '/resources/';
    }

    public function getMenu(Tree $tree): ?Menu
    {
        $url = route(static::class, ['tree' => $tree->name()]);

        return new Menu(
            I18N::translate('Descendant Book'),
            e($url),
            $this->name()
        );
    }

    public function defaultMenuOrder(): int
    {
        return 100;
    }

    public function headContent(): string
    {
        return <<<'HTML'
<style>
.menu-list-item-potts_descendant_story_book > a::before,
.menu-list-item-_potts_descendant_story_book_ > a::before {
    content: "\f02d";
    font-family: "Font Awesome 6 Free", "Font Awesome 5 Free", sans-serif;
    font-weight: 900;
    margin-right: .4rem;
}
</style>
HTML;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $tree = $request->getAttribute('tree');

        if (!$tree instanceof Tree) {
            return response('Tree not found')->withStatus(404);
        }

        $query = $request->getQueryParams();

        if (($query['action'] ?? '') === 'search') {
            return $this->searchIndividuals($tree, trim((string) ($query['q'] ?? '')));
        }

        $xref = trim((string) ($query['xref'] ?? ''));
        $personQuery = trim((string) ($query['person'] ?? ''));
        $generations = max(1, min(self::MAX_GENERATIONS, (int) ($query['generations'] ?? self::DEFAULT_GENERATIONS)));
        $includeSpouses = $this->queryFlag($query, 'include_spouses', true);
        $includeMedia = $this->queryFlag($query, 'include_media', true);
        $profileDetail = (string) ($query['profile_detail'] ?? 'life_story');
        $profileDetail = in_array($profileDetail, ['brief', 'standard', 'life_story'], true) ? $profileDetail : 'life_story';
        $profileLayout = (string) ($query['profile_layout'] ?? 'automatic');
        $profileLayout = in_array($profileLayout, ['automatic', 'full', 'compact'], true) ? $profileLayout : 'automatic';
        $includeFamilyBooks = $this->queryFlag($query, 'include_family_books', true);
        $familyBookMode = (string) ($query['family_book_mode'] ?? 'excerpts');
        $familyBookMode = in_array($familyBookMode, ['references', 'excerpts'], true) ? $familyBookMode : 'excerpts';
        $familyBooksBaseUrl = $this->familyBooksBaseUrl($tree);

        $publicationTitle = $this->queryText($query, 'publication_title', 160);
        $publicationSubtitle = $this->queryText($query, 'publication_subtitle', 240);
        $editionLabel = $this->queryText($query, 'edition_label', 100);
        $editorName = $this->queryText($query, 'editor_name', 120);
        $contributorsText = $this->queryMultiline($query, 'contributors', 1500);
        $dedication = $this->queryMultiline($query, 'dedication', 1500);
        $editorNotes = $this->queryMultiline($query, 'editor_notes', 4000);
        $coverStyle = (string) ($query['cover_style'] ?? 'heritage');
        $coverStyle = in_array($coverStyle, ['heritage', 'modern', 'minimal', 'portrait'], true) ? $coverStyle : 'heritage';
        $pageSize = (string) ($query['page_size'] ?? 'A4');
        $pageSize = in_array($pageSize, ['A4', 'Letter'], true) ? $pageSize : 'A4';
        $includeNameIndex = $this->queryFlag($query, 'include_name_index', true);
        $includePlaceIndex = $this->queryFlag($query, 'include_place_index', true);

        $branchFilterSubmitted = (string) ($query['branch_filter'] ?? '') === '1';
        $selectedBranches = $query['branches'] ?? [];
        if (!is_array($selectedBranches)) {
            $selectedBranches = [$selectedBranches];
        }
        $selectedBranches = array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): string => preg_replace('/[^A-Za-z0-9:_-]/', '', (string) $value) ?? '',
            $selectedBranches
        ))));

        $person = null;
        $error = '';
        $book = null;
        $branchOptions = [];

        if ($xref === '' && $personQuery !== '') {
            if (preg_match('/\[([^\]]+)\]\s*$/', $personQuery, $matches) === 1) {
                $xref = trim($matches[1]);
            } elseif (preg_match('/\b(I\d+)\b/i', $personQuery, $matches) === 1) {
                $xref = strtoupper($matches[1]);
            }
        }

        if ($personQuery !== '' && $xref === '') {
            $error = I18N::translate('Please choose an individual from the suggestions before building the book.');
        }

        if ($xref !== '') {
            $person = $this->individual($tree, $xref);
            if (!$person instanceof Individual) {
                $error = I18N::translate('The selected individual could not be found or is not available under the current privacy rules.');
            } else {
                $branchOptions = $this->directChildOptions($person);
                $book = $this->buildBook(
                    $person,
                    $generations,
                    $includeSpouses,
                    $includeMedia,
                    $profileDetail,
                    $profileLayout,
                    $selectedBranches,
                    $branchFilterSubmitted,
                    $includeFamilyBooks,
                    $familyBookMode,
                    $familyBooksBaseUrl,
                    $publicationTitle,
                    $publicationSubtitle,
                    $editionLabel,
                    $editorName,
                    $contributorsText,
                    $dedication,
                    $editorNotes,
                    $coverStyle,
                    $pageSize,
                    $includeNameIndex,
                    $includePlaceIndex
                );
            }
        }

        return $this->viewResponse($this->name() . '::page', [
            'module_class'      => static::class,
            'module_name'       => $this->name(),
            'title'             => $this->title(),
            'tree'              => $tree,
            'person'            => $person,
            'person_query'      => $personQuery,
            'xref'              => $xref,
            'generations'       => $generations,
            'include_spouses'   => $includeSpouses,
            'include_media'     => $includeMedia,
            'profile_detail'    => $profileDetail,
            'profile_layout'    => $profileLayout,
            'include_family_books' => $includeFamilyBooks,
            'family_book_mode' => $familyBookMode,
            'selected_branches' => $selectedBranches,
            'branch_filter_submitted' => $branchFilterSubmitted,
            'branch_options'    => $branchOptions,
            'book'              => $book,
            'error'             => $error,
            'max_profiles'      => self::MAX_PROFILES,
            'life_story_available' => $this->lifeStoryBridge()->isAvailable(),
            'life_story_status'  => $this->lifeStoryBridge()->status(),
            'family_books_available' => $this->familyBooksBridge()->isAvailable(),
            'family_books_status' => $this->familyBooksBridge()->status(),
            'family_books_link_available' => $familyBooksBaseUrl !== '',
            'publication_title' => $publicationTitle,
            'publication_subtitle' => $publicationSubtitle,
            'edition_label' => $editionLabel,
            'editor_name' => $editorName,
            'contributors_text' => $contributorsText,
            'dedication' => $dedication,
            'editor_notes' => $editorNotes,
            'cover_style' => $coverStyle,
            'page_size' => $pageSize,
            'include_name_index' => $includeNameIndex,
            'include_place_index' => $includePlaceIndex,
        ]);
    }

    /**
     * @param array<string,mixed> $query
     */
    private function queryText(array $query, string $key, int $limit): string
    {
        $value = $query[$key] ?? '';
        if (is_array($value)) {
            $value = end($value);
        }

        $text = trim(strip_tags((string) $value));
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';

        return mb_substr($text, 0, $limit);
    }

    /**
     * @param array<string,mixed> $query
     */
    private function queryMultiline(array $query, string $key, int $limit): string
    {
        $value = $query[$key] ?? '';
        if (is_array($value)) {
            $value = end($value);
        }

        $text = str_replace(["\r\n", "\r"], "\n", strip_tags((string) $value));
        $lines = array_map(
            static fn (string $line): string => trim(preg_replace('/[\t ]+/u', ' ', $line) ?? ''),
            explode("\n", $text)
        );
        $text = trim(implode("\n", $lines));

        return mb_substr($text, 0, $limit);
    }

    /**
     * @param array<string,mixed> $query
     */
    private function queryFlag(array $query, string $key, bool $default): bool
    {
        if (!array_key_exists($key, $query)) {
            return $default;
        }

        $value = $query[$key];
        if (is_array($value)) {
            $value = end($value);
        }

        return in_array((string) $value, ['1', 'true', 'yes', 'on'], true);
    }

    private function individual(Tree $tree, string $xref): ?Individual
    {
        $xref = trim($xref);
        if ($xref === '') {
            return null;
        }

        try {
            $person = Registry::individualFactory()->make($xref, $tree);
        } catch (Throwable) {
            $person = null;
        }

        if (!$person instanceof Individual) {
            try {
                $person = Individual::getInstance($xref, $tree);
            } catch (Throwable) {
                $person = null;
            }
        }

        return $person instanceof Individual && $person->canShow() && $person->canShowName() ? $person : null;
    }

    private function searchIndividuals(Tree $tree, string $term): ResponseInterface
    {
        if (mb_strlen($term) < 2) {
            return response('[]')->withHeader('Content-Type', 'application/json; charset=UTF-8');
        }

        if (preg_match('/^I\d+$/i', $term) === 1) {
            $person = $this->individual($tree, strtoupper($term));
            if ($person instanceof Individual && $person->canShowName()) {
                return $this->individualSearchResponse([$person]);
            }
        }

        $rows = [];
        $pattern = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $term) . '%';

        foreach (['names', 'name'] as $table) {
            try {
                $candidateRows = DB::table($table)
                    ->where('n_file', '=', $tree->id())
                    ->where('n_type', '=', 'NAME')
                    ->where(static function ($query) use ($pattern): void {
                        $query->where('n_full', 'LIKE', $pattern)
                            ->orWhere('n_surn', 'LIKE', $pattern)
                            ->orWhere('n_givn', 'LIKE', $pattern);
                    })
                    ->orderBy('n_surn')
                    ->orderBy('n_givn')
                    ->limit(30)
                    ->get();

                if (count($candidateRows) > 0) {
                    $rows = $candidateRows;
                    break;
                }
            } catch (Throwable) {
                // Try the alternative webtrees table name.
            }
        }

        $people = [];
        foreach ($rows as $row) {
            $xref = trim((string) ($row->n_id ?? ''));
            $person = $this->individual($tree, $xref);
            if (!$person instanceof Individual || !$person->canShowName()) {
                continue;
            }

            $people[$person->xref()] = $person;
            if (count($people) >= 20) {
                break;
            }
        }

        return $this->individualSearchResponse(array_values($people));
    }

    /**
     * @param array<int,Individual> $people
     */
    private function individualSearchResponse(array $people): ResponseInterface
    {
        $results = [];
        foreach ($people as $person) {
            $name = trim(strip_tags($person->fullName()));
            if ($name === '') {
                continue;
            }

            $life = $this->lifeLabel($person);
            $label = $name . ($life !== '' ? ' (' . $life . ')' : '') . ' [' . $person->xref() . ']';
            $results[] = [
                'id' => $person->xref(),
                'text' => $label,
                'name' => $name,
                'life' => $life,
                'value' => $label,
            ];
        }

        return response(json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]')
            ->withHeader('Content-Type', 'application/json; charset=UTF-8');
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function directChildOptions(Individual $person): array
    {
        $options = [];
        foreach ($this->childrenOf($person) as $child) {
            $options[] = [
                'xref' => $child->xref(),
                'name_html' => $child->fullName(),
                'name_text' => trim(strip_tags($child->fullName())),
                'life' => $this->lifeLabel($child),
            ];
        }

        return $options;
    }

    /**
     * @param array<int,string> $selectedBranches
     * @return array<string,mixed>
     */
    private function buildBook(
        Individual $root,
        int $generationLimit,
        bool $includeSpouses,
        bool $includeMedia,
        string $profileDetail,
        string $profileLayout,
        array $selectedBranches,
        bool $branchFilterSubmitted,
        bool $includeFamilyBooks,
        string $familyBookMode,
        string $familyBooksBaseUrl,
        string $publicationTitle,
        string $publicationSubtitle,
        string $editionLabel,
        string $editorName,
        string $contributorsText,
        string $dedication,
        string $editorNotes,
        string $coverStyle,
        string $pageSize,
        bool $includeNameIndex,
        bool $includePlaceIndex
    ): array {
        $this->lifeStoryProfileCount = 0;
        $this->lifeStoryFallbackCount = 0;
        $this->familyBookProfileCount = 0;
        $this->familyBookReferenceCount = 0;
        $this->familyBookSources = [];

        $allBranches = $this->childrenOf($root);
        $selectedLookup = array_fill_keys($selectedBranches, true);
        $branches = [];
        $seen = [];
        $profileCount = 0;
        $duplicateCount = 0;
        $truncated = false;

        $rootProfile = $this->profileFor(
            $root,
            0,
            null,
            I18N::translate('Founding ancestor'),
            $includeSpouses,
            $includeMedia,
            $profileDetail,
            $profileLayout,
            $includeFamilyBooks,
            $familyBookMode,
            $familyBooksBaseUrl
        );
        $profileCount++;
        $seen[$root->xref()] = [
            'branch_xref' => '',
            'branch_title' => I18N::translate('Founding ancestor'),
            'anchor' => 'person-' . $this->anchorId($root->xref()),
        ];

        foreach ($allBranches as $branchRoot) {
            if ($branchFilterSubmitted && !isset($selectedLookup[$branchRoot->xref()])) {
                continue;
            }

            if ($profileCount >= self::MAX_PROFILES) {
                $truncated = true;
                break;
            }

            $branchTitle = I18N::translate('The descendants of %s', trim(strip_tags($branchRoot->fullName())));
            $branchAnchor = 'branch-' . $this->anchorId($branchRoot->xref());
            $queue = [[
                'person' => $branchRoot,
                'generation' => 1,
                'parent' => $root,
            ]];
            $byGeneration = [];
            $branchUniqueCount = 0;
            $branchDuplicateCount = 0;

            while ($queue !== []) {
                $item = array_shift($queue);
                if (!is_array($item) || !($item['person'] ?? null) instanceof Individual) {
                    continue;
                }

                /** @var Individual $current */
                $current = $item['person'];
                $generation = (int) $item['generation'];
                /** @var Individual|null $parent */
                $parent = $item['parent'] instanceof Individual ? $item['parent'] : null;

                if (isset($seen[$current->xref()])) {
                    $first = $seen[$current->xref()];
                    if (($first['branch_xref'] ?? '') !== $branchRoot->xref()) {
                        $byGeneration[$generation][] = [
                            'duplicate' => true,
                            'xref' => $current->xref(),
                            'name_html' => $current->fullName(),
                            'name_text' => trim(strip_tags($current->fullName())),
                            'life' => $this->lifeLabel($current),
                            'url' => $this->personUrl($current),
                            'relationship' => $this->relationshipLabel($current, $generation),
                            'target_branch' => (string) ($first['branch_title'] ?? ''),
                            'target_anchor' => (string) ($first['anchor'] ?? ''),
                        ];
                        $branchDuplicateCount++;
                        $duplicateCount++;
                    }
                    continue;
                }

                if ($profileCount >= self::MAX_PROFILES) {
                    $truncated = true;
                    break 2;
                }

                $profile = $this->profileFor(
                    $current,
                    $generation,
                    $parent,
                    $branchTitle,
                    $includeSpouses,
                    $includeMedia,
                    $profileDetail,
                    $profileLayout,
                    $includeFamilyBooks,
                    $familyBookMode,
                    $familyBooksBaseUrl
                );
                $byGeneration[$generation][] = $profile;
                $profileCount++;
                $branchUniqueCount++;
                $seen[$current->xref()] = [
                    'branch_xref' => $branchRoot->xref(),
                    'branch_title' => $branchTitle,
                    'anchor' => (string) $profile['anchor'],
                ];

                if ($generation >= $generationLimit) {
                    continue;
                }

                foreach ($this->childrenOf($current) as $child) {
                    $queue[] = [
                        'person' => $child,
                        'generation' => $generation + 1,
                        'parent' => $current,
                    ];
                }
            }

            ksort($byGeneration);
            $branches[] = [
                'xref' => $branchRoot->xref(),
                'title' => $branchTitle,
                'anchor' => $branchAnchor,
                'root_name_html' => $branchRoot->fullName(),
                'root_name_text' => trim(strip_tags($branchRoot->fullName())),
                'life' => $this->lifeLabel($branchRoot),
                'generations' => $byGeneration,
                'unique_count' => $branchUniqueCount,
                'duplicate_count' => $branchDuplicateCount,
            ];
        }

        $rootName = trim(strip_tags($root->fullName()));
        $branchCount = count($branches);
        $defaultBookTitle = I18N::translate('The Descendants of %s', $rootName);
        $bookTitle = $publicationTitle !== '' ? $publicationTitle : $defaultBookTitle;
        $contributors = $this->contributorsFromText($contributorsText);
        $profiles = $this->publicationProfiles($rootProfile, $branches);
        $fullProfileCount = count(array_filter($profiles, static fn (array $profile): bool => (string) ($profile['presentation'] ?? 'full') === 'full'));
        $compactProfileCount = count($profiles) - $fullProfileCount;
        $nameIndex = $includeNameIndex ? $this->nameIndex($profiles) : [];
        $placeIndex = $includePlaceIndex ? $this->placeIndex($profiles) : [];
        $familyBookSources = $this->preparedFamilyBookSources();
        $familyBookSlugs = [];
        foreach ($familyBookSources as $source) {
            $slug = (string) ($source['book_slug'] ?? '');
            if ($slug !== '') {
                $familyBookSlugs[$slug] = true;
            }
        }

        return [
            'title' => $bookTitle,
            'root' => $rootProfile,
            'root_name' => $rootName,
            'root_life' => $this->lifeLabel($root),
            'root_url' => $this->personUrl($root),
            'generation_limit' => $generationLimit,
            'profile_count' => $profileCount,
            'duplicate_count' => $duplicateCount,
            'branch_count' => $branchCount,
            'branches' => $branches,
            'truncated' => $truncated,
            'max_profiles' => self::MAX_PROFILES,
            'created' => date('j F Y'),
            'introduction' => $this->bookIntroduction($rootName, $branchCount, $generationLimit),
            'story_mode' => $profileDetail,
            'profile_layout' => $profileLayout,
            'full_profile_count' => $fullProfileCount,
            'compact_profile_count' => $compactProfileCount,
            'life_story_available' => $this->lifeStoryBridge()->isAvailable(),
            'life_story_status' => $this->lifeStoryBridge()->status(),
            'life_story_profile_count' => $this->lifeStoryProfileCount,
            'life_story_fallback_count' => $this->lifeStoryFallbackCount,
            'family_books_enabled' => $includeFamilyBooks,
            'family_books_available' => $this->familyBooksBridge()->isAvailable(),
            'family_books_status' => $this->familyBooksBridge()->status(),
            'family_books_link_available' => $familyBooksBaseUrl !== '',
            'family_book_mode' => $familyBookMode,
            'family_book_profile_count' => $this->familyBookProfileCount,
            'family_book_reference_count' => $this->familyBookReferenceCount,
            'family_book_source_count' => count($familyBookSources),
            'family_book_count' => count($familyBookSlugs),
            'family_book_sources' => $familyBookSources,
            'default_title' => $defaultBookTitle,
            'publication_subtitle' => $publicationSubtitle,
            'edition_label' => $editionLabel !== '' ? $editionLabel : I18N::translate('Digital edition'),
            'editor_name' => $editorName,
            'contributors' => $contributors,
            'dedication' => $dedication,
            'editor_notes' => $editorNotes,
            'cover_style' => $coverStyle,
            'page_size' => $pageSize,
            'include_name_index' => $includeNameIndex,
            'include_place_index' => $includePlaceIndex,
            'name_index' => $nameIndex,
            'name_index_count' => array_sum(array_map(static fn (array $group): int => count($group['entries'] ?? []), $nameIndex)),
            'place_index' => $placeIndex,
            'place_index_count' => array_sum(array_map(static fn (array $group): int => count($group['entries'] ?? []), $placeIndex)),
            'publication_slug' => $this->publicationSlug($bookTitle, $root->xref()),
        ];
    }

    /**
     * @return list<string>
     */
    private function contributorsFromText(string $text): array
    {
        if ($text === '') {
            return [];
        }

        $parts = preg_split('/[\n,;]+/u', $text) ?: [];
        $contributors = [];
        foreach ($parts as $part) {
            $name = trim(preg_replace('/\s+/u', ' ', $part) ?? '');
            if ($name === '') {
                continue;
            }
            $contributors[mb_strtolower($name)] = mb_substr($name, 0, 120);
            if (count($contributors) >= 30) {
                break;
            }
        }

        return array_values($contributors);
    }

    /**
     * @param array<string,mixed> $rootProfile
     * @param list<array<string,mixed>> $branches
     * @return list<array<string,mixed>>
     */
    private function publicationProfiles(array $rootProfile, array $branches): array
    {
        $profiles = [$rootProfile];
        foreach ($branches as $branch) {
            foreach ((array) ($branch['generations'] ?? []) as $generation) {
                foreach ((array) $generation as $profile) {
                    if (is_array($profile) && !($profile['duplicate'] ?? false)) {
                        $profiles[] = $profile;
                    }
                }
            }
        }

        return $profiles;
    }

    /**
     * @param list<array<string,mixed>> $profiles
     * @return list<array{letter:string,entries:list<array<string,string>>}>
     */
    private function nameIndex(array $profiles): array
    {
        $entries = [];
        foreach ($profiles as $profile) {
            $name = trim((string) ($profile['name_text'] ?? ''));
            $anchor = trim((string) ($profile['anchor'] ?? ''));
            if ($name === '' || $anchor === '') {
                continue;
            }

            $key = 'person:' . mb_strtolower($name) . ':' . (string) ($profile['xref'] ?? '');
            $entries[$key] = [
                'name' => $name,
                'life' => trim((string) ($profile['life'] ?? '')),
                'context' => trim((string) ($profile['relationship'] ?? '')),
                'anchor' => $anchor,
                'sort' => $this->indexSortKey($name),
            ];

            foreach ((array) ($profile['partnerships'] ?? []) as $partnership) {
                $partnerName = trim((string) ($partnership['name_text'] ?? ''));
                if ($partnerName === '') {
                    continue;
                }
                $partnerKey = 'partner:' . mb_strtolower($partnerName) . ':' . $anchor;
                $entries[$partnerKey] = [
                    'name' => $partnerName,
                    'life' => trim((string) ($partnership['life'] ?? '')),
                    'context' => I18N::translate('Partner of %s', $name),
                    'anchor' => $anchor,
                    'sort' => $this->indexSortKey($partnerName),
                ];
            }
        }

        uasort($entries, static fn (array $left, array $right): int => strnatcasecmp($left['sort'], $right['sort']));

        return $this->groupIndexEntries(array_values($entries), 'name');
    }

    /**
     * @param list<array<string,mixed>> $profiles
     * @return list<array{letter:string,entries:list<array<string,mixed>>}>
     */
    private function placeIndex(array $profiles): array
    {
        $places = [];
        foreach ($profiles as $profile) {
            $personName = trim((string) ($profile['name_text'] ?? ''));
            $anchor = trim((string) ($profile['anchor'] ?? ''));
            if ($personName === '' || $anchor === '') {
                continue;
            }

            $mentions = [];
            foreach ([
                I18N::translate('Birth') => trim((string) (($profile['birth']['place'] ?? ''))),
                I18N::translate('Death') => trim((string) (($profile['death']['place'] ?? ''))),
            ] as $event => $place) {
                if ($place !== '') {
                    $mentions[] = [$place, $event];
                }
            }
            foreach ((array) ($profile['residences'] ?? []) as $place) {
                $place = trim((string) $place);
                if ($place !== '') {
                    $mentions[] = [$place, I18N::translate('Residence')];
                }
            }
            foreach ((array) ($profile['partnerships'] ?? []) as $partnership) {
                $place = trim((string) (($partnership['marriage']['place'] ?? '')));
                if ($place !== '') {
                    $mentions[] = [$place, I18N::translate('Marriage')];
                }
            }

            foreach ($mentions as [$place, $event]) {
                $placeKey = mb_strtolower($place);
                if (!isset($places[$placeKey])) {
                    $places[$placeKey] = [
                        'place' => $place,
                        'sort' => mb_strtolower($place),
                        'mentions' => [],
                    ];
                }
                $mentionKey = mb_strtolower($personName . '|' . $event . '|' . $anchor);
                $places[$placeKey]['mentions'][$mentionKey] = [
                    'name' => $personName,
                    'event' => $event,
                    'anchor' => $anchor,
                ];
            }
        }

        foreach ($places as &$place) {
            $place['mentions'] = array_values($place['mentions']);
            usort($place['mentions'], static fn (array $left, array $right): int => strnatcasecmp($left['name'], $right['name']));
        }
        unset($place);
        uasort($places, static fn (array $left, array $right): int => strnatcasecmp($left['sort'], $right['sort']));

        return $this->groupIndexEntries(array_values($places), 'place');
    }

    /**
     * @param list<array<string,mixed>> $entries
     * @return list<array{letter:string,entries:list<array<string,mixed>>}>
     */
    private function groupIndexEntries(array $entries, string $labelKey): array
    {
        $groups = [];
        foreach ($entries as $entry) {
            $label = trim((string) ($entry[$labelKey] ?? ''));
            $groupLabel = trim((string) ($entry['sort'] ?? $label));
            $letter = mb_strtoupper(mb_substr($groupLabel, 0, 1));
            if ($letter === '' || preg_match('/[\pL\pN]/u', $letter) !== 1) {
                $letter = '#';
            }
            $groups[$letter][] = $entry;
        }
        ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);

        $result = [];
        foreach ($groups as $letter => $groupEntries) {
            $result[] = ['letter' => $letter, 'entries' => array_values($groupEntries)];
        }

        return $result;
    }

    private function indexSortKey(string $value): string
    {
        $value = trim(preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? '');
        $parts = preg_split('/\s+/u', $value) ?: [];
        if (count($parts) > 1) {
            $last = array_pop($parts);
            $value = $last . ' ' . implode(' ', $parts);
        }

        return mb_strtolower($value);
    }

    private function publicationSlug(string $title, string $xref): string
    {
        $slug = mb_strtolower($title);
        $slug = preg_replace('/[^a-z0-9]+/u', '-', $slug) ?? '';
        $slug = trim($slug, '-');
        if ($slug === '') {
            $slug = 'descendant-story-book-' . mb_strtolower($xref);
        }

        return mb_substr($slug, 0, 90);
    }

    private function bookIntroduction(string $rootName, int $branchCount, int $generationLimit): string
    {
        if ($branchCount === 0) {
            return I18N::translate(
                'This book begins with %s. No visible descendant branches were found under the current privacy settings.',
                $rootName
            );
        }

        return I18N::plural(
            'This book begins with %1$s and follows one visible family branch through as many as %2$d generations.',
            'This book begins with %1$s and follows %3$d visible family branches through as many as %2$d generations.',
            $branchCount,
            $rootName,
            $generationLimit,
            $branchCount
        );
    }

    /**
     * @return array<int,Individual>
     */
    private function childrenOf(Individual $person): array
    {
        $cacheKey = $person->xref();
        if (isset($this->childrenCache[$cacheKey])) {
            return $this->childrenCache[$cacheKey];
        }

        $children = [];

        try {
            foreach ($person->spouseFamilies() as $family) {
                if (!$family instanceof Family || !$family->canShow()) {
                    continue;
                }

                foreach ($family->children() as $child) {
                    if (!$child instanceof Individual || !$child->canShow() || !$child->canShowName()) {
                        continue;
                    }
                    $children[$child->xref()] = $child;
                }
            }
        } catch (Throwable) {
            $this->childrenCache[$cacheKey] = [];
            return [];
        }

        uasort($children, function (Individual $left, Individual $right): int {
            $leftYear = $this->firstYear($this->firstFact($left, 'BIRT')['date'] ?? '');
            $rightYear = $this->firstYear($this->firstFact($right, 'BIRT')['date'] ?? '');

            if ($leftYear !== $rightYear) {
                return $leftYear <=> $rightYear;
            }

            return strnatcasecmp(strip_tags($left->fullName()), strip_tags($right->fullName()));
        });

        $this->childrenCache[$cacheKey] = array_values($children);

        return $this->childrenCache[$cacheKey];
    }

    /**
     * @return array<string,mixed>
     */
    private function profileFor(
        Individual $person,
        int $generation,
        ?Individual $parent,
        string $branchTitle,
        bool $includeSpouses,
        bool $includeMedia,
        string $profileDetail,
        string $profileLayout,
        bool $includeFamilyBooks,
        string $familyBookMode,
        string $familyBooksBaseUrl
    ): array {
        $birth = $this->firstFact($person, 'BIRT');
        $death = $this->firstFact($person, 'DEAT');
        $nativeDetail = $profileDetail === 'brief' ? 'brief' : 'standard';
        $occupations = $nativeDetail === 'standard' ? $this->factValues($person, 'OCCU', 3) : [];
        $residences = $nativeDetail === 'standard' ? $this->factPlaces($person, 'RESI', 2) : [];
        $children = $this->childrenOf($person);
        $partnerships = $includeSpouses ? $this->partnershipsOf($person) : [];
        $nameText = trim(strip_tags($person->fullName()));
        $parentName = $parent instanceof Individual ? trim(strip_tags($parent->fullName())) : '';
        $portrait = $this->portraitFor($person, $nameText, $includeMedia);

        $nativeNarrative = $this->narrativeFor(
            $person,
            $birth,
            $death,
            $occupations,
            $residences,
            $partnerships,
            count($children),
            $parentName,
            $generation
        );

        $narrative = $nativeNarrative;
        $storyChapters = [];
        $storyHighlights = [];
        $turningPoints = [];
        $coverQuote = '';
        $storySource = 'native';
        $storyEventCount = 0;

        if ($profileDetail === 'life_story') {
            $lifeStory = $this->lifeStoryBridge()->build($person);
            if (is_array($lifeStory)) {
                $storySource = 'potts_biography';
                $this->lifeStoryProfileCount++;
                $storyEventCount = (int) ($lifeStory['event_count'] ?? 0);
                $coverQuote = trim((string) ($lifeStory['cover_quote'] ?? ''));
                $storyChapters = $this->filteredStoryChapters(is_array($lifeStory['chapters'] ?? null) ? $lifeStory['chapters'] : []);
                $storyHighlights = array_slice(
                    is_array($lifeStory['highlights'] ?? null) ? $lifeStory['highlights'] : [],
                    0,
                    5
                );
                $turningPoints = array_slice(
                    is_array($lifeStory['turning_points'] ?? null) ? $lifeStory['turning_points'] : [],
                    0,
                    4
                );

                $introduction = trim((string) ($lifeStory['introduction'] ?? ''));
                if ($introduction !== '') {
                    $narrative = [$introduction];
                } elseif ($storyChapters !== []) {
                    $narrative = [];
                }
            } else {
                $this->lifeStoryFallbackCount++;
            }
        }

        $familyBookReferences = [];
        if ($includeFamilyBooks) {
            $familyBookReferences = $this->familyBooksBridge()->referencesFor(
                $person->xref(),
                Auth::isManager($person->tree()),
                $familyBooksBaseUrl,
                $familyBookMode === 'excerpts'
            );

            if ($familyBookReferences !== []) {
                $this->familyBookProfileCount++;
                $this->familyBookReferenceCount += count($familyBookReferences);
                $this->registerFamilyBookReferences($person->xref(), $nameText, $familyBookReferences);
            }
        }

        $presentation = $this->profilePresentation(
            $profileLayout,
            $generation,
            $birth,
            $death,
            $occupations,
            $residences,
            $partnerships,
            count($children),
            $storyEventCount,
            $storyChapters,
            $familyBookReferences
        );

        return [
            'duplicate' => false,
            'xref' => $person->xref(),
            'anchor' => 'person-' . $this->anchorId($person->xref()),
            'name_html' => $person->fullName(),
            'name_text' => $nameText,
            'life' => $this->lifeLabel($person),
            'url' => $this->personUrl($person),
            'sex' => $person->sex(),
            'generation' => $generation,
            'presentation' => $presentation,
            'compact_narrative' => $nativeNarrative,
            'relationship' => $generation === 0 ? I18N::translate('Founding ancestor') : $this->relationshipLabel($person, $generation),
            'parent_name' => $parentName,
            'branch_title' => $branchTitle,
            'photo' => $portrait['html'],
            'photo_source' => $portrait['source'],
            'birth' => $birth,
            'death' => $death,
            'occupations' => $occupations,
            'residences' => $residences,
            'partnerships' => $partnerships,
            'children_count' => count($children),
            'children' => array_map(function (Individual $child): array {
                return [
                    'name_html' => $child->fullName(),
                    'name_text' => trim(strip_tags($child->fullName())),
                    'life' => $this->lifeLabel($child),
                    'url' => $this->personUrl($child),
                ];
            }, $children),
            'narrative' => $narrative,
            'story_source' => $storySource,
            'story_event_count' => $storyEventCount,
            'story_chapters' => $storyChapters,
            'story_highlights' => $storyHighlights,
            'turning_points' => $turningPoints,
            'cover_quote' => $coverQuote,
            'family_book_references' => $familyBookReferences,
        ];
    }

    /**
     * @param array<string,string> $birth
     * @param array<string,string> $death
     * @param array<int,string> $occupations
     * @param array<int,string> $residences
     * @param array<int,array<string,mixed>> $partnerships
     * @param array<int,array<string,mixed>> $chapters
     * @param array<int,array<string,mixed>> $familyBookReferences
     */
    private function profilePresentation(
        string $profileLayout,
        int $generation,
        array $birth,
        array $death,
        array $occupations,
        array $residences,
        array $partnerships,
        int $childrenCount,
        int $storyEventCount,
        array $chapters,
        array $familyBookReferences
    ): string {
        if ($profileLayout === 'full') {
            return 'full';
        }

        if ($profileLayout === 'compact') {
            return $generation === 0 ? 'full' : 'compact';
        }

        // The founding ancestor and each first-generation branch founder anchor the book.
        if ($generation <= 1) {
            return 'full';
        }

        $score = 0;
        if (trim((string) ($death['date'] ?? '')) !== '' || trim((string) ($death['place'] ?? '')) !== '') {
            $score += 2;
        }
        if ($occupations !== []) {
            $score += 2;
        }
        if ($residences !== []) {
            $score += 1;
        }
        if ($partnerships !== []) {
            $score += 2;
        }
        if ($childrenCount > 0) {
            $score += 2;
        }
        if ($storyEventCount >= 4) {
            $score += 2;
        } elseif ($storyEventCount >= 2) {
            $score += 1;
        }
        if (count($chapters) >= 3) {
            $score += 1;
        }
        if ($familyBookReferences !== []) {
            $score += 3;
        }

        return $score >= 3 ? 'full' : 'compact';
    }

    /**
     * Remove generic filler sections that add length without adding family-history detail.
     *
     * @param array<int,array<string,mixed>> $chapters
     * @return array<int,array<string,mixed>>
     */
    private function filteredStoryChapters(array $chapters): array
    {
        return array_values(array_filter($chapters, static function (array $chapter): bool {
            $title = mb_strtolower(trim(strip_tags((string) ($chapter['title'] ?? ''))));
            $stage = mb_strtolower(trim(strip_tags((string) ($chapter['stage'] ?? ''))));
            $narrative = mb_strtolower(trim(strip_tags((string) ($chapter['narrative'] ?? ''))));

            if ($title === 'photographs and keepsakes' || $stage === 'the personal record') {
                return false;
            }

            if ($title === 'other parts of the story' && str_contains($narrative, 'additional records add further texture')) {
                return false;
            }

            return $title !== '' || $narrative !== '';
        }));
    }

    /**
     * @return array{html:string,source:string}
     */
    private function portraitFor(Individual $person, string $nameText, bool $includeMedia): array
    {
        if (!$includeMedia) {
            return ['html' => '', 'source' => 'disabled'];
        }

        $photo = '';
        try {
            $photo = $person->displayImage(170, 210, 'crop', [
                'class' => 'img-fluid rounded shadow-sm pdsb-portrait-image',
                'loading' => 'eager',
                'alt' => $nameText,
            ]);
        } catch (Throwable) {
            $photo = '';
        }

        if ($photo !== '' && !$this->isPlaceholderPortrait($photo)) {
            return ['html' => $photo, 'source' => 'media'];
        }

        $sex = $person->sex();
        if (!in_array($sex, ['M', 'F'], true)) {
            return ['html' => '', 'source' => 'unavailable'];
        }

        $file = $sex === 'F' ? 'silhouette-female.webp' : 'silhouette-male.webp';
        try {
            $url = $this->assetUrl('images/' . $file);
        } catch (Throwable) {
            $url = '';
        }

        if ($url === '') {
            return ['html' => '', 'source' => 'unavailable'];
        }

        $html = '<img src="' . e($url) . '" width="170" height="210" class="img-fluid rounded shadow-sm pdsb-portrait-image pdsb-silhouette" loading="eager" decoding="sync" alt="' . e(I18N::translate('Silhouette for %s', $nameText)) . '">';

        return ['html' => $html, 'source' => 'potts_modern_silhouette'];
    }

    private function isPlaceholderPortrait(string $html): bool
    {
        $html = mb_strtolower($html);
        if (!str_contains($html, '<img')) {
            return true;
        }

        return preg_match('/silhouette|icon-indis|individual[-_](male|female|unknown)|default[-_](male|female|person)|sex[-_][mfu]\.(svg|png|webp)/u', $html) === 1;
    }

    private function lifeStoryBridge(): LifeStoryBridge
    {
        return $this->lifeStoryBridge ??= new LifeStoryBridge();
    }

    private function familyBooksBridge(): FamilyBooksBridge
    {
        return $this->familyBooksBridge ??= new FamilyBooksBridge();
    }

    private function familyBooksBaseUrl(Tree $tree): string
    {
        $routeNames = [
            '_potts-family-books_-route',
            'potts-family-books-route',
            '_potts_family_books_-route',
            'potts_family_books-route',
        ];

        foreach ($routeNames as $routeName) {
            try {
                $url = (string) route($routeName, ['tree' => $tree->name()]);
                if ($url !== '') {
                    return $url;
                }
            } catch (Throwable) {
                // Potts Family Books may be installed but not enabled.
            }
        }

        return '';
    }

    /**
     * @param list<array<string,mixed>> $references
     */
    private function registerFamilyBookReferences(string $personXref, string $personName, array $references): void
    {
        foreach ($references as $reference) {
            $key = (string) ($reference['key'] ?? '');
            if ($key === '') {
                continue;
            }

            if (!isset($this->familyBookSources[$key])) {
                $this->familyBookSources[$key] = $reference;
                $this->familyBookSources[$key]['profile_names'] = [];
                $this->familyBookSources[$key]['profile_xrefs'] = [];
            }

            $this->familyBookSources[$key]['profile_names'][$personXref] = $personName;
            $this->familyBookSources[$key]['profile_xrefs'][$personXref] = $personXref;
        }
    }

    /** @return list<array<string,mixed>> */
    private function preparedFamilyBookSources(): array
    {
        $sources = [];
        foreach ($this->familyBookSources as $source) {
            $names = is_array($source['profile_names'] ?? null) ? array_values($source['profile_names']) : [];
            natcasesort($names);
            $source['profile_names'] = array_values($names);
            $source['profile_count'] = count($names);
            unset($source['profile_xrefs'], $source['excerpt'], $source['image']);
            $sources[] = $source;
        }

        usort($sources, static function (array $left, array $right): int {
            $book = strnatcasecmp((string) ($left['book_title'] ?? ''), (string) ($right['book_title'] ?? ''));
            if ($book !== 0) {
                return $book;
            }

            return strnatcasecmp((string) ($left['chapter_title'] ?? ''), (string) ($right['chapter_title'] ?? ''));
        });

        return $sources;
    }

    /**
     * @param array<string,string> $birth
     * @param array<string,string> $death
     * @param array<int,string> $occupations
     * @param array<int,string> $residences
     * @param array<int,array<string,mixed>> $partnerships
     * @return array<int,string>
     */
    private function narrativeFor(
        Individual $person,
        array $birth,
        array $death,
        array $occupations,
        array $residences,
        array $partnerships,
        int $childCount,
        string $parentName,
        int $generation
    ): array {
        $name = trim(strip_tags($person->fullName()));
        $pronouns = $this->pronouns($person->sex());
        $paragraphs = [];
        $opening = '';

        if (($birth['date'] ?? '') !== '' || ($birth['place'] ?? '') !== '') {
            $opening = $name . ' ' . $pronouns['be_past'] . ' born';
            if (($birth['date'] ?? '') !== '') {
                $opening .= ' ' . $this->datePhrase($birth['date']);
            }
            if (($birth['place'] ?? '') !== '') {
                $opening .= ' in ' . $birth['place'];
            }
            $opening .= '.';
        } else {
            $opening = I18N::translate('Only limited birth information is currently recorded for %s.', $name);
        }

        if ($generation > 0 && $parentName !== '') {
            $opening .= ' ' . $pronouns['subject_cap'] . ' ' . $pronouns['be_past'] . ' a child of ' . $parentName . '.';
        }
        $paragraphs[] = $opening;

        $familySentences = [];
        foreach ($partnerships as $partnership) {
            $partnerName = (string) ($partnership['name_text'] ?? '');
            if ($partnerName === '') {
                continue;
            }

            $sentence = $pronouns['subject_cap'];
            $marriage = $partnership['marriage'] ?? [];
            $marriageDate = is_array($marriage) ? (string) ($marriage['date'] ?? '') : '';
            $marriagePlace = is_array($marriage) ? (string) ($marriage['place'] ?? '') : '';

            if ($marriageDate !== '' || $marriagePlace !== '') {
                $sentence .= ' married ' . $partnerName;
                if ($marriageDate !== '') {
                    $sentence .= ' ' . $this->datePhrase($marriageDate);
                }
                if ($marriagePlace !== '') {
                    $sentence .= ' in ' . $marriagePlace;
                }
            } else {
                $sentence .= ' and ' . $partnerName . ' were recorded as partners';
            }

            $familyChildren = (int) ($partnership['children_count'] ?? 0);
            if ($familyChildren > 0) {
                $sentence .= I18N::plural(' and had one child', ' and had %s children', $familyChildren, I18N::number($familyChildren));
            }
            $familySentences[] = $sentence . '.';
        }

        if ($familySentences !== []) {
            $paragraphs[] = implode(' ', $familySentences);
        } elseif ($childCount > 0) {
            $paragraphs[] = $pronouns['subject_cap'] . I18N::plural(
                ' had one recorded child.',
                ' had %s recorded children.',
                $childCount,
                I18N::number($childCount)
            );
        }

        $lifeSentences = [];
        if ($occupations !== []) {
            $lifeSentences[] = $pronouns['subject_cap'] . ' worked as ' . $this->humanList($occupations) . '.';
        }
        if ($residences !== []) {
            $lifeSentences[] = 'Records place ' . $pronouns['object'] . ' in ' . $this->humanList($residences) . '.';
        }
        if ($lifeSentences !== []) {
            $paragraphs[] = implode(' ', $lifeSentences);
        }

        if (($death['date'] ?? '') !== '' || ($death['place'] ?? '') !== '') {
            $sentence = $pronouns['subject_cap'] . ' died';
            if (($death['date'] ?? '') !== '') {
                $sentence .= ' ' . $this->datePhrase($death['date']);
            }
            if (($death['place'] ?? '') !== '') {
                $sentence .= ' in ' . $death['place'];
            }
            $paragraphs[] = $sentence . '.';
        }

        return array_values(array_filter(array_map('trim', $paragraphs)));
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function partnershipsOf(Individual $person): array
    {
        $cacheKey = $person->xref();
        if (isset($this->partnershipCache[$cacheKey])) {
            return $this->partnershipCache[$cacheKey];
        }

        $partnerships = [];

        try {
            foreach ($person->spouseFamilies() as $family) {
                if (!$family instanceof Family || !$family->canShow()) {
                    continue;
                }

                $partner = null;
                foreach ($family->spouses() as $spouse) {
                    if ($spouse instanceof Individual && $spouse->xref() !== $person->xref() && $spouse->canShow() && $spouse->canShowName()) {
                        $partner = $spouse;
                        break;
                    }
                }

                if (!$partner instanceof Individual) {
                    continue;
                }

                $children = [];
                foreach ($family->children() as $child) {
                    if ($child instanceof Individual && $child->canShow() && $child->canShowName()) {
                        $children[] = $child;
                    }
                }

                $partnerships[] = [
                    'name_html' => $partner->fullName(),
                    'name_text' => trim(strip_tags($partner->fullName())),
                    'life' => $this->lifeLabel($partner),
                    'url' => $this->personUrl($partner),
                    'marriage' => $this->firstFact($family, 'MARR'),
                    'children_count' => count($children),
                    'children' => array_map(function (Individual $child): array {
                        return [
                            'name_html' => $child->fullName(),
                            'name_text' => trim(strip_tags($child->fullName())),
                            'life' => $this->lifeLabel($child),
                            'url' => $this->personUrl($child),
                        ];
                    }, $children),
                ];
            }
        } catch (Throwable) {
            $this->partnershipCache[$cacheKey] = [];
            return [];
        }

        $this->partnershipCache[$cacheKey] = $partnerships;

        return $this->partnershipCache[$cacheKey];
    }

    private function relationshipLabel(Individual $person, int $generation): string
    {
        if ($generation <= 0) {
            return I18N::translate('Founding ancestor');
        }

        $sex = $person->sex();
        if ($generation === 1) {
            return $sex === 'M' ? I18N::translate('Son') : ($sex === 'F' ? I18N::translate('Daughter') : I18N::translate('Child'));
        }
        if ($generation === 2) {
            return $sex === 'M' ? I18N::translate('Grandson') : ($sex === 'F' ? I18N::translate('Granddaughter') : I18N::translate('Grandchild'));
        }

        $greats = $generation - 2;
        $prefix = $greats === 1 ? I18N::translate('Great-') : I18N::translate('%s× great-', I18N::number($greats));
        $suffix = $sex === 'M' ? I18N::translate('grandson') : ($sex === 'F' ? I18N::translate('granddaughter') : I18N::translate('grandchild'));

        return $prefix . $suffix;
    }

    /**
     * @return array<string,string>
     */
    private function firstFact(Individual|Family $record, string $tag): array
    {
        $facts = $this->facts($record, $tag, 1);

        return $facts[0] ?? ['value' => '', 'date' => '', 'place' => ''];
    }

    /**
     * @return array<int,array<string,string>>
     */
    private function facts(Individual|Family $record, string $tag, int $limit = 0): array
    {
        $cacheKey = get_class($record) . ':' . $record->xref() . ':' . $tag;
        if (isset($this->factCache[$cacheKey])) {
            return $limit > 0 ? array_slice($this->factCache[$cacheKey], 0, $limit) : $this->factCache[$cacheKey];
        }

        $facts = [];

        try {
            foreach ($record->facts([$tag]) as $fact) {
                if (!$fact instanceof Fact || !$fact->canShow()) {
                    continue;
                }

                $facts[] = [
                    'value' => trim($fact->value()),
                    'date' => $this->displayDate(trim($fact->attribute('DATE'))),
                    'place' => trim($fact->place()->gedcomName()),
                ];

            }
        } catch (Throwable) {
            $this->factCache[$cacheKey] = [];
            return [];
        }

        $this->factCache[$cacheKey] = $facts;

        return $limit > 0 ? array_slice($facts, 0, $limit) : $facts;
    }

    /**
     * @return array<int,string>
     */
    private function factValues(Individual|Family $record, string $tag, int $limit): array
    {
        $values = [];
        foreach ($this->facts($record, $tag) as $fact) {
            $value = trim($fact['value']);
            if ($value === '' && $fact['place'] !== '') {
                $value = $fact['place'];
            }
            if ($value !== '') {
                $values[$value] = $value;
            }
            if (count($values) >= $limit) {
                break;
            }
        }

        return array_values($values);
    }

    /**
     * @return array<int,string>
     */
    private function factPlaces(Individual|Family $record, string $tag, int $limit): array
    {
        $places = [];
        foreach ($this->facts($record, $tag) as $fact) {
            $place = trim($fact['place']);
            if ($place !== '') {
                $places[$place] = $place;
            }
            if (count($places) >= $limit) {
                break;
            }
        }

        return array_values($places);
    }

    private function displayDate(string $date): string
    {
        $date = trim($date);
        if ($date === '') {
            return '';
        }

        $prefixes = [
            'ABT ' => 'about ',
            'BEF ' => 'before ',
            'AFT ' => 'after ',
            'EST ' => 'estimated ',
            'CAL ' => 'calculated ',
        ];
        foreach ($prefixes as $gedcomPrefix => $displayPrefix) {
            if (str_starts_with($date, $gedcomPrefix)) {
                $date = $displayPrefix . substr($date, strlen($gedcomPrefix));
                break;
            }
        }

        $months = [
            'JAN' => 'January', 'FEB' => 'February', 'MAR' => 'March', 'APR' => 'April',
            'MAY' => 'May', 'JUN' => 'June', 'JUL' => 'July', 'AUG' => 'August',
            'SEP' => 'September', 'OCT' => 'October', 'NOV' => 'November', 'DEC' => 'December',
        ];

        return preg_replace_callback('/\b(' . implode('|', array_keys($months)) . ')\b/u', static function (array $match) use ($months): string {
            return $months[$match[1]];
        }, $date) ?? $date;
    }

    private function datePhrase(string $date): string
    {
        $date = trim($date);
        if ($date === '') {
            return '';
        }

        if (preg_match('/^(about|before|after|estimated|calculated)\b/i', $date) === 1) {
            return $date;
        }

        if (preg_match('/^\d{4}$/', $date) === 1 || preg_match('/^[A-Za-z]+ \d{4}$/', $date) === 1) {
            return 'in ' . $date;
        }

        return 'on ' . $date;
    }

    private function lifeLabel(Individual $person): string
    {
        $cacheKey = $person->xref();
        if (isset($this->lifeLabelCache[$cacheKey])) {
            return $this->lifeLabelCache[$cacheKey];
        }

        $birth = $this->firstFact($person, 'BIRT');
        $death = $this->firstFact($person, 'DEAT');
        $birthYear = $this->firstYear($birth['date'] ?? '');
        $deathYear = $this->firstYear($death['date'] ?? '');

        if ($birthYear < 999999 && $deathYear < 999999) {
            $this->lifeLabelCache[$cacheKey] = $birthYear . '–' . $deathYear;
            return $this->lifeLabelCache[$cacheKey];
        }
        if ($birthYear < 999999) {
            $this->lifeLabelCache[$cacheKey] = (string) $birthYear;
            return $this->lifeLabelCache[$cacheKey];
        }
        if ($deathYear < 999999) {
            $this->lifeLabelCache[$cacheKey] = '–' . $deathYear;
            return $this->lifeLabelCache[$cacheKey];
        }

        $this->lifeLabelCache[$cacheKey] = '';

        return '';
    }

    private function firstYear(string $date): int
    {
        return preg_match('/\b(\d{4})\b/', $date, $match) === 1 ? (int) $match[1] : 999999;
    }

    /**
     * @return array<string,string>
     */
    private function pronouns(string $sex): array
    {
        if ($sex === 'M') {
            return [
                'subject' => 'he', 'subject_cap' => 'He', 'object' => 'him', 'possessive' => 'his', 'be_past' => 'was',
            ];
        }
        if ($sex === 'F') {
            return [
                'subject' => 'she', 'subject_cap' => 'She', 'object' => 'her', 'possessive' => 'her', 'be_past' => 'was',
            ];
        }

        return [
            'subject' => 'they', 'subject_cap' => 'They', 'object' => 'them', 'possessive' => 'their', 'be_past' => 'were',
        ];
    }

    /**
     * @param array<int,string> $items
     */
    private function humanList(array $items): string
    {
        $items = array_values(array_filter(array_map('trim', $items)));
        $count = count($items);
        if ($count === 0) {
            return '';
        }
        if ($count === 1) {
            return $items[0];
        }
        if ($count === 2) {
            return $items[0] . ' and ' . $items[1];
        }

        $last = array_pop($items);

        return implode(', ', $items) . ' and ' . $last;
    }

    private function personUrl(Individual $person): string
    {
        try {
            return $person->url();
        } catch (Throwable) {
            return '';
        }
    }

    private function anchorId(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9_-]+/', '-', $value) ?? '';

        return trim(strtolower($value), '-');
    }
};
