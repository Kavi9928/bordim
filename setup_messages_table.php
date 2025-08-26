<?php
require_once 'config/database.php';

echo "<h2>Setting up Messages Table</h2>";

try {
    $database = new Database();
    $db = $database->getConnection();
    
    if (!$db) {
        throw new Exception("Database connection failed");
    }
    
    echo "<p>✓ Database connection successful</p>";
    
    // Read the SQL file
    $sql_file = 'create_messages_table.sql';
    if (!file_exists($sql_file)) {
        throw new Exception("SQL file not found: $sql_file");
    }
    
    $sql_content = file_get_contents($sql_file);
    
    // Split SQL into individual statements
    $statements = array_filter(array_map('trim', explode(';', $sql_content)));
    
    $success_count = 0;
    $error_count = 0;
    
    foreach ($statements as $statement) {
        if (empty($statement) || strpos($statement, '--') === 0 || strpos($statement, '/*') === 0) {
            continue; // Skip comments and empty lines
        }
        
        try {
            $db->exec($statement);
            $success_count++;
            echo "<p>✓ Executed: " . substr($statement, 0, 50) . "...</p>";
        } catch (PDOException $e) {
            $error_count++;
            echo "<p style='color: red;'>✗ Error: " . $e->getMessage() . "</p>";
        }
    }
    
    echo "<h3>Setup Complete!</h3>";
    echo "<p>Successfully executed: $success_count statements</p>";
    if ($error_count > 0) {
        echo "<p style='color: orange;'>Errors: $error_count statements</p>";
    }
    
    // Test the table
    try {
        $stmt = $db->query("SELECT COUNT(*) FROM messages");
        $count = $stmt->fetchColumn();
        echo "<p>✓ Messages table is ready. Current message count: $count</p>";
    } catch (PDOException $e) {
        echo "<p style='color: red;'>✗ Error testing messages table: " . $e->getMessage() . "</p>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>✗ Setup failed: " . $e->getMessage() . "</p>";
}

echo "<br><p><a href='user/dashboard.php'>Go to Dashboard</a> | <a href='properties.php'>View Properties</a></p>";
?> 