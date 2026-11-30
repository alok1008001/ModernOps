<?php

function formatDate(string $date): string
{
    return date('Y-m-d', strtotime($date));
}

function calculateTotal(array $items): float
{
    return array_sum($items);
}
