<?php

declare(strict_types=1);

namespace FirstlightUI\Widgets;

use InvalidArgumentException;

/**
 * One widget from config('widgets.widgets'). Widgets are compiled into the app: iOS needs a
 * WidgetKit widget for each one, and Android an AppWidgetProvider declared in the manifest.
 */
final readonly class Widget
{
    public const int MAX = 5;

    /** small and medium are home-screen sizes on both platforms; lock is the iOS Lock Screen. */
    public const array SIZES = ['small', 'medium', 'lock'];

    /**
     * @param  list<string>  $sizes
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $description,
        public array $sizes,
    ) {}

    /**
     * @param  array<mixed>  $widgets
     * @return list<self>
     */
    public static function all(array $widgets): array
    {
        if (count($widgets) > self::MAX) {
            throw new InvalidArgumentException('Widgets supports at most '.self::MAX.' widgets.');
        }

        $all = [];

        foreach ($widgets as $id => $widget) {
            $all[] = self::fromConfig((string) $id, is_array($widget) ? $widget : []);
        }

        return $all;
    }

    /**
     * @param  array<mixed>  $config
     */
    public static function fromConfig(string $id, array $config): self
    {
        if (preg_match('/^[a-z0-9]+(?:[.-][a-z0-9]+)*$/', $id) !== 1 || strlen($id) > 64) {
            throw new InvalidArgumentException("[{$id}] is not a valid widget id: use lowercase letters, digits, dots and dashes.");
        }

        $title = trim((string) ($config['title'] ?? ''));

        if ($title === '' || mb_strlen($title) > 40) {
            throw new InvalidArgumentException("Widget [{$id}] needs a title of 1 to 40 characters.");
        }

        $description = trim((string) ($config['description'] ?? ''));

        if (mb_strlen($description) > 120) {
            throw new InvalidArgumentException("Widget [{$id}] has a description over 120 characters.");
        }

        $sizes = array_values(array_unique((array) ($config['sizes'] ?? self::SIZES)));

        if ($sizes === [] || array_diff($sizes, self::SIZES) !== []) {
            throw new InvalidArgumentException("Widget [{$id}] has sizes [".implode(', ', $sizes).']: use '.implode(', ', self::SIZES).'.');
        }

        if (array_intersect($sizes, ['small', 'medium']) === []) {
            throw new InvalidArgumentException("Widget [{$id}] needs small or medium: Android has no Lock Screen widgets on phones.");
        }

        return new self($id, $title, $description, $sizes);
    }
}
