<?php

declare(strict_types=1);

namespace FirstlightUI\Widgets;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * PHP side of the widgets native plugin.
 *
 * Calls that reach the device return null or false without a native build.
 */
final class Widgets
{
    /** @return list<Widget> */
    public function widgets(): array
    {
        return Widget::all((array) config('widgets.widgets', []));
    }

    public function widget(string $id): Widget
    {
        foreach ($this->widgets() as $widget) {
            if ($widget->id === $id) {
                return $widget;
            }
        }

        throw new InvalidArgumentException("No widget [{$id}] in config/widgets.php.");
    }

    /** Show this content in every copy of the widget on the Home Screen and Lock Screen. */
    public function set(string $id, WidgetContent $content): bool
    {
        $this->widget($id);

        return $this->request('Widgets.Set', ['id' => $id, 'content' => $content->toArray()]) !== null;
    }

    /** What the widget shows now; null before anything set it. */
    public function content(string $id): ?WidgetContent
    {
        $this->widget($id);
        $content = $this->request('Widgets.Get', ['id' => $id])['content'] ?? null;

        return is_array($content) && isset($content['title']) ? WidgetContent::fromArray($content) : null;
    }

    /** Runs a button's action and returns the content the widget should show next, if any. */
    public function run(WidgetPress $press): ?WidgetContent
    {
        // Read the map whole: action ids contain dots, which config() would treat as nesting.
        $class = ((array) config('widgets.actions', []))[$press->action] ?? null;

        if (! is_string($class) || ! class_exists($class)) {
            throw new InvalidArgumentException("No widget action [{$press->action}] in config/widgets.php.");
        }

        $result = app($class)($press);

        return $result instanceof WidgetContent ? $result : null;
    }

    /**
     * Runs the presses that happened while PHP could not start, oldest first, and shows what each
     * action returns. Returns how many ran.
     */
    public function runQueuedPresses(): int
    {
        $queued = $this->request('Widgets.TakeQueued')['presses'] ?? [];
        $ran = 0;

        foreach (is_array($queued) ? $queued : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['id'] ?? null) || ! is_string($entry['widget'] ?? null)
                || ! is_string($entry['action'] ?? null) || ! is_numeric($entry['at'] ?? null)) {
                Log::warning('widgets dropped a malformed queued press.', ['entry' => $entry]);

                continue;
            }

            try {
                $next = $this->run(new WidgetPress(
                    $entry['id'],
                    $entry['widget'],
                    $entry['action'],
                    CarbonImmutable::createFromTimestampMs((int) $entry['at']),
                    is_array($entry['content'] ?? null) ? $entry['content'] : [],
                    true,
                ));

                if ($next !== null) {
                    $this->set($entry['widget'], $next);
                }

                $ran++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $ran;
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<mixed>|null
     */
    private function request(string $method, array $parameters = []): ?array
    {
        if (! function_exists('nativephp_call')) {
            return null;
        }

        $response = nativephp_call($method, json_encode((object) $parameters, JSON_THROW_ON_ERROR));
        $decoded = $response === null ? null : json_decode($response, true);

        if (is_array($decoded) && ($decoded['status'] ?? null) === 'error') {
            Log::warning("{$method} failed: ".($decoded['message'] ?? 'unknown error'));

            return null;
        }

        return is_array($decoded) ? (is_array($decoded['data'] ?? null) ? $decoded['data'] : $decoded) : null;
    }
}
