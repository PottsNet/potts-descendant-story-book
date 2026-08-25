<?php

declare(strict_types=1);

namespace PottsDescendantStoryBook;

use Fisharebest\Webtrees\Individual;
use Throwable;

/**
 * Optional adapter for Potts Biography / Potts Life Story Engine.
 *
 * The descendant book has no hard dependency on Potts Biography. When its
 * classes are loaded by webtrees, this bridge uses the same LifeStoryBuilder
 * that powers the Biography tab. Otherwise the book module keeps working with
 * its own privacy-aware narrative fallback.
 */
final class LifeStoryBridge
{
    private bool $resolved = false;
    private ?object $builder = null;
    private string $status = 'unavailable';

    public function isAvailable(): bool
    {
        return $this->builder() !== null;
    }

    public function status(): string
    {
        $this->builder();

        return $this->status;
    }

    /**
     * @return array{
     *   introduction:string,
     *   cover_quote:string,
     *   chapters:list<array{key:string,title:string,stage:string,subtitle:string,narrative:string,transition:string,event_count:int}>,
     *   highlights:list<string>,
     *   turning_points:list<array{year:string,title:string,summary:string,chapter:string,accent:string}>,
     *   event_count:int
     * }|null
     */
    public function build(Individual $individual): ?array
    {
        $builder = $this->builder();
        if ($builder === null || !method_exists($builder, 'build')) {
            return null;
        }

        try {
            $story = $builder->build($individual);
            if (!is_object($story)) {
                $this->status = 'error';
                return null;
            }

            $chapters = [];
            $chapterSource = $story->chapters ?? [];
            if (is_iterable($chapterSource)) {
                foreach ($chapterSource as $key => $chapter) {
                    if (!is_object($chapter)) {
                        continue;
                    }

                    $narrative = $this->cleanText((string) ($chapter->narrative ?? ''));
                    $subtitle = $this->cleanText((string) ($chapter->subtitle ?? ''));
                    $transition = $this->cleanText((string) ($chapter->transition ?? ''));
                    if ($narrative === '' && $subtitle === '' && $transition === '') {
                        continue;
                    }

                    $eventCount = 0;
                    if (method_exists($chapter, 'eventCount')) {
                        try {
                            $eventCount = max(0, (int) $chapter->eventCount());
                        } catch (Throwable) {
                            $eventCount = 0;
                        }
                    }

                    $chapters[] = [
                        'key' => $this->cleanText((string) ($chapter->key ?? $key)),
                        'title' => $this->cleanText((string) ($chapter->title ?? '')),
                        'stage' => $this->cleanText((string) ($chapter->stageLabel ?? '')),
                        'subtitle' => $subtitle,
                        'narrative' => $narrative,
                        'transition' => $transition,
                        'event_count' => $eventCount,
                    ];
                }
            }

            $eventCount = 0;
            if (method_exists($story, 'eventCount')) {
                try {
                    $eventCount = max(0, (int) $story->eventCount());
                } catch (Throwable) {
                    $eventCount = 0;
                }
            }

            return [
                'introduction' => $this->cleanText((string) ($story->introduction ?? '')),
                'cover_quote' => $this->cleanText((string) ($story->coverQuote ?? '')),
                'chapters' => $chapters,
                'highlights' => $this->cleanStringList($story->highlights ?? []),
                'turning_points' => $this->turningPoints($story->turningPoints ?? []),
                'event_count' => $eventCount,
            ];
        } catch (Throwable) {
            $this->status = 'error';
            return null;
        }
    }

    private function builder(): ?object
    {
        if ($this->resolved) {
            return $this->builder;
        }

        $this->resolved = true;

        $classes = [
            'timeline' => '\\PottsLifeStoryEngine\\TimelineFactFilter',
            'media_classifier' => '\\PottsLifeStoryEngine\\MediaClassifier',
            'note_extractor' => '\\PottsLifeStoryEngine\\NoteExtractor',
            'classifier' => '\\PottsLifeStoryEngine\\EventClassifier',
            'name_resolver' => '\\PottsLifeStoryEngine\\NameResolver',
            'narrative' => '\\PottsLifeStoryEngine\\NarrativeBuilder',
            'historical_facts' => '\\PottsLifeStoryEngine\\HistoricalFactsProvider',
            'historical' => '\\PottsLifeStoryEngine\\HistoricalContextBuilder',
            'media_context' => '\\PottsLifeStoryEngine\\MediaContextResolver',
            'media_placement' => '\\PottsLifeStoryEngine\\MediaPlacementEngine',
            'builder' => '\\PottsLifeStoryEngine\\LifeStoryBuilder',
        ];

        foreach ($classes as $class) {
            if (!class_exists($class)) {
                $this->status = 'unavailable';
                return null;
            }
        }

        try {
            $timelineClass = $classes['timeline'];
            $mediaClassifierClass = $classes['media_classifier'];
            $noteExtractorClass = $classes['note_extractor'];
            $classifierClass = $classes['classifier'];
            $nameResolverClass = $classes['name_resolver'];
            $narrativeClass = $classes['narrative'];
            $historicalFactsClass = $classes['historical_facts'];
            $historicalClass = $classes['historical'];
            $mediaContextClass = $classes['media_context'];
            $mediaPlacementClass = $classes['media_placement'];
            $builderClass = $classes['builder'];

            $timeline = new $timelineClass();
            $mediaClassifier = new $mediaClassifierClass();
            $noteExtractor = new $noteExtractorClass();
            $classifier = new $classifierClass($mediaClassifier, $noteExtractor);
            $nameResolver = new $nameResolverClass();
            $narrative = new $narrativeClass($nameResolver);
            $historicalFacts = new $historicalFactsClass();
            $historical = new $historicalClass($historicalFacts);
            $mediaContext = new $mediaContextClass();
            $mediaPlacement = new $mediaPlacementClass($timeline, $mediaContext);
            $this->builder = new $builderClass($classifier, $narrative, $historical, $mediaPlacement, $timeline);
            $this->status = 'active';
        } catch (Throwable) {
            $this->builder = null;
            $this->status = 'error';
        }

        return $this->builder;
    }

    private function cleanText(string $value): string
    {
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/[\t ]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s*\R\s*/u', ' ', $value) ?? $value;

        return trim($value);
    }

    /** @return list<string> */
    private function cleanStringList(mixed $items): array
    {
        if (!is_iterable($items)) {
            return [];
        }

        $clean = [];
        foreach ($items as $item) {
            $text = $this->cleanText((string) $item);
            if ($text !== '') {
                $clean[$text] = $text;
            }
        }

        return array_values($clean);
    }

    /** @return list<array{year:string,title:string,summary:string,chapter:string,accent:string}> */
    private function turningPoints(mixed $items): array
    {
        if (!is_iterable($items)) {
            return [];
        }

        $points = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $title = $this->cleanText((string) ($item['title'] ?? ''));
            $summary = $this->cleanText((string) ($item['summary'] ?? ''));
            if ($title === '' && $summary === '') {
                continue;
            }

            $points[] = [
                'year' => $this->cleanText((string) ($item['year'] ?? '')),
                'title' => $title,
                'summary' => $summary,
                'chapter' => $this->cleanText((string) ($item['chapter'] ?? '')),
                'accent' => $this->cleanText((string) ($item['accent'] ?? '')),
            ];
        }

        return $points;
    }
}
