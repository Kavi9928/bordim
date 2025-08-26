<?php
session_start();
require_once 'config/database.php';

$database = new Database();
$db = $database->getConnection();

// Get property ID from URL
$property_id = $_GET['id'] ?? null;

if (!$property_id) {
    header('Location: properties.php');
    exit();
}

// Fetch property details with owner information
$property = null;
try {
    $stmt = $db->prepare("
        SELECT p.*, u.full_name as owner_name, u.phone as contact_phone, u.email as contact_email 
        FROM properties p 
        LEFT JOIN users u ON p.landlord_id = u.id 
        WHERE p.id = :id AND p.is_approved = 1 AND p.is_available = 1
    ");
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

// Fetch similar properties (same type or location)
$similar_properties = [];
try {
    $stmt = $db->prepare("SELECT * FROM properties WHERE (type = :type OR city = :city) AND id != :id AND is_approved = 1 AND is_available = 1 ORDER BY created_at DESC LIMIT 4");
    $stmt->bindParam(':type', $property['type']);
    $stmt->bindParam(':city', $property['city']);
    $stmt->bindParam(':id', $property_id);
    $stmt->execute();
    $similar_properties = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $similar_properties = [];
}

// Fetch reviews for this property
$reviews = [];
try {
    $stmt = $db->prepare("SELECT r.*, u.full_name FROM reviews r JOIN users u ON r.user_id = u.id WHERE r.property_id = :property_id ORDER BY r.created_at DESC");
    $stmt->bindParam(':property_id', $property_id);
    $stmt->execute();
    $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $reviews = [];
}

// Handle review form submission
$review_error = '';
if (isset($_SESSION['user_id']) && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    $rating = intval($_POST['rating'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');
    $user_id = $_SESSION['user_id'];
    if ($rating < 1 || $rating > 5 || empty($comment)) {
        $review_error = 'Please provide a rating (1-5) and a comment.';
    } else {
        try {
            $stmt = $db->prepare("INSERT INTO reviews (property_id, user_id, rating, comment, created_at) VALUES (:property_id, :user_id, :rating, :comment, NOW())");
            $stmt->bindParam(':property_id', $property_id);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->bindParam(':rating', $rating);
            $stmt->bindParam(':comment', $comment);
            $stmt->execute();
            // Refresh reviews
            header("Location: property_details.php?id=" . $property_id . "#reviews");
            exit();
        } catch (PDOException $e) {
            $review_error = 'Error saving review.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($property['title']) ?> - Bordim</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        .property-image {
            width: 100%;
            height: 400px;
            object-fit: cover;
            border-radius: 10px;
        }
        .property-badge {
            font-size: 0.9rem;
            padding: 0.5rem 1rem;
        }
        .feature-icon {
            width: 40px;
            height: 40px;
            background: #f8f9fa;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
        }
        .contact-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
        }
        .similar-property-card {
            transition: transform 0.2s;
        }
        .similar-property-card:hover {
            transform: translateY(-5px);
        }
    </style>
</head>
<body>
    <!-- Top Header Bar -->
    <div class="top-header-bar d-flex justify-content-between align-items-center px-4">
        <div class="d-flex align-items-center">
            <a class="navbar-brand me-3" href="index.php" style="display: flex; align-items: center;">
                <img src="assets/images/logo.png" alt="Bordima.lk" height="80" style="display: block; max-width: 100%;">
            </a>
            <div class="input-group search-input">
                <input type="text" class="form-control" placeholder="Search..." aria-label="Search">
                <button class="btn btn-dark" type="button"><i class="fas fa-search"></i></button>
            </div>
        </div>
        <div class="d-flex align-items-center">
            <a class="btn btn-info me-2" href="user/add_property.php">Add your place <i class="fas fa-plus"></i></a>
            <a class="btn btn-danger me-2" href="user/login.php">Sign In <i class="fas fa-sign-in-alt"></i></a>
            <a class="btn btn-success" href="user/register.php">Register <i class="fas fa-user-plus"></i></a>
        </div>
    </div>

    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-light bg-light sticky-top">
        <div class="container">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse justify-content-center" id="navbarNav">
                <ul class="navbar-nav justify-content-center w-100">
                    <li class="nav-item">
                        <a class="nav-link" href="index.php">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="properties.php">Properties</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="about.php">About</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="contact.php">Contact</a>
                    </li>
                </ul>
                <ul class="navbar-nav">
                    <?php if(isset($_SESSION['user_id'])): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="user/dashboard.php">Dashboard</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="user/logout.php">Logout</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container my-5">
        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="index.php">Home</a></li>
                <li class="breadcrumb-item"><a href="properties.php">Properties</a></li>
                <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($property['title']) ?></li>
            </ol>
        </nav>

        <div class="row">
            <!-- Property Image and Main Info -->
            <div class="col-lg-8">
                <div class="card mb-4">
                    <div class="card-body">
                        <?php if (!empty($property['image_path'])): ?>
                            <img src="<?= htmlspecialchars($property['image_path']) ?>" class="property-image mb-3" alt="Property" onerror="this.src='assets/images/no-image.jpg'">
                        <?php else: ?>
                            <img src="assets/images/no-image.jpg" class="property-image mb-3" alt="No Image">
                        <?php endif; ?>
                        
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <h1 class="h2 mb-0"><?= htmlspecialchars($property['title']) ?></h1>
                            <span class="badge bg-primary property-badge"><?= ucfirst(htmlspecialchars($property['type'])) ?></span>
                        </div>
                        
                        <p class="text-muted mb-3">
                            <i class="fas fa-map-marker-alt me-2"></i>
                            <?= htmlspecialchars($property['location']) ?>, <?= htmlspecialchars($property['city']) ?>
                        </p>
                        
                        <div class="row mb-4">
                            <div class="col-md-6">
                                <h3 class="text-primary mb-0">Rs. <?= number_format($property['price']) ?></h3>
                                <small class="text-muted">per <?= htmlspecialchars($property['price_type']) ?></small>
                            </div>
                            <div class="col-md-6 text-end">
                                <div class="stars">
                                    <i class="fas fa-star text-warning"></i>
                                    <i class="fas fa-star text-warning"></i>
                                    <i class="fas fa-star text-warning"></i>
                                    <i class="fas fa-star text-warning"></i>
                                    <i class="far fa-star text-warning"></i>
                                    <span class="ms-2">(0 reviews)</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Property Details -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h4 class="mb-0">Property Details</h4>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="d-flex align-items-center mb-3">
                                    <div class="feature-icon">
                                        <i class="fas fa-bed text-primary"></i>
                                    </div>
                                    <div>
                                        <strong>Bedrooms:</strong> <?= htmlspecialchars($property['bedrooms']) ?>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center mb-3">
                                    <div class="feature-icon">
                                        <i class="fas fa-bath text-primary"></i>
                                    </div>
                                    <div>
                                        <strong>Bathrooms:</strong> <?= htmlspecialchars($property['bathrooms']) ?>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center mb-3">
                                    <div class="feature-icon">
                                        <i class="fas fa-home text-primary"></i>
                                    </div>
                                    <div>
                                        <strong>Property Type:</strong> <?= ucfirst(htmlspecialchars($property['type'])) ?>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="d-flex align-items-center mb-3">
                                    <div class="feature-icon">
                                        <i class="fas fa-users text-primary"></i>
                                    </div>
                                    <div>
                                        <strong>Suitable For:</strong> <?= ucfirst(htmlspecialchars($property['suitable_for'])) ?>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center mb-3">
                                    <div class="feature-icon">
                                        <i class="fas fa-tag text-primary"></i>
                                    </div>
                                    <div>
                                        <strong>Listing Type:</strong> <?= ucfirst(htmlspecialchars($property['listing_type'])) ?>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center mb-3">
                                    <div class="feature-icon">
                                        <i class="fas fa-calendar text-primary"></i>
                                    </div>
                                    <div>
                                        <strong>Posted:</strong> <?= date('M d, Y', strtotime($property['created_at'])) ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Description -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h4 class="mb-0">Description</h4>
                    </div>
                    <div class="card-body">
                        <p class="mb-0"><?= nl2br(htmlspecialchars($property['description'])) ?></p>
                    </div>
                </div>

                <!-- Amenities -->
                <?php if (!empty($property['amenities'])): ?>
                <div class="card mb-4">
                    <div class="card-header">
                        <h4 class="mb-0">Amenities</h4>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <?php 
                            $amenities = explode(',', $property['amenities']);
                            foreach ($amenities as $amenity): 
                                $amenity = trim($amenity);
                                if (!empty($amenity)):
                            ?>
                                <div class="col-md-6 mb-2">
                                    <i class="fas fa-check text-success me-2"></i>
                                    <?= htmlspecialchars($amenity) ?>
                                </div>
                            <?php 
                                endif;
                            endforeach; 
                            ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <!-- Sidebar -->
            <div class="col-lg-4">
                <!-- Contact Information -->
                <div class="card mb-4 contact-card">
                    <div class="card-header">
                        <h5 class="mb-0">Contact Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <strong>Owner:</strong> 
                            <?= !empty($property['owner_name']) ? htmlspecialchars($property['owner_name']) : 'Contact for details' ?>
                        </div>
                        <div class="mb-3">
                            <strong>Phone:</strong> 
                            <?= !empty($property['contact_number']) ? htmlspecialchars($property['contact_number']) : (!empty($property['contact_phone']) ? htmlspecialchars($property['contact_phone']) : 'Contact for details') ?>
                        </div>
                        <?php if (!empty($property['contact_email'])): ?>
                        <div class="mb-3">
                            <strong>Email:</strong> <?= htmlspecialchars($property['contact_email']) ?>
                        </div>
                        <?php endif; ?>
                        <button class="btn btn-primary w-100 mb-2">
                            <i class="fas fa-phone me-2"></i>Call Now
                        </button>

                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">Quick Actions</h5>
                    </div>
                    <div class="card-body">
                        <?php if (isset($_SESSION['user_id'])): ?>
                            <?php if ($_SESSION['user_type'] === 'landlord'): ?>
                                <button class="btn btn-primary w-100 mb-2" data-bs-toggle="modal" data-bs-target="#rentSaleModal">
                                    <i class="fas fa-tags me-2"></i>Rent / Sale Property
                                </button>
                            <?php elseif ($_SESSION['user_type'] === 'tenant'): ?>
                                <?php if ($property['listing_type'] === 'rent'): ?>
                                    <button class="btn btn-primary w-100 mb-2" data-bs-toggle="modal" data-bs-target="#rentPropertyModal">
                                        <i class="fas fa-key me-2"></i>Rent Property
                                    </button>
                                <?php endif; ?>
                                <?php if ($property['listing_type'] === 'sale'): ?>
                                    <button class="btn btn-success w-100 mb-2" data-bs-toggle="modal" data-bs-target="#buyPropertyModal">
                                        <i class="fas fa-shopping-cart me-2"></i>Buy Property
                                    </button>
                                <?php endif; ?>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="text-muted text-center">
                                <a href="user/login.php">Login</a> to perform actions.
                            </p>
                        <?php endif; ?>

                        <button class="btn btn-outline-info w-100 mb-2">
                            <i class="fas fa-share me-2"></i>Share Property
                        </button>
                        <button class="btn btn-outline-warning w-100">
                            <i class="fas fa-flag me-2"></i>Report Issue
                        </button>
                    </div>
                </div>

                <!-- Map Placeholder -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">Location</h5>
                    </div>
                    <div class="card-body">
                        <div style="height: 200px; background: #f8f9fa; border-radius: 5px; display: flex; align-items: center; justify-content: center;">
                            <i class="fas fa-map-marker-alt fa-2x text-muted"></i>
                            <p class="mb-0 ms-2 text-muted">Map will be displayed here</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Similar Properties -->
        <?php if (!empty($similar_properties)): ?>
        <div class="mt-5">
            <h3 class="mb-4">Similar Properties</h3>
            <div class="row">
                <?php foreach ($similar_properties as $similar): ?>
                    <div class="col-md-6 col-lg-3 mb-4">
                        <div class="card similar-property-card h-100">
                            <?php if (!empty($similar['image_path'])): ?>
                                <img src="<?= htmlspecialchars($similar['image_path']) ?>" class="card-img-top" alt="Property" style="height: 200px; object-fit: cover;" onerror="this.src='assets/images/no-image.jpg'">
                            <?php else: ?>
                                <img src="assets/images/no-image.jpg" class="card-img-top" alt="No Image" style="height: 200px; object-fit: cover;">
                            <?php endif; ?>
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <h6 class="card-title mb-0"><?= htmlspecialchars($similar['title']) ?></h6>
                                    <span class="badge bg-primary"><?= ucfirst(htmlspecialchars($similar['type'])) ?></span>
                                </div>
                                <p class="text-muted small mb-2">
                                    <i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($similar['location']) ?>
                                </p>
                                <p class="price mb-2">Rs. <?= number_format($similar['price']) ?><span class="text-muted">/<?= htmlspecialchars($similar['price_type']) ?></span></p>
                                <a href="property_details.php?id=<?= $similar['id'] ?>" class="btn btn-primary btn-sm">View Details</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Reviews Section -->
        <div class="mt-5" id="reviews">
            <h3 class="mb-4">Reviews</h3>
            <?php if (isset($_SESSION['user_id'])): ?>
                <div class="card mb-4">
                    <div class="card-header"><strong>Add Your Review</strong></div>
                    <div class="card-body">
                        <?php if (!empty($review_error)): ?>
                            <div class="alert alert-danger"><?= htmlspecialchars($review_error) ?></div>
                        <?php endif; ?>
                        <form method="post" action="">
                            <div class="mb-3">
                                <label class="form-label">Rating</label>
                                <select class="form-select w-auto d-inline-block" name="rating" required>
                                    <option value="">Select</option>
                                    <?php for ($i = 5; $i >= 1; $i--): ?>
                                        <option value="<?= $i ?>" <?= (isset($_POST['rating']) && $_POST['rating'] == $i) ? 'selected' : '' ?>><?= $i ?> Star<?= $i > 1 ? 's' : '' ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Comment</label>
                                <textarea class="form-control" name="comment" rows="3" required><?= htmlspecialchars($_POST['comment'] ?? '') ?></textarea>
                            </div>
                            <button type="submit" name="submit_review" class="btn btn-primary">Submit Review</button>
                        </form>
                    </div>
                </div>
            <?php else: ?>
                <div class="alert alert-info">Please <a href="user/login.php">login</a> to add a review.</div>
            <?php endif; ?>
            <!-- Display Reviews -->
            <?php if (!empty($reviews)): ?>
                <?php foreach ($reviews as $review): ?>
                    <div class="card mb-3">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div><strong><?= htmlspecialchars($review['full_name']) ?></strong></div>
                                <div>
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <?php if ($i <= $review['rating']): ?>
                                            <i class="fas fa-star text-warning"></i>
                                        <?php else: ?>
                                            <i class="far fa-star text-warning"></i>
                                        <?php endif; ?>
                                    <?php endfor; ?>
                                    <span class="text-muted small ms-2"><?= date('M d, Y', strtotime($review['created_at'])) ?></span>
                                </div>
                            </div>
                            <div><?= nl2br(htmlspecialchars($review['comment'])) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="alert alert-secondary">No reviews yet for this property.</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Rent/Sale Modal for Landlord -->
    <div class="modal fade" id="rentSaleModal" tabindex="-1" aria-labelledby="rentSaleModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="rentSaleModalLabel">Manage Rent/Sale Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Update the availability of this property. This action is visible only to landlords.</p>
                    <div class="d-grid gap-2">
                        <button class="btn btn-primary" type="button">Mark as Rented</button>
                        <button class="btn btn-secondary" type="button">Mark as Sold</button>
                        <a href="edit_property.php?id=<?= $property['id'] ?>" class="btn btn-outline-info">Edit Listing Details</a>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Rent Property Modal -->
    <div class="modal fade" id="rentPropertyModal" tabindex="-1" aria-labelledby="rentPropertyModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="rentPropertyModalLabel">
                        <i class="fas fa-key me-2"></i>Rent Property
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h6>Property Details</h6>
                            <div class="card mb-3">
                                <div class="card-body">
                                    <h6 class="card-title"><?= htmlspecialchars($property['title']) ?></h6>
                                    <p class="text-muted mb-2">
                                        <i class="fas fa-map-marker-alt me-1"></i>
                                        <?= htmlspecialchars($property['location']) ?>, <?= htmlspecialchars($property['city']) ?>
                                    </p>
                                    <div class="d-flex justify-content-between">
                                        <span><strong>Rent:</strong></span>
                                        <span class="text-primary fw-bold">Rs. <?= number_format($property['price']) ?>/<?= htmlspecialchars($property['price_type']) ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <h6>Rental Application</h6>
                            <form id="rentalForm">
                                <div class="mb-3">
                                    <label for="rentalStartDate" class="form-label">Preferred Start Date</label>
                                    <input type="date" class="form-control" id="rentalStartDate" required>
                                </div>
                                <div class="mb-3">
                                    <label for="rentalDuration" class="form-label">Rental Duration</label>
                                    <select class="form-control" id="rentalDuration" required>
                                        <option value="">Select duration</option>
                                        <option value="6_months">6 Months</option>
                                        <option value="1_year">1 Year</option>
                                        <option value="2_years">2 Years</option>
                                        <option value="long_term">Long Term</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="occupants" class="form-label">Number of Occupants</label>
                                    <input type="number" class="form-control" id="occupants" min="1" max="10" required>
                                </div>
                                <div class="mb-3">
                                    <label for="pets" class="form-label">Pets</label>
                                    <select class="form-control" id="pets">
                                        <option value="no">No Pets</option>
                                        <option value="yes">Yes, I have pets</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="occupation" class="form-label">Occupation</label>
                                    <input type="text" class="form-control" id="occupation" placeholder="e.g., Software Engineer" required>
                                </div>
                                <div class="mb-3">
                                    <label for="monthlyIncome" class="form-label">Monthly Income</label>
                                    <input type="number" class="form-control" id="monthlyIncome" placeholder="Rs." required>
                                </div>
                                <div class="mb-3">
                                    <label for="additionalInfo" class="form-label">Additional Information</label>
                                    <textarea class="form-control" id="additionalInfo" rows="3" placeholder="Any additional information about your rental application..."></textarea>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" onclick="submitRentalApplication()">
                        <i class="fas fa-paper-plane me-2"></i>Submit Application
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Buy Property Modal -->
    <div class="modal fade" id="buyPropertyModal" tabindex="-1" aria-labelledby="buyPropertyModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="buyPropertyModalLabel">
                        <i class="fas fa-shopping-cart me-2"></i>Buy Property
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h6>Property Details</h6>
                            <div class="card mb-3">
                                <div class="card-body">
                                    <h6 class="card-title"><?= htmlspecialchars($property['title']) ?></h6>
                                    <p class="text-muted mb-2">
                                        <i class="fas fa-map-marker-alt me-1"></i>
                                        <?= htmlspecialchars($property['location']) ?>, <?= htmlspecialchars($property['city']) ?>
                                    </p>
                                    <div class="d-flex justify-content-between">
                                        <span><strong>Price:</strong></span>
                                        <span class="text-primary fw-bold">Rs. <?= number_format($property['price']) ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <h6>Payment Options</h6>
                            <form id="paymentForm">
                                <div class="mb-3">
                                    <label class="form-label">Payment Method</label>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="radio" name="paymentMethod" id="creditCard" value="credit_card" checked>
                                        <label class="form-check-label" for="creditCard">
                                            <i class="fas fa-credit-card me-2"></i>Credit/Debit Card
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="radio" name="paymentMethod" id="bankTransfer" value="bank_transfer">
                                        <label class="form-check-label" for="bankTransfer">
                                            <i class="fas fa-university me-2"></i>Bank Transfer
                                        </label>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="radio" name="paymentMethod" id="paypal" value="paypal">
                                        <label class="form-check-label" for="paypal">
                                            <i class="fab fa-paypal me-2"></i>PayPal
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="paymentMethod" id="cash" value="cash">
                                        <label class="form-check-label" for="cash">
                                            <i class="fas fa-money-bill-wave me-2"></i>Cash Payment
                                        </label>
                                    </div>
                                </div>

                                <!-- Credit Card Details (shown by default) -->
                                <div id="creditCardDetails">
                                    <div class="mb-3">
                                        <label for="cardNumber" class="form-label">Card Number</label>
                                        <input type="text" class="form-control" id="cardNumber" placeholder="1234 5678 9012 3456">
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6">
                                            <label for="expiryDate" class="form-label">Expiry Date</label>
                                            <input type="text" class="form-control" id="expiryDate" placeholder="MM/YY">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="cvv" class="form-label">CVV</label>
                                            <input type="text" class="form-control" id="cvv" placeholder="123">
                                        </div>
                                    </div>
                                    <div class="mb-3 mt-3">
                                        <label for="cardName" class="form-label">Cardholder Name</label>
                                        <input type="text" class="form-control" id="cardName" placeholder="John Doe">
                                    </div>
                                </div>

                                <!-- Bank Transfer Details -->
                                <div id="bankTransferDetails" style="display: none;">
                                    <div class="alert alert-info">
                                        <h6>Bank Transfer Details</h6>
                                        <p class="mb-1"><strong>Bank:</strong> Commercial Bank of Ceylon</p>
                                        <p class="mb-1"><strong>Account Number:</strong> 1234567890</p>
                                        <p class="mb-1"><strong>Account Name:</strong> Bordima.lk</p>
                                        <p class="mb-0"><strong>Reference:</strong> PROP-<?= $property['id'] ?></p>
                                    </div>
                                </div>

                                <!-- PayPal Details -->
                                <div id="paypalDetails" style="display: none;">
                                    <div class="alert alert-info">
                                        <h6>PayPal Payment</h6>
                                        <p class="mb-0">You will be redirected to PayPal to complete your payment.</p>
                                    </div>
                                </div>

                                <!-- Cash Payment Details -->
                                <div id="cashDetails" style="display: none;">
                                    <div class="alert alert-warning">
                                        <h6>Cash Payment</h6>
                                        <p class="mb-1">Contact the property owner to arrange cash payment.</p>
                                        <p class="mb-0"><strong>Owner:</strong> <?= htmlspecialchars($property['owner_name'] ?? 'Contact for details') ?></p>
                                        <p class="mb-0"><strong>Phone:</strong> <?= htmlspecialchars($property['contact_number'] ?? $property['contact_phone'] ?? 'Contact for details') ?></p>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success" onclick="processPayment()">
                        <i class="fas fa-lock me-2"></i>Pay Rs. <?= number_format($property['price']) ?>
                    </button>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Handle payment method switching
        document.addEventListener('DOMContentLoaded', function() {
            const paymentMethods = document.querySelectorAll('input[name="paymentMethod"]');
            const creditCardDetails = document.getElementById('creditCardDetails');
            const bankTransferDetails = document.getElementById('bankTransferDetails');
            const paypalDetails = document.getElementById('paypalDetails');
            const cashDetails = document.getElementById('cashDetails');

            paymentMethods.forEach(method => {
                method.addEventListener('change', function() {
                    // Hide all payment detail sections
                    creditCardDetails.style.display = 'none';
                    bankTransferDetails.style.display = 'none';
                    paypalDetails.style.display = 'none';
                    cashDetails.style.display = 'none';

                    // Show the selected payment method details
                    switch(this.value) {
                        case 'credit_card':
                            creditCardDetails.style.display = 'block';
                            break;
                        case 'bank_transfer':
                            bankTransferDetails.style.display = 'block';
                            break;
                        case 'paypal':
                            paypalDetails.style.display = 'block';
                            break;
                        case 'cash':
                            cashDetails.style.display = 'block';
                            break;
                    }
                });
            });

            // Card number formatting
            const cardNumber = document.getElementById('cardNumber');
            if (cardNumber) {
                cardNumber.addEventListener('input', function(e) {
                    let value = e.target.value.replace(/\s+/g, '').replace(/[^0-9]/gi, '');
                    let formattedValue = value.match(/.{1,4}/g)?.join(' ') || value;
                    e.target.value = formattedValue;
                });
            }

            // Expiry date formatting
            const expiryDate = document.getElementById('expiryDate');
            if (expiryDate) {
                expiryDate.addEventListener('input', function(e) {
                    let value = e.target.value.replace(/\s+/g, '').replace(/[^0-9]/gi, '');
                    if (value.length >= 2) {
                        value = value.substring(0, 2) + '/' + value.substring(2, 4);
                    }
                    e.target.value = value;
                });
            }

            // CVV formatting
            const cvv = document.getElementById('cvv');
            if (cvv) {
                cvv.addEventListener('input', function(e) {
                    let value = e.target.value.replace(/\s+/g, '').replace(/[^0-9]/gi, '');
                    e.target.value = value.substring(0, 4);
                });
            }
        });

        // Process payment function
        function processPayment() {
            const selectedMethod = document.querySelector('input[name="paymentMethod"]:checked').value;
            const payButton = document.querySelector('.btn-success[onclick="processPayment()"]');
            const originalText = payButton.innerHTML;
            
            // Show loading state
            payButton.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
            payButton.disabled = true;

            // Simulate payment processing
            setTimeout(() => {
                switch(selectedMethod) {
                    case 'credit_card':
                        // Validate credit card details
                        const cardNumber = document.getElementById('cardNumber').value;
                        const expiryDate = document.getElementById('expiryDate').value;
                        const cvv = document.getElementById('cvv').value;
                        const cardName = document.getElementById('cardName').value;

                        if (!cardNumber || !expiryDate || !cvv || !cardName) {
                            alert('Please fill in all credit card details.');
                            payButton.innerHTML = originalText;
                            payButton.disabled = false;
                            return;
                        }
                        break;
                    
                    case 'bank_transfer':
                        // For bank transfer, just show success
                        break;
                    
                    case 'paypal':
                        // For PayPal, redirect would happen here
                        break;
                    
                    case 'cash':
                        // For cash payment, just show success
                        break;
                }

                // Show success message
                alert('Payment processed successfully! You will receive a confirmation email shortly.');
                
                // Close modal
                const modal = bootstrap.Modal.getInstance(document.getElementById('buyPropertyModal'));
                modal.hide();
                
                // Reset button
                payButton.innerHTML = originalText;
                payButton.disabled = false;
                
                // Reset form
                document.getElementById('paymentForm').reset();
                document.getElementById('creditCardDetails').style.display = 'block';
                document.getElementById('bankTransferDetails').style.display = 'none';
                document.getElementById('paypalDetails').style.display = 'none';
                document.getElementById('cashDetails').style.display = 'none';
                
            }, 2000); // Simulate 2 second processing time
        }

        // Submit rental application function
        function submitRentalApplication() {
            const submitButton = document.querySelector('.btn-primary[onclick="submitRentalApplication()"]');
            const originalText = submitButton.innerHTML;
            
            // Validate form
            const startDate = document.getElementById('rentalStartDate').value;
            const duration = document.getElementById('rentalDuration').value;
            const occupants = document.getElementById('occupants').value;
            const occupation = document.getElementById('occupation').value;
            const monthlyIncome = document.getElementById('monthlyIncome').value;

            if (!startDate || !duration || !occupants || !occupation || !monthlyIncome) {
                alert('Please fill in all required fields.');
                return;
            }

            // Show loading state
            submitButton.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Submitting...';
            submitButton.disabled = true;

            // Simulate application submission
            setTimeout(() => {
                // Show success message
                alert('Rental application submitted successfully! The property owner will contact you soon.');
                
                // Close modal
                const modal = bootstrap.Modal.getInstance(document.getElementById('rentPropertyModal'));
                modal.hide();
                
                // Reset button
                submitButton.innerHTML = originalText;
                submitButton.disabled = false;
                
                // Reset form
                document.getElementById('rentalForm').reset();
                
            }, 1500); // Simulate 1.5 second processing time
        }
    </script>
</body>
</html> 