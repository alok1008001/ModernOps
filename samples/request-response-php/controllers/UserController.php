<?php

namespace Sample\Laravel\Controllers;

class UserController
{
    public function store($request)
    {
        $email = $request->input('email');

        $name = $request->input('name');

        $request->validate([
            'email' => 'required|email|max:255',
            'name' => ['required', 'string', 'max:100'],
            'phone' => 'nullable|string',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'User created',
            'data' => ['email' => $email],
        ], 201);
    }

    public function index($request)
    {
        $page = $request->query('page');

        return response()->json([
            'success' => true,
            'data' => [],
            'page' => $page,
        ]);
    }

    public function dashboard()
    {
        return view('dashboard', [
            'title' => 'Dashboard',
        ]);
    }

    public function logout()
    {
        return redirect('/login');
    }
}
