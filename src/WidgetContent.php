<?php

declare(strict_types=1);

namespace FirstlightUI\Widgets;

use DateTimeInterface;
use InvalidArgumentException;

/**
 * What a widget shows. The system draws widgets with the app closed, so this is data stored on the
 * device, not code: a countdown ticks because the system counts down to endsAt, and buttons name
 * actions in config('widgets.actions') that PHP runs when pressed.
 */
final class WidgetContent
{
    public const int MAX_ROWS = 3;

    public const int MAX_BUTTONS = 2;

    private ?string $value = null;

    private ?string $subtitle = null;

    /** @var list<array{label: string, detail: ?string}> */
    private array $rows = [];

    private bool $private = false;

    private ?string $lockedTitle = null;

    private ?string $lockedSubtitle = null;

    private ?float $progress = null;

    private ?int $endsAt = null;

    private ?string $icon = null;

    private ?string $color = null;

    private ?string $link = null;

    /** @var list<array{id: string, label: string, unlock: bool}> */
    private array $buttons = [];

    private function __construct(private string $title) {}

    public static function make(string $title): self
    {
        return new self(self::text($title, 'title'));
    }

    /** The large text, such as "2 waiting" or "10:30". */
    public function value(?string $value): self
    {
        $this->value = $value === null ? null : self::text($value, 'value', 40);

        return $this;
    }

    public function subtitle(?string $subtitle): self
    {
        $this->subtitle = $subtitle === null ? null : self::text($subtitle, 'subtitle');

        return $this;
    }

    /** A line in the widget's list, shown in medium and larger widgets. */
    public function row(string $label, ?string $detail = null): self
    {
        if (count($this->rows) >= self::MAX_ROWS) {
            throw new InvalidArgumentException('A widget shows at most '.self::MAX_ROWS.' rows.');
        }

        $this->rows[] = ['label' => self::text($label, 'row'), 'detail' => $detail === null ? null : self::text($detail, 'row detail', 40)];

        return $this;
    }

    /**
     * Hide the value, subtitle and rows wherever the system hides sensitive widget content, such
     * as the iOS Lock Screen, showing the locked text in their place.
     */
    public function private(string $lockedTitle, ?string $lockedSubtitle = null): self
    {
        $this->private = true;
        $this->lockedTitle = self::text($lockedTitle, 'locked title');
        $this->lockedSubtitle = $lockedSubtitle === null ? null : self::text($lockedSubtitle, 'locked subtitle');

        return $this;
    }

    /** Progress from 0 to 1. */
    public function progress(?float $progress): self
    {
        if ($progress !== null && ($progress < 0 || $progress > 1)) {
            throw new InvalidArgumentException('Widget progress must be between 0 and 1.');
        }

        $this->progress = $progress;

        return $this;
    }

    /** A countdown to this moment, kept running by the system. */
    public function countdown(?DateTimeInterface $endsAt): self
    {
        $this->endsAt = $endsAt?->getTimestamp();

        return $this;
    }

    /** An SF Symbol name on iOS, such as calendar; Android shows the app's icon. */
    public function icon(?string $symbol): self
    {
        if ($symbol !== null && preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)*$/', $symbol) !== 1) {
            throw new InvalidArgumentException("[{$symbol}] is not an SF Symbol name such as calendar.");
        }

        $this->icon = $symbol;

        return $this;
    }

    public function color(?string $hex): self
    {
        if ($hex !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) !== 1) {
            throw new InvalidArgumentException('Widget colours are six-digit hex colours such as #0A84FF.');
        }

        $this->color = $hex === null ? null : strtoupper($hex);

        return $this;
    }

    /** The app path a tap opens, such as /today. */
    public function link(?string $path): self
    {
        if ($path !== null && (! str_starts_with($path, '/') || str_starts_with($path, '//'))) {
            throw new InvalidArgumentException('A widget link is an app path starting with a single /.');
        }

        $this->link = $path;

        return $this;
    }

    /**
     * A button that runs the action with this id from config('widgets.actions'), without opening
     * the app. With $unlock, the phone must be unlocked first. Shown in medium and larger widgets.
     */
    public function button(string $action, string $label, bool $unlock = false): self
    {
        if (preg_match('/^[a-z0-9]+(?:[.-][a-z0-9]+)*$/', $action) !== 1) {
            throw new InvalidArgumentException("[{$action}] is not a valid action id: use lowercase letters, digits, dots and dashes.");
        }

        if (count($this->buttons) >= self::MAX_BUTTONS) {
            throw new InvalidArgumentException('A widget shows at most '.self::MAX_BUTTONS.' buttons.');
        }

        $this->buttons[] = ['id' => $action, 'label' => self::text($label, 'button label', 30), 'unlock' => $unlock];

        return $this;
    }

    /**
     * The wire format both native sides read.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $content = array_filter([
            'title' => $this->title,
            'value' => $this->value,
            'subtitle' => $this->subtitle,
            'private' => $this->private,
            'locked_title' => $this->lockedTitle,
            'locked_subtitle' => $this->lockedSubtitle,
            'progress' => $this->progress,
            'ends_at' => $this->endsAt,
            'icon' => $this->icon,
            'color' => $this->color,
            'link' => $this->link,
        ], fn ($value) => $value !== null);

        $content['rows'] = $this->rows;
        $content['buttons'] = $this->buttons;

        return $content;
    }

    /**
     * @param  array<string, mixed>  $content
     */
    public static function fromArray(array $content): self
    {
        $made = self::make((string) ($content['title'] ?? ''))
            ->value(isset($content['value']) ? (string) $content['value'] : null)
            ->subtitle(isset($content['subtitle']) ? (string) $content['subtitle'] : null)
            ->progress(isset($content['progress']) ? (float) $content['progress'] : null)
            ->icon(isset($content['icon']) ? (string) $content['icon'] : null)
            ->color(isset($content['color']) ? (string) $content['color'] : null)
            ->link(isset($content['link']) ? (string) $content['link'] : null);

        if (isset($content['ends_at'])) {
            $made->endsAt = (int) $content['ends_at'];
        }

        if (($content['private'] ?? false) === true) {
            $made->private((string) ($content['locked_title'] ?? ''), isset($content['locked_subtitle']) ? (string) $content['locked_subtitle'] : null);
        }

        foreach (is_array($content['rows'] ?? null) ? $content['rows'] : [] as $row) {
            $made->row((string) $row['label'], isset($row['detail']) ? (string) $row['detail'] : null);
        }

        foreach (is_array($content['buttons'] ?? null) ? $content['buttons'] : [] as $button) {
            $made->button((string) $button['id'], (string) $button['label'], (bool) ($button['unlock'] ?? false));
        }

        return $made;
    }

    private static function text(string $value, string $name, int $max = 80): string
    {
        $value = trim($value);

        if ($value === '' || mb_strlen($value) > $max) {
            throw new InvalidArgumentException("A widget {$name} needs 1 to {$max} characters.");
        }

        return $value;
    }
}
