# Firstlight Widgets

Widgets lets people see your NativePHP Mobile app at a glance: Home Screen and Lock Screen widgets on iOS and home-screen widgets on Android, defined once in `config/widgets.php` and filled from PHP.

- **Set content from PHP:** `Widgets::set()` stores a title, a large value, a subtitle, up to three rows, progress, a countdown, an icon, a colour and a link. The system draws it with the app closed, and keeps the countdown running on its own.
- **Buttons run PHP with the app closed:** up to two buttons, each naming an invokable PHP class. A press starts the app's PHP in the background, runs the action, and shows the content it returns. If PHP can't start, the press is queued and runs on the next launch.
- **Private content:** with `private()`, iOS shows the locked text in place of the value, subtitle and rows wherever it hides sensitive widget content, such as the Lock Screen of a locked iPhone.

Free and MIT licensed. Composer package `firstlightui/widgets`, PHP namespace `FirstlightUI\Widgets`, Kotlin package `dev.firstlightui.plugins.widgets`. Requires PHP 8.4 or later, `nativephp/mobile` ^4.9, Android 8 (API 26) or later and iOS 18 or later.

It runs on the iOS 27 simulator, the Android 17 emulator, and a physical iPhone and Android phone in signed TestFlight and Google Play builds of Firstlight Showcase 1.3.1. The iOS Lock Screen privacy has not been checked on a passcode-protected iPhone.

## What this does not do

- **Custom layouts.** Widgets draw one fixed template, the same on both platforms. A layout of your own needs SwiftUI and Android code.
- **Add widgets at runtime.** iOS and Android both need each widget compiled into the app, so widgets come from config and change on the next build. Up to five.
- **Android Lock Screen widgets.** Phones don't offer them, so Android widgets are home-screen only. A phone shows its home screen only when unlocked, so Android shows private content in full.
- **Scheduled updates.** A widget shows what the app or a push last set. Updating it on a timer is not built.
- **Different content per copy.** Every copy of a widget on the Home Screen shows the same content.

## Install

```bash
composer require firstlightui/widgets
php artisan native:plugin:register firstlightui/widgets
php artisan vendor:publish --tag=widgets-config
```

There is nothing to add to Xcode or `AndroidManifest.xml` yourself. On every `native:run` and `native:build`, the plugin's build hook adds a WidgetKit extension with one widget per entry on iOS, and an app widget provider per entry on Android.

### iOS signing

The extension is an app of its own inside yours, with the bundle ID `<app id>.widgets`, and both share the App Group `group.<app id>`, where widget content lives. Simulators and development builds sign automatically. Release builds need the App Group registered and assigned to both identifiers, and a provisioning profile for the extension: [Share Receiver's README](https://github.com/firstlightui/share-receiver#release-builds) walks through the same steps. Name the extension's profile in the build environment:

```dotenv
WIDGETS_IOS_PROVISIONING_PROFILE="<extension profile name>"
```

NativePHP Mobile 4.9 can't yet export an App Store build that keeps an extension's entitlements; support is in review in [NativePHP/mobile-air#696](https://github.com/NativePHP/mobile-air/pull/696) and [#794](https://github.com/NativePHP/mobile-air/pull/794). Until then, bind a `native:package` command that exports through Xcode with each extension's profile, as [Firstlight Showcase does](https://github.com/firstlightui/showcase/blob/main/app/Console/Commands/PackageWithExtensions.php). On Bifrost, install the extension profiles into `~/Library/Developer/Xcode/UserData/Provisioning Profiles` with a custom build command, as [Share Receiver's README](https://github.com/firstlightui/share-receiver#bifrost) shows.

## Define widgets

```php
// config/widgets.php
'widgets' => [
    'clinic.today' => [
        'title' => 'Today',
        'description' => 'Your next appointment and the waiting room',
        'sizes' => ['small', 'medium', 'lock'],   // lock is the iOS Lock Screen
    ],
],

'actions' => [
    'clinic.running-late' => App\Actions\RunningLate::class,
],
```

Small widgets show the title, value, countdown, subtitle and progress. Medium widgets add the rows and buttons. On the iOS Lock Screen, the rectangular widget shows the title and details, the inline one a single line, and the circular one the icon or progress.

## Fill a widget

```php
use FirstlightUI\Widgets\Facades\Widgets;
use FirstlightUI\Widgets\WidgetContent;

Widgets::set('clinic.today', WidgetContent::make('Today')
    ->value('10:30 · Dr Lee')
    ->subtitle('2 waiting')
    ->row('Ana Ruiz', '10:30')
    ->row('Ben Cho', '11:00')
    ->countdown($next->starts_at)
    ->private('Appointment today')
    ->icon('calendar')            // SF Symbol on iOS; Android shows the app icon
    ->color('#0A84FF')
    ->link('/today')
    ->button('clinic.running-late', 'Running late'));

Widgets::content('clinic.today');   // what the widget shows now
```

A tap anywhere else on the widget opens the app at `link`. On Android 12 and later, widgets take their background and text colours from the wallpaper (Material You); `color()` still tints the title, progress and buttons. Format times in the person's timezone: the app's `app.timezone` is usually UTC.

## Handle a button

The action receives a `WidgetPress`, with what the widget showed in `$press->content`, and may return the content to show next.

```php
use FirstlightUI\Widgets\WidgetContent;
use FirstlightUI\Widgets\WidgetPress;

final class RunningLate
{
    public function __invoke(WidgetPress $press): WidgetContent
    {
        // Tell your server here.
        return WidgetContent::fromArray($press->content)->subtitle('Running 15 min late');
    }
}
```

The action runs in the app's PHP, in the background when the app is closed, so keep it short. `$press->queued` is true when PHP couldn't start at the time of the press and the action runs on the next launch instead; `$press->pressedAt` is when it was pressed. An action that returns nothing leaves the widget as it is. A button made with `button(..., unlock: true)` asks for the passcode first on a locked iPhone.

## Update a widget from your server

A server sends new content through Firebase Cloud Messaging. The phone needs an FCM push plugin that dispatches data messages in the app's PHP, such as [nativephp/mobile-firebase](https://nativephp.com/plugins/nativephp/mobile-firebase). It starts the app's PHP in the background, even when the app is closed, and this plugin shows the content.

```php
use FirstlightUI\Widgets\WidgetContent;
use FirstlightUI\Widgets\WidgetPush;

$message = WidgetPush::message('clinic.today', WidgetContent::make('Today')
    ->value('11:00 · Ben Cho')
    ->subtitle('1 waiting')
    ->private('Appointment today'));

// Send ['message' => $message + ['token' => $fcmToken]] to the FCM v1 API.
```

`message()` builds a data-only message, so nothing appears in the notification shade. The content travels through Google's and Apple's push services, encrypted in transit but not end to end, so keep what you push to what the widget shows.

iOS delivers background pushes when it judges best and not at all after the person force-quits the app, so a pushed widget update can arrive late. Android delivers them at once.

## Development

```bash
composer test && composer lint && composer analyse
resources/android/gradlew -p resources/android compileHostCheckKotlin   # needs ANDROID_HOME with platform 36
```
