<?php

declare(strict_types=1);

namespace FirstlightUI\Widgets;

use Carbon\CarbonImmutable;

/**
 * One press of a widget button, handed to the action's class.
 *
 * pressedAt is earlier than now when PHP could not start at the time and the press runs from the
 * queue on a later launch.
 */
final readonly class WidgetPress
{
    /**
     * @param  array<string, mixed>  $content  what the widget showed when the button was pressed
     */
    public function __construct(
        public string $id,
        public string $widget,
        public string $action,
        public CarbonImmutable $pressedAt,
        public array $content,
        public bool $queued,
    ) {}
}
