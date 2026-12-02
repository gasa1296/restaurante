<?php

namespace App\Contracts\Orders;

interface SellableInterface
{
    public function getId(): int;

    public function getName(): string;

    public function getSku(): string;

    public function getPrice(): float;

    public function getStation(): string;
}
