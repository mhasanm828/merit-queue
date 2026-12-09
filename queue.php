<?php
// Public queue list as JSON (registration numbers masked).
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
$entries = load_requests();
// Serial order (oldest first); the page shows newest first if it wants.
$out = [];
foreach ($entries as $e) {
    $out[] = [
        'serial'     => (int)($e['serial'] ?? 0),
        'name'       => $e['name'] ?? '',
        'college'    => $e['college'] ?? '',
        'department' => $e['department'] ?? '',
        'reg_masked' => mask_reg($e['reg'] ?? ''),
        'status'     => $e['status'] ?? 'pending',
        'status_label' => status_label($e['status'] ?? 'pending'),
        'support'    => !empty($e['support']),
    ];
}
echo json_encode(['entries' => $out], JSON_UNESCAPED_UNICODE);
