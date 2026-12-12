<?php

use FirstlightUI\Widgets\Build\AndroidWidgets;
use FirstlightUI\Widgets\Build\IosWidgetsExtension;
use FirstlightUI\Widgets\Widget;

function clinicWidgets(): array
{
    return Widget::all([
        'clinic.today' => ['title' => 'Clinic "Today"', 'description' => 'Your next appointment', 'sizes' => ['small', 'medium', 'lock']],
        'waiting-room' => ['title' => 'Waiting room', 'sizes' => ['medium']],
    ]);
}

it('adds the widget extension to NativePHP\'s Xcode project and takes it out again', function () {
    $original = (string) file_get_contents(dirname(__DIR__, 2).'/vendor/nativephp/mobile/resources/xcode/NativePHP.xcodeproj/project.pbxproj');

    $once = IosWidgetsExtension::pbxproj($original, 'com.example.app.widgets', null);

    expect(IosWidgetsExtension::pbxproj($once, 'com.example.app.widgets', null))->toBe($once)
        ->and(IosWidgetsExtension::strip($once))->toBe($original)
        ->and($once)->toContain('PRODUCT_BUNDLE_IDENTIFIER = com.example.app.widgets;')
        ->and($once)->toContain('FIRSTLIGHT_WIDGETS_EXTENSION')
        ->and(substr_count($once, '{'))->toBe(substr_count($once, '}'));
});

it('writes one WidgetKit widget per widget, with the families its sizes name', function () {
    $swift = IosWidgetsExtension::swift(clinicWidgets());

    expect(substr_count($swift, ': Widget {'))->toBe(2)
        ->and($swift)->toContain('FirstlightWidgetProvider(id: "clinic.today")')
        ->and($swift)->toContain('.configurationDisplayName("Clinic \"Today\"")')
        ->and($swift)->toContain('.supportedFamilies([.systemSmall, .systemMedium, .accessoryRectangular, .accessoryInline, .accessoryCircular])')
        ->and($swift)->toContain('.supportedFamilies([.systemMedium])');
});

it('declares a widget provider per widget, replacing its earlier block', function () {
    $original = (string) file_get_contents(dirname(__DIR__, 2).'/vendor/nativephp/mobile/resources/androidstudio/app/src/main/AndroidManifest.xml');

    $once = AndroidWidgets::manifest($original, clinicWidgets());

    expect(AndroidWidgets::manifest($once, clinicWidgets()))->toBe($once)
        ->and(AndroidWidgets::manifest($once, []))->toBe($original)
        ->and($once)->toContain('android:name="'.AndroidWidgets::SLOT_CLASS.'1"')
        ->and($once)->toContain('android:resource="@xml/firstlight_widget_info_1"')
        ->and($once)->toContain('android:value="waiting-room"')
        ->and($once)->toContain('android:label="Clinic &quot;Today&quot;"')
        ->and(simplexml_load_string($once))->not->toBeFalse();
});

it('starts a widget at the smallest size it offers', function () {
    [$today, $waiting] = clinicWidgets();

    expect(AndroidWidgets::providerInfo($today))->toContain('android:targetCellWidth="2"')
        ->and(AndroidWidgets::providerInfo($waiting))->toContain('android:targetCellWidth="4"')
        ->and(simplexml_load_string(AndroidWidgets::providerInfo($waiting)))->not->toBeFalse();
});

it('refuses widgets the platforms can\'t show', function (array $widgets) {
    expect(fn () => Widget::all($widgets))->toThrow(InvalidArgumentException::class);
})->with([
    'a sixth widget' => [array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f'], ['title' => 'x'])],
    'an unknown size' => [['a' => ['title' => 'x', 'sizes' => ['large']]]],
    'only the Lock Screen' => [['a' => ['title' => 'x', 'sizes' => ['lock']]]],
    'no title' => [['a' => ['sizes' => ['small']]]],
    'an id with capitals' => [['Today' => ['title' => 'x']]],
]);
