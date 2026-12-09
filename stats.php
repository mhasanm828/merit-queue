<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
$stats = count_stats(load_requests());
echo json_encode($stats, JSON_UNESCAPED_UNICODE);
