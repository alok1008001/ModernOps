<?php

use Illuminate\Support\Facades\DB;

class LaravelQueries
{
    public function getUsers()
    {
        return DB::table('users')->where('active', 1)->get();
    }

    public function createProduct()
    {
        return DB::table('products')->insert([
            'name' => 'Sample Product'
        ]);
    }

    public function getOrders()
    {
        return DB::select('SELECT * FROM orders');
    }
}
