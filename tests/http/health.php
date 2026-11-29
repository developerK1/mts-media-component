<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

$pdo->query('SELECT 1')->fetchColumn();
header('Content-Type: text/plain; charset=utf-8');
echo "ok\n";
