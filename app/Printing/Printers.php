<?php

namespace App\Printing;

interface Printers
{
    /**
     * The printers Windows knows. Empty when they can't be listed.
     *
     * @return list<array{name: string, label: string}>
     */
    public function all(): array;

    /**
     * Prints a self-contained page. False when Windows would not take the job.
     */
    public function print(string $printer, string $html): bool;
}
