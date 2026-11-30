<?php

class LegacyController
{
    public function login()
    {
        $email = $_POST['email'];

        $password = $_POST['password'];

        $remember = $_COOKIE['remember'];

        $source = $_GET['source'];

        return response()->json([
            'success' => false,
            'message' => 'Invalid credentials',
        ], 401);
    }

    public function dynamicInput($request, $field)
    {
        return $request->input($field);
    }

    public function unrelated()
    {
        $collection = [];

        return count($collection);
    }
}
