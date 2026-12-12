<?php

namespace App\Contracts\Printing;

use Illuminate\Http\Response;

interface PrintDriverInterface
{
    public function getMethodKey(): string;

    /**
     * Render formatted lines into an HTTP printable response.
     *
     * @param  array<int, string>  $lines
     */
    public function render(string $title, string $filename, array $lines): Response;
}
