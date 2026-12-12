<?php

use FirstlightUI\Widgets\Console\RunWidgetActionCommand;
use FirstlightUI\Widgets\WidgetContent;
use FirstlightUI\Widgets\WidgetPress;
use Illuminate\Support\Facades\Artisan;

final class RunningLate
{
    public function __invoke(WidgetPress $press): WidgetContent
    {
        return WidgetContent::fromArray($press->content)->subtitle('Running 15 min late');
    }
}

final class MarkSeen
{
    public function __invoke(WidgetPress $press): void {}
}

beforeEach(fn () => config([
    'widgets.widgets' => ['clinic.today' => ['title' => 'Today']],
    'widgets.actions' => ['clinic.running-late' => RunningLate::class, 'clinic.seen' => MarkSeen::class],
]));

function pressWidget(string $action, array $content = ['title' => 'Today', 'value' => '10:30']): array
{
    $exit = Artisan::call('widgets:run', [
        '--widget' => 'clinic.today', '--action' => $action, '--id' => 'a1b2c3d4', '--at' => '1765500000000',
        '--content' => base64_encode(json_encode($content)),
    ]);
    $line = trim(Artisan::output());

    return [$exit, json_decode(substr($line, strlen(RunWidgetActionCommand::RESULT_PREFIX)), true)];
}

it('hands the action what the widget showed and returns the content it chose', function () {
    [$exit, $result] = pressWidget('clinic.running-late');

    expect($exit)->toBe(0)
        ->and($result['content']['value'])->toBe('10:30')
        ->and($result['content']['subtitle'])->toBe('Running 15 min late');
});

it('runs an action that returns nothing, leaving the widget as it is', function () {
    [$exit, $result] = pressWidget('clinic.seen');

    expect($exit)->toBe(0)->and($result)->toBe(['ran' => true, 'content' => null]);
});

it('reports an action that is not configured without running anything', function () {
    [$exit, $result] = pressWidget('clinic.closed');

    expect($exit)->toBe(1)->and($result['ran'])->toBeFalse();
});
