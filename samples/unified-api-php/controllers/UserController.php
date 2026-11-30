<?php

namespace Sample\Controllers;

class UserController
{
    public function index($request)
    {
        $page = $request->query('page');

        return response()->json([
            'success' => true,
            'users' => [],
        ]);
    }

    public function store($request)
    {
        $email = $request->input('email');

        $request->validate([
            'email' => 'required|email',
            'name' => 'required|string',
        ]);

        return response()->json([
            'success' => true,
            'id' => 1,
        ], 201);
    }

    public function show(int $id)
    {
        return response()->json([
            'id' => $id,
        ]);
    }

    public function update(int $id, $request)
    {
        $name = $request->input('name');

        return response()->json([
            'success' => true,
        ]);
    }

    public function destroy(int $id)
    {
        return response()->json([
            'success' => true,
        ]);
    }
}
