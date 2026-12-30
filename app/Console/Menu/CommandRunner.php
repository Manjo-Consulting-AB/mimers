<?php

namespace App\Console\Menu;

use Illuminate\Console\Command;

/**
 * Kör ett kommando åt menyn, i samma process och med samma terminal, se
 * [[ADR-0142 Menyn i terminalen]] § 2.
 *
 * Det är den enda vägen från menyn till något som ändrar data.
 */
class CommandRunner
{
    /**
     * @param  array<string, mixed>  $arguments
     *
     * @psalm-cli-only
     */
    public function run(Command $menu, string $command, array $arguments): int
    {
        return $menu->call($command, $arguments);
    }
}
