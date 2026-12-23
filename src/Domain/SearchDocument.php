<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Tkotosz\NoThrow\NoThrow;

/**
 * A search document as an event's `data` carries it (contract/search.md): what the search box
 * finds and shows. Text too long is cut, as the contract says; a document missing what it must
 * have is refused. `described`: its text says in words what the thing is, so it is also found by
 * meaning. `about`: it stands for another service's record (a memory of an activity).
 */
final readonly class SearchDocument
{
    public const int TITLE_MAX = 300;
    public const int TEXT_MAX = 20000;
    public const int LINK_MAX = 500;
    public const int KEYWORDS_MAX = 50;
    public const int KEYWORD_MAX = 100;

    /** @param list<string> $keywords */
    #[NoThrow]
    private function __construct(
        public DocumentKey $key,
        public string $title,
        public string $text,
        public string $link,
        public ?DateTimeImmutable $date,
        public ?string $language,
        public array $keywords,
        public bool $described,
        public ?RecordRef $about,
    ) {
    }

    /**
     * The document an event's `data` describes, sent by `$service`, or why it is not one.
     *
     * @param array<array-key, mixed> $data
     */
    #[NoThrow]
    public static function from(string $service, array $data): self|InvalidDocument
    {
        $key = DocumentKey::from($service, $data['type'] ?? null, $data['id'] ?? null);
        if ($key instanceof InvalidDocument) {
            return $key;
        }
        $title = is_string($data['title'] ?? null) ? self::clean($data['title']) : '';
        if (trim($title) === '') {
            return new InvalidDocument('title is missing or empty');
        }
        $link = $data['link'] ?? null;
        if (!is_string($link) || !self::isAdminLink($link)) {
            return new InvalidDocument(
                'link is not an admin link (a path starting with one /, at most 500 characters)',
            );
        }
        $text = $data['text'] ?? null;
        if ($text !== null && !is_string($text)) {
            return new InvalidDocument('text is not a string');
        }
        $date = self::date($data['date'] ?? null);
        if ($date instanceof InvalidDocument) {
            return $date;
        }
        $language = $data['language'] ?? null;
        $tag = '/^[a-zA-Z]{2,8}(-[a-zA-Z0-9]{1,8})*$/';
        // @phpstan-ignore theCodingMachineSafe.function (a fixed, valid pattern: false never comes)
        if ($language !== null && (!is_string($language) || preg_match($tag, $language) !== 1)) {
            return new InvalidDocument('language is not a BCP 47 tag');
        }
        $keywords = $data['keywords'] ?? [];
        if (!is_array($keywords) || !array_is_list($keywords)) {
            return new InvalidDocument('keywords is not a list');
        }
        $words = [];
        foreach (array_slice($keywords, 0, self::KEYWORDS_MAX) as $keyword) {
            if (!is_string($keyword)) {
                return new InvalidDocument('keywords holds something that is not a string');
            }
            $word = trim(self::cut(self::clean($keyword), self::KEYWORD_MAX));
            if ($word !== '') {
                $words[] = $word;
            }
        }

        $described = $data['described'] ?? false;
        if (!is_bool($described)) {
            return new InvalidDocument('described is not true or false');
        }
        $about = isset($data['about']) ? RecordRef::from($data['about']) : null;
        if ($about instanceof InvalidDocument) {
            return $about;
        }

        return new self(
            $key,
            self::cut($title, self::TITLE_MAX),
            self::cut(self::clean($text ?? ''), self::TEXT_MAX),
            $link,
            $date,
            $language,
            $words,
            $described,
            $about,
        );
    }

    /** A path in the admin app: one `/` first, no scheme or host, no spaces or control characters. */
    #[NoThrow]
    public static function isAdminLink(string $link): bool
    {
        return strlen($link) <= self::LINK_MAX
            && str_starts_with($link, '/')
            && !str_starts_with($link, '//')
            // @phpstan-ignore theCodingMachineSafe.function (a fixed, valid pattern: false never comes)
            && preg_match('/[\s\x00-\x1F\x7F\\\\]/', $link) !== 1;
    }

    /** @return DateTimeImmutable|InvalidDocument|null */
    #[NoThrow]
    private static function date(mixed $value): DateTimeImmutable|InvalidDocument|null
    {
        if ($value === null) {
            return null;
        }
        $iso = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/';
        // @phpstan-ignore theCodingMachineSafe.function (a fixed, valid pattern: false never comes)
        if (!is_string($value) || preg_match($iso, $value) !== 1) {
            return new InvalidDocument('date is not an ISO 8601 date and time');
        }
        try {
            // @phpstan-ignore theCodingMachineSafe.class (bad text throws: caught; setTimezone never fails)
            return new DateTimeImmutable($value)->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception) {
            return new InvalidDocument('date is not an ISO 8601 date and time');
        }
    }

    /** Control characters out (the index marks matches with two of them), spaces kept. */
    #[NoThrow]
    private static function clean(string $text): string
    {
        // @phpstan-ignore theCodingMachineSafe.function (a fixed pattern on scrubbed UTF-8: null never comes)
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', mb_scrub($text, 'UTF-8'));
    }

    #[NoThrow]
    private static function cut(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }
}
