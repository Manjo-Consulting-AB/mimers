<?php

namespace Tests\Feature\Menu;

use App\Console\Menu\CommandRunner;
use Illuminate\Console\Command;
use Throwable;

/** Antecknar vad menyn skulle ha kört, utan att köra det. */
class CommandRecorder extends CommandRunner
{
    /** @var list<array{0: string, 1: array<string, mixed>}> */
    public array $calls = [];

    public int $exitCode = Command::SUCCESS;

    public ?Throwable $throws = null;

    public function run(Command $menu, string $command, array $arguments): int
    {
        $this->calls[] = [$command, $arguments];

        if ($this->throws !== null) {
            throw $this->throws;
        }

        return $this->exitCode;
    }
}
