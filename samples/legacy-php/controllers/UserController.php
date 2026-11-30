<?php

namespace Legacy\Controllers;

class UserController
{
    public function login(string $email, string $password)
    {
        return false;
    }

    public function logout()
    {
        return true;
    }
}
