<?php
require_once 'config/database.php';

$database = new Database();
$db = $database->getConnection();

echo "Properties by type and listing_type:\n";
$stmt = $db->query('SELECT type, listing_type, COUNT(*) as count FROM properties GROUP BY type, listing_type');
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $row['type'] . ' - ' . $row['listing_type'] . ': ' . $row['count'] . "\n";
}

echo "\nAll properties with type=house:\n";
$stmt = $db->query('SELECT id, title, type, listing_type FROM properties WHERE type = "house"');
while($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "ID: " . $row['id'] . " - " . $row['title'] . " - Type: " . $row['type'] . " - Listing: " . $row['listing_type'] . "\n";
}
?> 