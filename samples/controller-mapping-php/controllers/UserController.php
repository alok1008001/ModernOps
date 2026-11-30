<?php

namespace App\Http\Controllers;

class UserController
{
    public function index(): array
    {
        return [];
    }

    public function show(int $id): array
    {
        return ['id' => $id];
    }

    public function store(array $data): bool
    {
        return true;
    }

    private function internal(): void
    {
    }
}
