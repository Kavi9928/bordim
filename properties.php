<?php
session_start();
require_once 'config/database.php';

$database = new Database();
$db = $database->getConnection();

// Fetch unique cities for filter
$cities = [];
try {
    $stmt = $db->query("SELECT DISTINCT city FROM properties WHERE is_approved = 1 AND is_available = 1 AND city IS NOT NULL AND city != '' ORDER BY city ASC");
    $cities = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) { $cities = []; }

// Fetch unique property types for filter
$types = [];
try {
    $stmt = $db->query("SELECT DISTINCT type FROM properties WHERE is_approved = 1 AND is_available = 1 AND type IS NOT NULL AND type != '' ORDER BY type ASC");
    $types = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) { $types = []; }

// Listed for (listing_type)
$listing_types = ['rent' => 'Rent', 'sale' => 'Sale'];

// Get filter values from GET
$filter_city = $_GET['city'] ?? '';
$filter_type = $_GET['type'] ?? '';
$filter_listing_type = $_GET['listing_type'] ?? '';
$filter_price_min = $_GET['price_min'] ?? '';
$filter_price_max = $_GET['price_max'] ?? '';
$filter_suitable_for = $_GET['suitable_for'] ?? '';

// Debug: Print the filter values
if (isset($_GET['debug'])) {
    echo "Filter values:<br>";
    echo "Type: " . $filter_type . "<br>";
    echo "Listing Type: " . $filter_listing_type . "<br>";
    echo "City: " . $filter_city . "<br>";
}

// Build property query with filters
$query = "SELECT * FROM properties WHERE is_approved = 1 AND is_available = 1";
$params = [];
if ($filter_city) {
    $query .= " AND city = :city";
    $params[':city'] = $filter_city;
}
if ($filter_type) {
    $query .= " AND type = :type";
    $params[':type'] = $filter_type;
}
if ($filter_listing_type) {
    $query .= " AND listing_type = :listing_type";
    $params[':listing_type'] = $filter_listing_type;
}
if ($filter_price_min !== '' && is_numeric($filter_price_min)) {
    $query .= " AND price >= :price_min";
    $params[':price_min'] = $filter_price_min;
}
if ($filter_price_max !== '' && is_numeric($filter_price_max)) {
    $query .= " AND price <= :price_max";
    $params[':price_max'] = $filter_price_max;
}
if ($filter_suitable_for) {
    $query .= " AND suitable_for = :suitable_for";
    $params[':suitable_for'] = $filter_suitable_for;
}
$query .= " ORDER BY created_at DESC";

$properties = [];
try {
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $properties = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $properties = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Properties - Bordim</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Top Header Bar -->
    <div class="top-header-bar d-flex justify-content-between align-items-center px-4">
        <div class="d-flex align-items-center">
            <a class="navbar-brand me-3" href="index.php" style="display: flex; align-items: center;">
                <img src="assets/images/logo.png" alt="Bordima.lk" height="80" style="display: block; max-width: 100%;">
            </a>
        </div>
        <div class="d-flex align-items-center">
            <a class="btn btn-info me-2" href="#">Add your place <i class="fas fa-plus"></i></a>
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
                        <a class="nav-link active" href="properties.php">Properties</a>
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
                            <a class="nav-link" href="user/register.php">Register</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container my-5">
        <h1 class="mb-4 text-center">All Properties</h1>
        <div class="row justify-content-center align-items-start">
            <!-- Sidebar Filter -->
            <div class="col-md-3 mb-4">
                <form method="get" class="p-4 bg-white rounded shadow-sm">
                    <h5 class="mb-3">Filter Properties</h5>
                    <div class="mb-3">
                        <label for="city" class="form-label">City/Location</label>
                        <select class="form-select" id="city" name="city">
                            <option value="">All</option>
                            <?php foreach ($cities as $city): ?>
                                <option value="<?= htmlspecialchars($city) ?>" <?= $filter_city === $city ? 'selected' : '' ?>><?= htmlspecialchars($city) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="listing_type" class="form-label">Listed For</label>
                        <select class="form-select" id="listing_type" name="listing_type">
                            <option value="">All</option>
                            <?php foreach ($listing_types as $key => $label): ?>
                                <option value="<?= $key ?>" <?= $filter_listing_type === $key ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="type" class="form-label">Property Type</label>
                        <select class="form-select" id="type" name="type">
                            <option value="">All</option>
                            <?php foreach ($types as $type): ?>
                                <option value="<?= htmlspecialchars($type) ?>" <?= $filter_type === $type ? 'selected' : '' ?>><?= ucfirst(htmlspecialchars($type)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Price Range</label>
                        <div class="d-flex gap-2">
                            <input type="number" class="form-control" name="price_min" placeholder="Min" value="<?= htmlspecialchars($filter_price_min) ?>">
                            <input type="number" class="form-control" name="price_max" placeholder="Max" value="<?= htmlspecialchars($filter_price_max) ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="suitable_for" class="form-label">For whom?</label>
                        <select class="form-select" id="suitable_for" name="suitable_for">
                            <option value="">All</option>
                            <option value="girl" <?= $filter_suitable_for === 'girl' ? 'selected' : '' ?>>For Girl</option>
                            <option value="boy" <?= $filter_suitable_for === 'boy' ? 'selected' : '' ?>>For Boy</option>
                            <option value="couple" <?= $filter_suitable_for === 'couple' ? 'selected' : '' ?>>For Couple</option>
                            <option value="family" <?= $filter_suitable_for === 'family' ? 'selected' : '' ?>>For Family</option>
                        </select>
                    </div>
                    <div class="d-flex gap-2 mt-2">
                        <button type="submit" class="btn btn-footer flex-grow-1"><i class="fas fa-search me-2"></i>Filter</button>
                        <a href="properties.php" class="btn btn-secondary"><i class="fas fa-times me-1"></i>Clear</a>
                    </div>
                </form>
            </div>
            <!-- Properties List -->
            <div class="col-md-9">
                <div class="row justify-content-center">
                    <?php if (empty($properties)): ?>
                        <div class="col-12 text-center py-5">
                            <h4>No properties found.</h4>
                        </div>
                    <?php else: ?>
                        <?php foreach ($properties as $property): ?>
                            <div class="col-md-6 col-lg-4 mb-4">
                                <div class="property-card">
                                    <?php if (!empty($property['image_path'])): ?>
                                        <img src="<?= htmlspecialchars($property['image_path']) ?>" class="img-fluid" alt="Property" onerror="this.src='assets/images/no-image.jpg'">
                                    <?php else: ?>
                                        <img src="assets/images/no-image.jpg" class="img-fluid" alt="No Image">
                                    <?php endif; ?>
                                    <div class="card-body">
                                        <div class="card-content">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <h5 class="card-title mb-0"><?= htmlspecialchars($property['title']) ?></h5>
                                                <span class="badge bg-primary"><?= ucfirst(htmlspecialchars($property['type'])) ?></span>
                                            </div>
                                            <p class="location"><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($property['location']) ?></p>
                                            <p class="price">Rs. <?= number_format($property['price']) ?><span class="text-muted">/<?= htmlspecialchars($property['price_type']) ?></span></p>
                                            <div class="stars mb-2">
                                                <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="far fa-star"></i> (0)
                                            </div>
                                            <p class="features"><?= htmlspecialchars($property['bedrooms']) ?> bedrooms | <?= htmlspecialchars($property['bathrooms']) ?> bathrooms</p>
                                        </div>
                                        <div class="card-footer">
                                            <a href="property_details.php?id=<?= $property['id'] ?>" class="btn btn-primary btn-sm w-100">View Details</a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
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