<?php

class RawSqlQueries
{
    public function getUsers()
    {
        return "SELECT u.id, p.title
                FROM users u
                INNER JOIN posts p
                ON u.id = p.user_id";
    }

    public function getOrders()
    {
        return "SELECT *
                FROM orders o
                LEFT JOIN customers c
                ON o.customer_id = c.id";
    }

    public function getPayments()
    {
        return "SELECT *
                FROM invoices i
                RIGHT JOIN payments p
                ON i.id = p.invoice_id";
    }

    public function getCombinations()
    {
        return "SELECT *
                FROM products
                CROSS JOIN categories";
    }

    public function getInventory()
    {
        return "SELECT *
                FROM products p
                FULL OUTER JOIN inventory i
                ON p.id = i.product_id";
    }
}
