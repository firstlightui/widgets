<?php

declare(strict_types=1);

namespace FirstlightUI\Widgets\Events;

/**
 * New content for a widget, sent from a server in a data message that WidgetPush::message() built.
 * An FCM push plugin such as nativephp/mobile-firebase dispatches it in the app's PHP, which it
 * starts in the background when the app is closed, and the plugin shows the content.
 */
final readonly class WidgetPushed
{
    /**
     * @param  array<string, mixed>  $content  WidgetContent::toArray()
     */
    public function __construct(
        public string $widget,
        public array $content,
    ) {}
}
