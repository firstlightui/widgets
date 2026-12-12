<?php

declare(strict_types=1);

namespace FirstlightUI\Widgets\Console;

use Carbon\CarbonImmutable;
use FirstlightUI\Widgets\WidgetPress;
use FirstlightUI\Widgets\Widgets;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Runs one widget button press. The native side calls it through NativePHP's in-app runtime,
 * which it boots in the background when the app is closed, and shows the content the result line
 * carries.
 *
 * @internal
 */
final class RunWidgetActionCommand extends Command
{
    /** Starts the line the native side reads. */
    public const string RESULT_PREFIX = 'widgets-result:';

    // Options only: NativePHP's Runtime::artisan passes positional arguments by number.
    protected $signature = 'widgets:run {--widget=} {--action=} {--id=} {--at=} {--content=}';

    protected $description = 'Run a widget button press.';

    protected $hidden = true;

    public function handle(Widgets $widgets): int
    {
        $widget = (string) $this->option('widget');
        $action = (string) $this->option('action');
        $id = (string) $this->option('id');
        $at = (string) $this->option('at');
        $content = json_decode(base64_decode((string) $this->option('content'), true) ?: 'null', true);

        if (preg_match('/^[a-z0-9.-]{1,64}$/', $widget) !== 1 || preg_match('/^[a-z0-9.-]{1,64}$/', $action) !== 1
            || preg_match('/^[A-Fa-f0-9-]{1,64}$/', $id) !== 1 || preg_match('/^\d{1,15}$/', $at) !== 1) {
            return $this->result(['ran' => false, 'error' => 'invalid press']);
        }

        try {
            $next = $widgets->run(new WidgetPress(
                $id, $widget, $action, CarbonImmutable::createFromTimestampMs((int) $at), is_array($content) ? $content : [], false,
            ));
        } catch (Throwable $e) {
            report($e);

            return $this->result(['ran' => false, 'error' => 'the action failed']);
        }

        return $this->result(['ran' => true, 'content' => $next?->toArray()]);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function result(array $result): int
    {
        // Quiet verbosity, so it prints even while NativePHP's queue worker has set the process quiet.
        $this->output->writeln(
            self::RESULT_PREFIX.json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            OutputInterface::VERBOSITY_QUIET,
        );

        return $result['ran'] === true ? self::SUCCESS : self::FAILURE;
    }
}
