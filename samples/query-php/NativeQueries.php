<?php

class NativeQueries
{
    public function getCustomers($pdo)
    {
        return $pdo->prepare(
            'SELECT * FROM customers WHERE id = ?'
        );
    }

    public function getInvoices($conn)
    {
        return mysqli_query(
            $conn,
            'SELECT * FROM invoices'
        );
    }

    public function updatePayments($mysqli)
    {
        return $mysqli->query(
            'UPDATE payments SET status = 1'
        );
    }

    public function dynamicQuery($pdo, $sql)
    {
        return $pdo->prepare($sql);
    }

    public function unrelatedMessage()
    {
        return 'SELECT * FROM ignored_table';
    }
}
