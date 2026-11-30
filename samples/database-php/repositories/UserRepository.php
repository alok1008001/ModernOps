<?php

namespace Sample\Repositories;

class UserRepository
{
    public function getUsers(): string
    {
        return "SELECT * FROM users";
    }

    public function createUser(): string
    {
        return "INSERT INTO users (name) VALUES (?)";
    }

    public function updateUser(): string
    {
        return "UPDATE users SET name = ? WHERE id = ?";
    }

    public function deleteUser(): string
    {
        return "DELETE FROM users WHERE id = ?";
    }

    public function createTable(): string
    {
        return "CREATE TABLE users (id INT PRIMARY KEY)";
    }

    public function getMessage(): string
    {
        return "Welcome to ModernOps";
    }
}
