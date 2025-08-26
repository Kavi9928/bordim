<?php
session_start();
require_once '../config/database.php';

// Redirect to login if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_type = $_SESSION['user_type'];

// Only landlords can delete properties
if ($user_type !== 'landlord') {
    header("Location: dashboard.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$message = '';
$error = '';
$property = null;

// Get property ID from URL
$property_id = $_GET['id'] ?? null;

if (!$property_id) {
    header("Location: my_properties.php");
    exit();
}

// Fetch property details to confirm ownership
try {
    $stmt = $db->prepare("SELECT * FROM properties WHERE id = :property_id AND landlord_id = :landlord_id");
    $stmt->bindParam(':property_id', $property_id);
    $stmt->bindParam(':landlord_id', $user_id);
    $stmt->execute();
    $property = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$property) {
        header("Location: my_properties.php");
        exit();
    }
} catch (PDOException $e) {
    $error = "Error fetching property: " . $e->getMessage();
}

// Handle deletion confirmation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_delete'])) {
    try {
        $db->beginTransaction();

        // Delete existing image file if exists
        if (!empty($property['image_path'])) {
            $file_path = "../" . $property['image_path'];
            if (file_exists($file_path)) {
                unlink($file_path);
            }
        }

        // Delete the property directory if it exists
        $property_dir = "../uploads/properties/" . $property_id . "/";
        if (is_dir($property_dir)) {
            rmdir($property_dir);
        }

        // Delete related records (bookings, reviews, etc.)
        // Delete bookings (if any)
        $delete_bookings_stmt = $db->prepare("DELETE FROM bookings WHERE property_id = :property_id");
        $delete_bookings_stmt->bindParam(':property_id', $property_id);
        $delete_bookings_stmt->execute();

        // Delete reviews (if any)
        $delete_reviews_stmt = $db->prepare("DELETE FROM reviews WHERE property_id = :property_id");
        $delete_reviews_stmt->bindParam(':property_id', $property_id);
        $delete_reviews_stmt->execute();

        // Delete inquiries (if any)
        $delete_inquiries_stmt = $db->prepare("DELETE FROM inquiries WHERE property_id = :property_id");
        $delete_inquiries_stmt->bindParam(':property_id', $property_id);
        $delete_inquiries_stmt->execute();

        // Finally, delete the property
        $delete_property_stmt = $db->prepare("DELETE FROM properties WHERE id = :property_id AND landlord_id = :landlord_id");
        $delete_property_stmt->bindParam(':property_id', $property_id);
        $delete_property_stmt->bindParam(':landlord_id', $user_id);
        $delete_property_stmt->execute();

        $db->commit();
        
        // Redirect to my properties with success message
        header("Location: my_properties.php?deleted=1");
        exit();

    } catch (PDOException $e) {
        $db->rollBack();
        $error = "Database error: " . $e->getMessage();
    } catch (Exception $e) {
        $db->rollBack();
        $error = "Error: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delete Property - Bordim</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Top Header Bar -->
    <div class="top-header-bar d-flex justify-content-between align-items-center px-4">
        <div class="d-flex align-items-center">
            <a class="navbar-brand me-3" href="../index.php" style="display: flex; align-items: center;">
                <img src="../assets/images/logo.png" alt="Bordima.lk" height="80" style="display: block; max-width: 100%;">
            </a>
        </div>
        <div class="d-flex align-items-center">
            <a class="btn btn-info me-2" href="add_property.php">Add your place <i class="fas fa-plus"></i></a>
            <a class="btn btn-danger me-2" href="logout.php">Logout <i class="fas fa-sign-out-alt"></i></a>
        </div>
    </div>

    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-light bg-light sticky-top">
        <div class="container">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse justify-content-center" id="navbarNav">
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a class="nav-link" href="../index.php">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../properties.php">Properties</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../about.php">About</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../contact.php">Contact</a>
                    </li>
                </ul>
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="add_property.php">Add Property</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="my_properties.php">My Properties</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container my-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <!-- Breadcrumb -->
                <nav aria-label="breadcrumb" class="mb-4">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="../index.php">Home</a></li>
                        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="my_properties.php">My Properties</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Delete Property</li>
                    </ol>
                </nav>

                <div class="card border-danger shadow-sm">
                    <div class="card-header bg-danger text-white">
                        <h4 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i> Delete Property</h4>
                    </div>
                    <div class="card-body p-4">
                        <?php if ($error): ?>
                            <div class="alert alert-danger" role="alert">
                                <i class="fas fa-exclamation-circle me-2"></i>
                                <?php echo $error; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($property): ?>
                            <div class="alert alert-warning border-0" role="alert" style="background-color: #fff3cd; border-left: 4px solid #ffc107 !important;">
                                <h5 class="alert-heading text-warning"><i class="fas fa-exclamation-triangle me-2"></i>Warning</h5>
                                <p class="mb-0">This action cannot be undone. All associated data including images, bookings, and reviews will be permanently deleted.</p>
                            </div>

                            <div class="card mb-4 border-0 shadow-sm">
                                <div class="card-body">
                                    <h5 class="card-title text-primary mb-3"><?php echo htmlspecialchars($property['title']); ?></h5>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p class="mb-2"><i class="fas fa-map-marker-alt text-muted me-2"></i><strong>Location:</strong> <?php echo htmlspecialchars($property['location']); ?>, <?php echo htmlspecialchars($property['city']); ?></p>
                                            <p class="mb-2"><i class="fas fa-tag text-muted me-2"></i><strong>Price:</strong> Rs. <?php echo number_format($property['price']); ?> / <?php echo htmlspecialchars($property['price_type']); ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <p class="mb-2"><i class="fas fa-home text-muted me-2"></i><strong>Type:</strong> <?php echo ucfirst(str_replace('_', ' ', $property['type'])); ?></p>
                                            <p class="mb-2"><i class="fas fa-calendar text-muted me-2"></i><strong>Created:</strong> <?php echo date('F j, Y', strtotime($property['created_at'])); ?></p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex gap-3 justify-content-center">
                                <form method="POST" class="d-inline">
                                    <button type="submit" name="confirm_delete" class="btn btn-danger btn-lg px-4" onclick="return confirm('Are you absolutely sure? This action cannot be undone.')">
                                        <i class="fas fa-trash me-2"></i> Yes, Delete Property
                                    </button>
                                </form>
                                <a href="my_properties.php" class="btn btn-success btn-lg px-4">
                                    <i class="fas fa-times me-2"></i> Cancel
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modern Footer -->
    <footer class="custom-footer mt-5">
        <div class="container py-5">
            <div class="row align-items-start">
                <!-- Contact Details -->
                <div class="col-md-3 mb-4 mb-md-0">
                    <h5 class="footer-title mb-3">CONTACT DETAILS</h5>
                    <ul class="list-unstyled">
                        <li class="mb-2"><i class="fas fa-phone-alt me-2"></i> (077) 741 5841</li>
                        <li><i class="fas fa-envelope me-2"></i> contact@bodima.lk</li>
                    </ul>
                </div>
                <!-- Quick Actions -->
                <div class="col-md-3 mb-4 mb-md-0">
                    <h5 class="footer-title mb-3">QUICK ACTIONS</h5>
                    <ul class="list-unstyled">
                        <li class="mb-2"><i class="fas fa-user me-2"></i> Create Account</li>
                        <li class="mb-2"><i class="fas fa-ad me-2"></i> Post a Free Ad</li>
                        <li><i class="fas fa-th-list me-2"></i> View all Ads</li>
                    </ul>
                </div>
                <!-- Social Media -->
                <div class="col-md-3 mb-4 mb-md-0">
                    <h5 class="footer-title mb-3">CONNECT SOCIAL MEDIA</h5>
                    <ul class="list-unstyled">
                        <li class="mb-2"><i class="fab fa-facebook-f me-2"></i> Facebook</li>
                        <li class="mb-2"><i class="fab fa-instagram me-2"></i> Instagram</li>
                        <li class="mb-2"><i class="fab fa-tiktok me-2"></i> Tik Tok</li>
                        <li><i class="fab fa-linkedin-in me-2"></i> LinkedIn</li>
                    </ul>
                </div>
                <!-- Newsletter -->
                <div class="col-md-3">
                    <h5 class="footer-title mb-3">SUBSCRIBE NEWSLETTERS</h5>
                    <p class="mb-3">Subscribe now for hand-picked propeties straight to your inbox</p>
                    <form class="footer-newsletter">
                        <div class="mb-2">
                            <input type="email" class="form-control" placeholder="Email" required>
                        </div>
                        <button type="submit" class="btn btn-footer w-100"><i class="fas fa-envelope me-2"></i>Subscribe</button>
                    </form>
                </div>
            </div>
        </div>
    </footer>
    <!-- End Footer -->

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html> 