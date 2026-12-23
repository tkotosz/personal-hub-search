<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidDocument;
use App\Domain\SearchDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The edges of a search document's rules (contract/search.md): what is refused, what is cut. */
final class SearchDocumentTest extends TestCase
{
    /** @return iterable<string, array{array<string, mixed>, non-empty-string}> */
    public static function refused(): iterable
    {
        $valid = ['type' => 'activity', 'id' => 'a1', 'title' => 'Ride', 'link' => '/activities/a1'];
        yield 'no type' => [['type' => null] + $valid, 'type is not'];
        yield 'a type with a digit' => [['type' => 'activity2'] + $valid, 'type is not'];
        yield 'a type 51 long' => [['type' => str_repeat('a', 51)] + $valid, 'type is not'];
        yield 'an empty id' => [['id' => ''] + $valid, 'id is not'];
        yield 'an id 101 long' => [['id' => str_repeat('1', 101)] + $valid, 'id is not'];
        yield 'a blank title' => [['title' => '  '] + $valid, 'title is missing'];
        yield 'a link with a host' => [['link' => '//evil.example/x'] + $valid, 'link is not'];
        yield 'a full URL' => [['link' => 'https://evil.example/x'] + $valid, 'link is not'];
        yield 'a link with a space' => [['link' => '/a b'] + $valid, 'link is not'];
        yield 'a link 501 long' => [['link' => '/' . str_repeat('a', 500)] + $valid, 'link is not'];
        yield 'a date without a zone' => [['date' => '2026-12-14T10:00:00'] + $valid, 'date is not'];
        yield 'a language that is no tag' => [['language' => 'hungarian!'] + $valid, 'language is not'];
        yield 'described that is no boolean' => [['described' => 'yes'] + $valid, 'described is not'];
        yield 'about no service' => [['about' => ['id' => 'x']] + $valid, 'about names no service'];
        yield 'about without an id' => [['about' => ['service' => 'files', 'id' => '']] + $valid, 'about has no id'];
        yield 'keywords that are no list' => [['keywords' => ['a' => 'x']] + $valid, 'keywords is not'];
    }

    /**
     * @param array<string, mixed> $data
     * @param non-empty-string $reason
     */
    #[DataProvider('refused')]
    public function testARuleBrokenIsRefused(array $data, string $reason): void
    {
        $document = SearchDocument::from('activities', $data);

        self::assertInstanceOf(InvalidDocument::class, $document);
        self::assertStringStartsWith($reason, $document->reason);
    }

    public function testASourceThatIsNoServiceNameIsRefused(): void
    {
        $document = SearchDocument::from(
            'Activities',
            ['type' => 'activity', 'id' => 'a1', 'title' => 'x', 'link' => '/'],
        );

        self::assertInstanceOf(InvalidDocument::class, $document);
    }

    public function testTooMuchIsCutAndControlCharactersTakenOut(): void
    {
        $document = SearchDocument::from('activities', [
            'type' => 'activity',
            'id' => 'a1',
            'title' => str_repeat('t', 301),
            'link' => '/activities/a1',
            'text' => "a\u{1}b\u{2}c" . str_repeat('x', 20000),
            'keywords' => [...array_fill(0, 51, 'k'), '  '],
            'date' => '2026-12-14T11:00:00+01:00',
            'language' => 'hu',
        ]);

        self::assertInstanceOf(SearchDocument::class, $document);
        self::assertSame(300, mb_strlen($document->title));
        self::assertStringEndsWith('…', $document->title);
        self::assertSame(20000, mb_strlen($document->text));
        self::assertStringStartsWith('abc', $document->text);
        self::assertCount(50, $document->keywords);
        self::assertSame('2026-12-14T10:00:00+00:00', $document->date?->format('c'));
        self::assertSame('hu', $document->language);
    }
}
