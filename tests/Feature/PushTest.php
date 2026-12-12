<?php

use FirstlightUI\Widgets\WidgetContent;
use FirstlightUI\Widgets\WidgetPush;

// Stands in for NativePHP's bridge, recording what PHP asked the device to do.
if (! function_exists('nativephp_call')) {
    function nativephp_call(string $method, string $parameters): string
    {
        $GLOBALS['nativephp_calls'][] = [$method, json_decode($parameters, true)];

        return json_encode(['status' => 'success', 'data' => ['set' => true]]);
    }
}

beforeEach(function () {
    $GLOBALS['nativephp_calls'] = [];
    config(['widgets.widgets' => ['clinic.today' => ['title' => 'Today']]]);
});

/** What an FCM push plugin such as nativephp/mobile-firebase does with a data message. */
function deliver(array $message): void
{
    $event = $message['data']['event'];

    event(new $event(...json_decode($message['data']['payload'], true)));
}

it('sets the pushed content on the device when the message arrives', function () {
    $content = WidgetContent::make('Today')->value('11:00 · Ben Cho')->subtitle('1 waiting')->private('Appointment today');

    deliver(WidgetPush::message('clinic.today', $content));

    expect($GLOBALS['nativephp_calls'])->toBe([['Widgets.Set', ['id' => 'clinic.today', 'content' => $content->toArray()]]]);
});

it('builds a data message iOS delivers in the background', function () {
    $message = WidgetPush::message('clinic.today', WidgetContent::make('Today'));

    expect($message['apns']['headers'])->toBe(['apns-push-type' => 'background', 'apns-priority' => '5'])
        ->and($message['apns']['payload']['aps'])->toBe(['content-available' => 1])
        ->and($message['data'])->each->toBeString()
        ->and($message)->not->toHaveKey('notification');
});

it('ignores content pushed for a widget the app does not have', function () {
    deliver(WidgetPush::message('waiting-room', WidgetContent::make('Today')));

    expect($GLOBALS['nativephp_calls'])->toBe([]);
});
