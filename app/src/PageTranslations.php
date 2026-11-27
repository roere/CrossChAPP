<?php

declare(strict_types=1);

/** File-based messages remain available when the database is offline. */
final class PageTranslations
{
    private const DEFAULT_LANGUAGE = 'de';
    private array $messages;
    private array $fallback;

    public function __construct(public readonly string $language = self::DEFAULT_LANGUAGE)
    {
        if (!in_array($language, ['de', 'en'], true)) throw new InvalidArgumentException('Unsupported language.');
        $this->fallback = require dirname(__DIR__) . '/locales/' . self::DEFAULT_LANGUAGE . '.php';
        $this->messages = $language === self::DEFAULT_LANGUAGE ? $this->fallback : require dirname(__DIR__) . '/locales/' . $language . '.php';
    }

    public static function forRequest(): self
    {
        $preferences = [];
        foreach (explode(',', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $position => $entry) {
            if (preg_match('/^\s*(de|en)(?:-[a-z0-9-]+)?\s*(?:;\s*q=(0(?:\.\d{1,3})?|1(?:\.0{1,3})?))?\s*$/i', $entry, $match) !== 1) continue;
            $quality = isset($match[2]) ? (float) $match[2] : 1.0;
            if ($quality > 0) $preferences[] = ['language' => strtolower($match[1]), 'quality' => $quality, 'position' => $position];
        }
        usort($preferences, static fn (array $left, array $right): int => ($right['quality'] <=> $left['quality']) ?: ($left['position'] <=> $right['position']));
        return new self($preferences[0]['language'] ?? self::DEFAULT_LANGUAGE);
    }

    public function text(string $key): string
    {
        $message = $this->messages[$key] ?? $this->fallback[$key] ?? null;
        if (!is_string($message)) throw new LogicException('Unknown page translation key.');
        return $message;
    }
}
