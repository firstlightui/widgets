<?php

declare(strict_types=1);

namespace FirstlightUI\Widgets\Console;

use FirstlightUI\Widgets\Build\AndroidWidgets;
use FirstlightUI\Widgets\Build\IosWidgetsExtension;
use FirstlightUI\Widgets\Widget;
use Native\Mobile\Plugins\Commands\NativePluginHookCommand;
use Native\Mobile\Support\PlistDocument;
use RuntimeException;

/**
 * The post_compile hook. iOS draws widgets in a WidgetKit extension with one widget per entry,
 * and Android needs an app widget provider declared per widget, so both are written from
 * config('widgets.widgets') on every build. The native projects persist between builds, so each
 * run replaces its own earlier output.
 */
final class CompileWidgetsCommand extends NativePluginHookCommand
{
    protected $signature = 'nativephp:widgets:compile';

    protected $description = 'Add the widget extension and providers to the native project.';

    /** Compiled into both the app and the extension: the store and the button intents. */
    private const string SHARED_SOURCE = 'WidgetsShared.swift';

    /** Android resources the shared layout needs, copied into the app's res folder. */
    private const array ANDROID_RESOURCES = ['layout', 'drawable', 'drawable-v31', 'values', 'values-night', 'values-v31', 'values-night-v31'];

    public function handle(): int
    {
        $widgets = Widget::all((array) config('widgets.widgets', []));

        if ($this->isIos()) {
            $this->writeIos($widgets);
            $this->components->twoColumnDetail('<fg=blue>Widgets</>', count($widgets).' iOS widgets');
        } elseif ($this->isAndroid()) {
            $this->writeAndroid($widgets);
            $this->components->twoColumnDetail('<fg=blue>Widgets</>', count($widgets).' Android widgets');
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<Widget>  $widgets
     */
    private function writeIos(array $widgets): void
    {
        $build = $this->buildPath();
        $appId = $this->appId() !== '' ? $this->appId() : (string) config('nativephp.app_id');

        if ($appId === '') {
            throw new RuntimeException('widgets needs nativephp.app_id to name the iOS widget extension.');
        }

        $ios = (array) config('widgets.ios', []);
        $suffix = is_string($ios['extension_suffix'] ?? null) && $ios['extension_suffix'] !== '' ? $ios['extension_suffix'] : 'widgets';
        $profile = is_string($ios['provisioning_profile'] ?? null) ? $ios['provisioning_profile'] : null;
        $group = IosWidgetsExtension::appGroup($appId, is_string($ios['app_group'] ?? null) ? $ios['app_group'] : null);

        $sources = $build.'/'.IosWidgetsExtension::SOURCE_DIR;
        $pbxproj = $build.'/NativePHP.xcodeproj/project.pbxproj';
        $this->delete($sources);

        // A widget bundle needs at least one widget, so with no widgets there is no extension.
        if ($widgets === []) {
            file_put_contents($pbxproj, IosWidgetsExtension::strip($this->read($pbxproj)));

            return;
        }

        $this->ensureDirectory($sources);

        foreach ([...glob($this->pluginPath().'/resources/ios/Extension/*.swift') ?: [], $this->pluginPath().'/resources/ios/Sources/'.self::SHARED_SOURCE] as $file) {
            copy($file, $sources.'/'.basename($file));
        }

        file_put_contents($sources.'/'.IosWidgetsExtension::GENERATED_SOURCE, IosWidgetsExtension::swift($widgets));

        $plist = PlistDocument::fromXml('<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">'."\n"
            .'<plist version="1.0">'."\n<dict>\n</dict>\n</plist>\n");

        foreach (IosWidgetsExtension::infoPlist((string) config('app.name'), $group) as $key => $value) {
            $plist->set($key, $value);
        }

        file_put_contents($build.'/'.IosWidgetsExtension::INFO_PLIST, $plist->toXml());
        file_put_contents($build.'/'.IosWidgetsExtension::ENTITLEMENTS, IosWidgetsExtension::entitlements($group));

        $entitlements = $build.'/NativePHP/NativePHP.entitlements';
        $current = is_file($entitlements) ? $this->read($entitlements) : IosWidgetsExtension::entitlements($group);
        file_put_contents($entitlements, IosWidgetsExtension::appEntitlements($current, $group));

        // The device and simulator targets read separate plists. The app finds widget content here.
        foreach (['/NativePHP/Info.plist', '/NativePHP-simulator-Info.plist'] as $relative) {
            if (is_file($build.$relative)) {
                $appPlist = PlistDocument::fromXml($this->read($build.$relative));
                $appPlist->set(IosWidgetsExtension::APP_GROUP_KEY, $group);
                file_put_contents($build.$relative, $appPlist->toXml());
            }
        }

        file_put_contents($pbxproj, IosWidgetsExtension::pbxproj(
            $this->read($pbxproj),
            IosWidgetsExtension::bundleId($appId, $suffix),
            $profile,
        ));
    }

    /**
     * @param  list<Widget>  $widgets
     */
    private function writeAndroid(array $widgets): void
    {
        $res = $this->buildPath().'/app/src/main/res';

        foreach (self::ANDROID_RESOURCES as $folder) {
            $this->ensureDirectory($res.'/'.$folder);

            foreach (glob($this->pluginPath().'/resources/android/res/'.$folder.'/firstlight_widget*.xml') ?: [] as $file) {
                copy($file, $res.'/'.$folder.'/'.basename($file));
            }
        }

        $this->ensureDirectory($res.'/xml');

        foreach (glob($res.'/xml/'.AndroidWidgets::INFO_PREFIX.'*.xml') ?: [] as $stale) {
            unlink($stale);
        }

        foreach ($widgets as $slot => $widget) {
            file_put_contents($res.'/xml/'.AndroidWidgets::INFO_PREFIX.$slot.'.xml', AndroidWidgets::providerInfo($widget));
        }

        $manifest = $this->buildPath().'/app/src/main/AndroidManifest.xml';
        file_put_contents($manifest, AndroidWidgets::manifest($this->read($manifest), $widgets));
    }

    private function read(string $path): string
    {
        $contents = is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            throw new RuntimeException("widgets could not read {$path}.");
        }

        return $contents;
    }
}
