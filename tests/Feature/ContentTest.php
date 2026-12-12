<?php

use Carbon\CarbonImmutable;
use FirstlightUI\Widgets\WidgetContent;

it('survives the trip to the device and back', function () {
    $content = WidgetContent::make('Today')
        ->value('10:30 · Dr Lee')
        ->subtitle('2 waiting')
        ->row('Ana Ruiz', '10:30')
        ->row('Ben Cho')
        ->private('Appointment today', 'Unlock to see who')
        ->countdown(CarbonImmutable::createFromTimestamp(1_765_500_000))
        ->progress(0.25)
        ->icon('calendar')
        ->color('#0a84ff')
        ->link('/today')
        ->button('clinic.running-late', 'Running late')
        ->button('clinic.done', 'Done', unlock: true);

    $wire = json_decode(json_encode($content->toArray()), true);

    expect(WidgetContent::fromArray($wire)->toArray())->toBe($content->toArray())
        ->and($wire['ends_at'])->toBe(1_765_500_000)
        ->and($wire['color'])->toBe('#0A84FF')
        ->and($wire['private'])->toBeTrue()
        ->and($wire['rows'][1])->toBe(['label' => 'Ben Cho', 'detail' => null])
        ->and($wire['buttons'][1])->toBe(['id' => 'clinic.done', 'label' => 'Done', 'unlock' => true]);
});

it('leaves out what was not set, and is not private by default', function () {
    expect(WidgetContent::make('Today')->toArray())->toBe(['title' => 'Today', 'private' => false, 'rows' => [], 'buttons' => []]);
});

it('refuses content the widgets can\'t draw', function (Closure $make) {
    expect($make)->toThrow(InvalidArgumentException::class);
})->with([
    'an empty title' => [fn () => WidgetContent::make(' ')],
    'a fourth row' => [fn () => WidgetContent::make('a')->row('1')->row('2')->row('3')->row('4')],
    'a third button' => [fn () => WidgetContent::make('a')->button('a', 'A')->button('b', 'B')->button('c', 'C')],
    'progress over 1' => [fn () => WidgetContent::make('a')->progress(1.5)],
    'a web link' => [fn () => WidgetContent::make('a')->link('https://example.com')],
    'a protocol-relative link' => [fn () => WidgetContent::make('a')->link('//example.com')],
    'a short hex colour' => [fn () => WidgetContent::make('a')->color('#fff')],
]);
