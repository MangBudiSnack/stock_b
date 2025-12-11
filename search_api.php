<?php
include 'db.php';
header('Content-Type: application/json');

$q = isset($_GET['q']) ? trim($conn->real_escape_string($_GET['q'])) : '';

if (strlen($q) < 2) {
    echo json_encode([]);
    exit;
}

$query = "SELECT DISTINCT type_kain, no_roll FROM data 
          WHERE (type_kain LIKE '%$q%' OR no_roll LIKE '%$q%') 
          LIMIT 10";
$result = $conn->query($query);
$suggestions = [];

while ($row = $result->fetch_assoc()) {
    $suggestions[] = [
        'type_kain' => $row['type_kain'],
        'no_roll' => $row['no_roll'],
        'display' => htmlspecialchars($row['type_kain']) . ' - ' . htmlspecialchars($row['no_roll'])
    ];
}

echo json_encode($suggestions);
?>