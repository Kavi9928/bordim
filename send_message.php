<?php
session_start();
require_once 'config/database.php';
require_once 'includes/notification_helper.php';

$database = new Database();
$db = $database->getConnection();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: user/login.php');
    exit();
}

// Get property ID and landlord ID from URL
$property_id = $_GET['property_id'] ?? null;
$landlord_id = $_GET['landlord_id'] ?? null;

if (!$property_id || !$landlord_id) {
    header('Location: properties.php');
    exit();
}

// Fetch property details
$property = null;
try {
    $stmt = $db->prepare("SELECT * FROM properties WHERE id = :id AND is_approved = 1 AND is_available = 1");
    $stmt->bindParam(':id', $property_id);
    $stmt->execute();
    $property = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $property = null;
}

if (!$property) {
    header('Location: properties.php');
    exit();
}

// Fetch landlord details
$landlord = null;
try {
    $stmt = $db->prepare("SELECT id, full_name, email FROM users WHERE id = :id");
    $stmt->bindParam(':id', $landlord_id);
    $stmt->execute();
    $landlord = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $landlord = null;
}

if (!$landlord) {
    header('Location: properties.php');
    exit();
}

$message_sent = false;
$error_message = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject = trim($_POST['subject'] ?? '');
    $message_text = trim($_POST['message'] ?? '');
    
    if (empty($subject)) {
        $error_message = 'Subject is required.';
    } elseif (empty($message_text)) {
        $error_message = 'Message is required.';
    } else {
        try {
            $db->beginTransaction();
            
            // Insert message into database
            $stmt = $db->prepare("
                INSERT INTO messages (sender_id, receiver_id, property_id, subject, message) 
                VALUES (:sender_id, :receiver_id, :property_id, :subject, :message)
            ");
            $stmt->bindParam(':sender_id', $_SESSION['user_id']);
            $stmt->bindParam(':receiver_id', $landlord_id);
            $stmt->bindParam(':property_id', $property_id);
            $stmt->bindParam(':subject', $subject);
            $stmt->bindParam(':message', $message_text);
            $stmt->execute();
            
            // Get tenant name for notification
            $tenant_stmt = $db->prepare("SELECT full_name FROM users WHERE id = :user_id");
            $tenant_stmt->bindParam(':user_id', $_SESSION['user_id']);
            $tenant_stmt->execute();
            $tenant_name = $tenant_stmt->fetchColumn();
            
            // Send notification to landlord
            notifyNewMessageReceived($landlord_id, $property_id, $property['title'], $tenant_name, $subject);
            
            $db->commit();
            $message_sent = true;
        } catch (PDOException $e) {
            $db->rollBack();
            $error_message = 'Failed to send message. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Send Message - Bordim</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Top Header Bar -->
    <div class="top-header-bar d-flex justify-content-between align-items-center px-4">
        <div class="d-flex align-items-center">
            <a class="navbar-brand me-3" href="index.php">
                Bordima.lk
            </a>
        </div>
        <div class="d-flex align-items-center">
            <a class="btn btn-outline-primary me-2" href="properties.php">Back to Properties</a>
            <a class="btn btn-danger" href="user/logout.php">Logout</a>
        </div>
    </div>

    <div class="container my-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <?php if ($message_sent): ?>
                    <div class="card">
                        <div class="card-body text-center">
                            <i class="fas fa-check-circle text-success fa-3x mb-3"></i>
                            <h3 class="text-success">Message Sent Successfully!</h3>
                            <p class="text-muted">Your message has been sent to the property owner.</p>
                            <div class="mt-4">
                                <a href="property_details.php?id=<?= $property_id ?>" class="btn btn-primary me-2">Back to Property</a>
                                <a href="properties.php" class="btn btn-outline-primary">View More Properties</a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card">
                        <div class="card-header">
                            <h4 class="mb-0">Send Message to Property Owner</h4>
                        </div>
                        <div class="card-body">
                            <!-- Property Info -->
                            <div class="row mb-4">
                                <div class="col-md-4">
                                    <?php if (!empty($property['image_path'])): ?>
                                        <img src="<?= htmlspecialchars($property['image_path']) ?>" class="img-fluid rounded" alt="Property" onerror="this.src='assets/images/no-image.jpg'">
                                    <?php else: ?>
                                        <img src="assets/images/no-image.jpg" class="img-fluid rounded" alt="No Image">
                                    <?php endif; ?>
                                </div>
                                <div class="col-md-8">
                                    <h5><?= htmlspecialchars($property['title']) ?></h5>
                                    <p class="text-muted mb-2">
                                        <i class="fas fa-map-marker-alt me-2"></i>
                                        <?= htmlspecialchars($property['location']) ?>, <?= htmlspecialchars($property['city']) ?>
                                    </p>
                                    <p class="mb-2">
                                        <strong>Price:</strong> Rs. <?= number_format($property['price']) ?> per <?= htmlspecialchars($property['price_type']) ?>
                                    </p>
                                    <p class="mb-0">
                                        <strong>Owner:</strong> <?= htmlspecialchars($landlord['full_name']) ?>
                                    </p>
                                </div>
                            </div>

                            <?php if ($error_message): ?>
                                <div class="alert alert-danger"><?= htmlspecialchars($error_message) ?></div>
                            <?php endif; ?>

                            <form method="POST">
                                <div class="mb-3">
                                    <label for="subject" class="form-label">Subject *</label>
                                    <input type="text" class="form-control" id="subject" name="subject" 
                                           value="<?= htmlspecialchars($_POST['subject'] ?? '') ?>" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="message" class="form-label">Message *</label>
                                    <textarea class="form-control" id="message" name="message" rows="6" 
                                              placeholder="Write your message here..." required><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
                                </div>
                                
                                <div class="d-flex justify-content-between">
                                    <a href="property_details.php?id=<?= $property_id ?>" class="btn btn-outline-secondary">
                                        <i class="fas fa-arrow-left me-2"></i>Back to Property
                                    </a>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-paper-plane me-2"></i>Send Message
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html> 