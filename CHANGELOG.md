# Changelog

## 1.0.0 - 2026-12-12

- First stable release, with the same code as 1.0.0-beta2. It now runs on a physical iPhone and Android phone in signed TestFlight and Google Play builds.

## 1.0.0-beta2 - 2026-12-12

- `WidgetPush::message()` builds a Firebase Cloud Messaging data message that sets a widget's content from a server. An FCM push plugin such as nativephp/mobile-firebase dispatches it in the app's PHP, in the background when the app is closed.
- Android 12 and later: widgets take their background, text and button colours from the wallpaper (Material You) and use the launcher's corner radius. `color()` still tints the title, progress and buttons.
- Android: the large value shrinks to fit a small widget instead of being cut off.

## 1.0.0-beta1 - 2026-12-12

- Home Screen and Lock Screen widgets on iOS and home-screen widgets on Android, defined in `config/widgets.php` with small, medium and Lock Screen sizes, up to five.
- `Widgets::set()` and `content()` fill and read a widget: title, value, subtitle, up to three rows, progress, a countdown the system keeps running, an icon, a colour and a link.
- `private()` shows locked text in place of the details wherever iOS hides sensitive widget content.
- Up to two buttons per widget run an invokable PHP class, starting the app's PHP in the background when the app is closed, and queue for the next launch when PHP can't start.
- iOS: a WidgetKit extension target added to NativePHP's Xcode project at build time, sharing content with the app through an App Group.
- Android: an app widget provider declared per widget at build time, drawn from one shared layout.
