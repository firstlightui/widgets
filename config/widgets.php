<?php

return [
    /*
    | The widgets people can add to the Home Screen, and on iOS the Lock Screen. They are compiled
    | into the app, so a change takes effect on the next build. Up to five. What each widget shows
    | is set at runtime with Widgets::set().
    |
    | Each id maps to:
    |   title        the name people see in the widget gallery
    |   description  a line under it in the gallery
    |   sizes        any of 'small', 'medium' (Home Screen, both platforms) and 'lock' (iOS Lock Screen)
    |
    | Example:
    |   'clinic.today' => [
    |       'title' => 'Today',
    |       'description' => 'Your next appointment and the waiting room',
    |       'sizes' => ['small', 'medium', 'lock'],
    |   ],
    */
    'widgets' => [],

    /*
    | Button actions: the id a button names, mapped to an invokable class that receives a
    | WidgetPress and may return new WidgetContent. They run in the app's PHP, which iOS and Android
    | start in the background when the button is pressed with the app closed.
    */
    'actions' => [],

    'ios' => [
        // The widget extension's bundle id is <app id>.<suffix>.
        'extension_suffix' => 'widgets',

        // The App Group the app and the extension share; null for group.<app id>.
        'app_group' => env('WIDGETS_IOS_APP_GROUP'),

        // Name of the extension's App Store provisioning profile, for manual release signing.
        'provisioning_profile' => env('WIDGETS_IOS_PROVISIONING_PROFILE'),
    ],
];
