<?php

namespace App\Controllers;

class ApplicationController
{
    public function index(): array
    {
        return [];
    }

    public function show(int $id): array
    {
        return ['id' => $id];
    }

    public function create(): bool
    {
        return true;
    }
}
