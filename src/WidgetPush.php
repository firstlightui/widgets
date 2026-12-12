<?php

declare(strict_types=1);

namespace FirstlightUI\Widgets;

use FirstlightUI\Widgets\Events\WidgetPushed;
use InvalidArgumentException;

/**
 * Server side: the Firebase Cloud Messaging message that sets a widget's content on a phone.
 *
 * It is a data message for an FCM push plugin such as nativephp/mobile-firebase, which starts the
 * app's PHP in the background and dispatches WidgetPushed. Add the device's FCM token and send it
 * with the FCM v1 API from your server. iOS delivers background pushes when it chooses, so a
 * widget may update minutes later, and not at all after the person force-quits the app.
 */
final class WidgetPush
{
    /** FCM and APNs both refuse larger payloads. */
    public const int MAX_BYTES = 4000;

    /**
     * The FCM v1 `message` object, without its `token`.
     *
     * @return array<string, mixed>
     */
    public static function message(string $widget, WidgetContent $content): array
    {
        if (preg_match('/^[a-z0-9]+(?:[.-][a-z0-9]+)*$/', $widget) !== 1) {
            throw new InvalidArgumentException("[{$widget}] is not a valid widget id.");
        }

        $payload = json_encode(['widget' => $widget, 'content' => $content->toArray()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        if (strlen($payload) > self::MAX_BYTES) {
            throw new InvalidArgumentException('This widget content is too large to push: shorten its text or rows.');
        }

        return [
            'data' => ['event' => WidgetPushed::class, 'payload' => $payload],
            'android' => ['priority' => 'high'],
            'apns' => [
                'headers' => ['apns-push-type' => 'background', 'apns-priority' => '5'],
                'payload' => ['aps' => ['content-available' => 1]],
            ],
        ];
    }
}
