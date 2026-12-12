<?php

declare(strict_types=1);

namespace FirstlightUI\Widgets\Facades;

use FirstlightUI\Widgets\Widget;
use FirstlightUI\Widgets\WidgetContent;
use FirstlightUI\Widgets\WidgetPress;
use Illuminate\Support\Facades\Facade;

/**
 * @method static list<Widget> widgets()
 * @method static Widget widget(string $id)
 * @method static bool set(string $id, WidgetContent $content)
 * @method static WidgetContent|null content(string $id)
 * @method static WidgetContent|null run(WidgetPress $press)
 * @method static int runQueuedPresses()
 *
 * @see \FirstlightUI\Widgets\Widgets
 */
final class Widgets extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \FirstlightUI\Widgets\Widgets::class;
    }
}
