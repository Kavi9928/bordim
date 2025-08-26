<?php
session_start();
require_once 'config/database.php';

// Fetch recent properties for each section
$database = new Database();
$db = $database->getConnection();

$type_filter = isset($_GET['type']) ? $_GET['type'] : '';

// If a type filter is applied, show all properties of that type
if ($type_filter) {
    $recent_apartments = [];
    $recent_houses_rent = [];
    $recent_houses_sale = [];
    
    try {
        // Special handling for "bungalow" which means houses for sale
        if ($type_filter == 'bungalow') {
            $query = "SELECT * FROM properties WHERE type = 'house' AND listing_type = 'sale' AND is_approved = 1 AND is_available = 1 ORDER BY created_at DESC LIMIT 8";
            $stmt = $db->prepare($query);
        } elseif ($type_filter == 'house') {
            // Special handling for "house" which means houses for rent
            $query = "SELECT * FROM properties WHERE type = 'house' AND listing_type = 'rent' AND is_approved = 1 AND is_available = 1 ORDER BY created_at DESC LIMIT 8";
            $stmt = $db->prepare($query);
        } else {
            $query = "SELECT * FROM properties WHERE type = :type AND is_approved = 1 AND is_available = 1 ORDER BY created_at DESC LIMIT 8";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':type', $type_filter);
        }
        $stmt->execute();
        $filtered_properties = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Distribute properties to appropriate sections based on listing_type
        foreach ($filtered_properties as $property) {
            if ($property['listing_type'] == 'rent') {
                if ($property['type'] == 'apartment') {
                    $recent_apartments[] = $property;
                } elseif ($property['type'] == 'house') {
                    $recent_houses_rent[] = $property;
                }
            } elseif ($property['listing_type'] == 'sale') {
                if ($property['type'] == 'house') {
                    $recent_houses_sale[] = $property;
                }
            }
        }
    } catch (PDOException $e) {
        $recent_apartments = [];
        $recent_houses_rent = [];
        $recent_houses_sale = [];
    }
} else {
    // Apartments for Rent
    $recent_apartments = [];
    try {
        $query = "SELECT * FROM properties WHERE type = 'apartment' AND listing_type = 'rent' AND is_approved = 1 AND is_available = 1 ORDER BY created_at DESC LIMIT 4";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $recent_apartments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $recent_apartments = [];
    }

    // Full Houses for Rent
    $recent_houses_rent = [];
    try {
        $query = "SELECT * FROM properties WHERE type = 'house' AND listing_type = 'rent' AND is_approved = 1 AND is_available = 1 ORDER BY created_at DESC LIMIT 4";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $recent_houses_rent = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $recent_houses_rent = [];
    }

    // Houses for Sale
    $recent_houses_sale = [];
    try {
        $query = "SELECT * FROM properties WHERE type = 'house' AND listing_type = 'sale' AND is_approved = 1 AND is_available = 1 ORDER BY created_at DESC LIMIT 4";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $recent_houses_sale = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $recent_houses_sale = [];
    }
}

// Fetch featured properties for the carousel
$featured_properties = [];
try {
    $query = "SELECT * FROM properties WHERE is_featured = 1 AND is_approved = 1 AND is_available = 1 ORDER BY created_at DESC LIMIT 5";
    if ($type_filter) {
        $query = "SELECT * FROM properties WHERE is_featured = 1 AND is_approved = 1 AND is_available = 1 AND type = :type ORDER BY created_at DESC LIMIT 5";
    }
    $stmt = $db->prepare($query);
    if ($type_filter) {
        $stmt->bindParam(':type', $type_filter);
    }
    $stmt->execute();
    $featured_properties = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $featured_properties = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bordim - Find Your Perfect Room</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome for Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Top Header Bar -->
    <div class="top-header-bar d-flex justify-content-between align-items-center px-4">
        <div class="d-flex align-items-center">
            <a class="navbar-brand me-3" href="index.php" style="display: flex; align-items: center;">
                <img src="assets/images/logo.png" alt="Bordima.lk" height="80" style="display: block; max-width: 100%;">
            </a>
            <div class="input-group search-input" style="max-width:320px;">
                <form method="get" action="index.php" class="d-flex align-items-center w-100" style="gap:0;">
                    <select class="form-select" name="type" style="border-top-right-radius:0;border-bottom-right-radius:0;">
                        <option value="" <?php echo ($type_filter == '') ? 'selected' : ''; ?>>Select Property Type</option>
                        <option value="annex" <?php echo ($type_filter == 'annex') ? 'selected' : ''; ?>>Annexs</option>
                        <option value="single_room" <?php echo ($type_filter == 'single_room') ? 'selected' : ''; ?>>Single Rooms</option>
                        <option value="shared_room" <?php echo ($type_filter == 'shared_room') ? 'selected' : ''; ?>>Shared Rooms</option>
                        <option value="apartment" <?php echo ($type_filter == 'apartment') ? 'selected' : ''; ?>>Apartments</option>
                        <option value="house" <?php echo ($type_filter == 'house') ? 'selected' : ''; ?>>Houses for Rent</option>
                        <option value="bungalow" <?php echo ($type_filter == 'bungalow') ? 'selected' : ''; ?>>Houses for Sale</option>
                    </select>
                    <button class="btn btn-dark" type="submit" style="border-top-left-radius:0;border-bottom-left-radius:0;padding-left:14px;padding-right:14px;"><i class="fas fa-search"></i></button>
                </form>
            </div>
        </div>
        <div class="d-flex align-items-center" style="gap: 12px;">
            <?php if (isset($_SESSION['user_id']) && $_SESSION['user_type'] === 'landlord'): ?>
                <a class="btn btn-info me-3 px-4" href="user/add_property.php" style="font-weight: 600;">Add your place <i class="fas fa-plus"></i></a>
            <?php elseif (!isset($_SESSION['user_id'])): ?>
                <a class="btn btn-info me-3 px-4" href="user/login.php" style="font-weight: 600;">Add your place <i class="fas fa-plus"></i></a>
            <?php endif; ?>
            <?php if(!isset($_SESSION['user_id'])): ?>
            <a class="btn btn-danger me-3 px-4" href="user/login.php" style="font-weight: 600;">Sign In <i class="fas fa-sign-in-alt"></i></a>
            <a class="btn btn-success px-4" href="user/register.php" style="font-weight: 600;">Register <i class="fas fa-user-plus"></i></a>
            <?php endif; ?>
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

    <!-- Hero Section -->
    <section class="hero-section">
        <div class="container">
            <h1>Find your next perfect <span style="color: #ffc107;">place to stay.</span></h1>
            <p class="lead">Our Categories:</p>
            <div class="category-buttons">
                <a href="properties.php?type=single_room" class="btn btn-primary">Single Rooms</a>
                <a href="properties.php?type=shared_room" class="btn btn-primary">Shared Rooms</a>
                <a href="properties.php?type=apartment" class="btn btn-primary">Apartments</a>
                <a href="properties.php?type=annex" class="btn btn-primary">Annexes</a>
                <a href="properties.php?type=house&listing_type=rent" class="btn btn-primary">Houses for Rent</a>
                <a href="properties.php?type=house&listing_type=sale" class="btn btn-primary">Houses for Sale</a>
            </div>
            <div class="scroll-down-arrow mt-5 text-center">
                <a href="#main-content" class="scroll-down-link">
                    <i class="fas fa-chevron-down fa-2x animated-bounce"></i>
                </a>
            </div>
        </div>
    </section>
    <div id="main-content"></div>

    <!-- Featured Properties Carousel -->
    <div class="container my-5 featured-properties">
        <h2 class="text-center mb-4">Featured Places</h2>
        <div id="featuredCarousel" class="carousel slide" data-bs-ride="carousel">
            <div class="carousel-inner">
                <?php if (empty($featured_properties)): ?>
                    <div class="carousel-item active">
                        <div class="card mx-auto" style="max-width: 800px;">
                            <div class="card-body text-center">
                                <h5 class="card-title">No featured properties found.</h5>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($featured_properties as $i => $property): ?>
                        <div class="carousel-item<?php if ($i === 0) echo ' active'; ?>">
                            <div class="card mx-auto" style="max-width: 800px;">
                                <?php if (!empty($property['image_path'])): ?>
                                    <img src="<?= htmlspecialchars($property['image_path']) ?>" class="card-img-top" alt="Featured Property" onerror="this.src='assets/images/no-image.jpg'">
                                <?php else: ?>
                                    <img src="assets/images/no-image.jpg" class="card-img-top" alt="No Image">
                                <?php endif; ?>
                                <div class="card-body text-center">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h5 class="card-title mb-0"><?php echo htmlspecialchars($property['title']); ?></h5>
                                        <span class="badge bg-primary"><?= ucfirst(htmlspecialchars($property['type'])) ?></span>
                                    </div>
                                    <p class="location text-muted"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($property['location']); ?></p>
                                    <p class="price">Rs. <?php echo number_format($property['price']); ?><span class="text-muted">/<?php echo htmlspecialchars($property['price_type']); ?></span></p>
                                    <div class="stars mb-2">
                                        <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star-half-alt"></i> (0)
                                    </div>
                                    <a href="properties.php?id=<?php echo $property['id']; ?>" class="btn btn-primary btn-sm">View Details</a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php if (!empty($featured_properties) && count($featured_properties) > 1): ?>
                <button class="carousel-control-prev" type="button" data-bs-target="#featuredCarousel" data-bs-slide="prev">
                    <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                    <span class="visually-hidden">Previous</span>
                </button>
                <button class="carousel-control-next" type="button" data-bs-target="#featuredCarousel" data-bs-slide="next">
                    <span class="carousel-control-next-icon" aria-hidden="true"></span>
                    <span class="visually-hidden">Next</span>
                </button>
                <div class="carousel-indicators">
                    <?php foreach ($featured_properties as $i => $property): ?>
                        <button type="button" data-bs-target="#featuredCarousel" data-bs-slide-to="<?php echo $i; ?>" class="<?php if ($i === 0) echo 'active'; ?>" aria-current="<?php if ($i === 0) echo 'true'; ?>" aria-label="Slide <?php echo $i+1; ?>"></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Recent Apartments -->
    <div class="container my-5">
        <h2 class="mb-4">Recent Apartments</h2>
        <div class="row">
            <?php if (empty($recent_apartments)): ?>
                <div class="col-12"><p class="text-muted">No apartments found.</p></div>
            <?php else: ?>
                <?php foreach ($recent_apartments as $property): ?>
                    <div class="col-md-3">
                        <div class="property-card">
                            <?php if (!empty($property['image_path'])): ?>
                                <img src="<?= htmlspecialchars($property['image_path']) ?>" class="img-fluid" alt="Apartment" onerror="this.src='assets/images/no-image.jpg'">
                            <?php else: ?>
                                <img src="assets/images/no-image.jpg" class="img-fluid" alt="No Image">
                            <?php endif; ?>
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <h5 class="card-title mb-0"><?php echo htmlspecialchars($property['title']); ?></h5>
                                    <span class="badge bg-primary"><?= ucfirst(htmlspecialchars($property['type'])) ?></span>
                                </div>
                                <p class="location"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($property['location']); ?></p>
                                <p class="price">Rs. <?php echo number_format($property['price']); ?><span class="text-muted">/<?php echo htmlspecialchars($property['price_type']); ?></span></p>
                                <div class="stars mb-2">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="far fa-star"></i> (0)
                                </div>
                                <p class="features"><?php echo (int)$property['bedrooms']; ?> bedrooms | <?php echo (int)$property['bathrooms']; ?> bathrooms</p>
                                <a href="property_details.php?id=<?php echo $property['id']; ?>" class="btn btn-primary btn-sm">View Details</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <div class="text-center mt-4">
            <a href="properties.php?type=apartment" class="btn show-more-btn">Show more...</a>
        </div>
    </div>

    <!-- Recent Full Houses for Rent -->
    <div class="container my-5">
        <h2 class="mb-4">Recent Full Houses for Rent</h2>
        <div class="row">
            <?php if (empty($recent_houses_rent)): ?>
                <div class="col-12"><p class="text-muted">No houses for rent found.</p></div>
            <?php else: ?>
                <?php foreach ($recent_houses_rent as $property): ?>
                    <div class="col-md-3">
                        <div class="property-card">
                            <?php if (!empty($property['image_path'])): ?>
                                <img src="<?= htmlspecialchars($property['image_path']) ?>" class="img-fluid" alt="House Rent" onerror="this.src='assets/images/no-image.jpg'">
                            <?php else: ?>
                                <img src="assets/images/no-image.jpg" class="img-fluid" alt="No Image">
                            <?php endif; ?>
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <h5 class="card-title mb-0"><?php echo htmlspecialchars($property['title']); ?></h5>
                                    <span class="badge bg-primary"><?= ucfirst(htmlspecialchars($property['type'])) ?></span>
                                </div>
                                <p class="location"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($property['location']); ?></p>
                                <p class="price">Rs. <?php echo number_format($property['price']); ?><span class="text-muted">/<?php echo htmlspecialchars($property['price_type']); ?></span></p>
                                <div class="stars mb-2">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="far fa-star"></i> (0)
                                </div>
                                <p class="features"><?php echo (int)$property['bedrooms']; ?> bedrooms | <?php echo (int)$property['bathrooms']; ?> bathrooms</p>
                                <a href="property_details.php?id=<?php echo $property['id']; ?>" class="btn btn-primary btn-sm">View Details</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <div class="text-center mt-4">
            <a href="properties.php?type=house_rent" class="btn show-more-btn">Show more...</a>
        </div>
    </div>

    <!-- Recent Houses for Sale -->
    <div class="container my-5">
        <h2 class="mb-4">Recent Houses for Sale</h2>
        <div class="row">
            <?php if (empty($recent_houses_sale)): ?>
                <div class="col-12"><p class="text-muted">No houses for sale found.</p></div>
            <?php else: ?>
                <?php foreach ($recent_houses_sale as $property): ?>
                    <div class="col-md-3">
                        <div class="property-card">
                            <?php if (!empty($property['image_path'])): ?>
                                <img src="<?= htmlspecialchars($property['image_path']) ?>" class="img-fluid" alt="House Sale" onerror="this.src='assets/images/no-image.jpg'">
                            <?php else: ?>
                                <img src="assets/images/no-image.jpg" class="img-fluid" alt="No Image">
                            <?php endif; ?>
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <h5 class="card-title mb-0"><?php echo htmlspecialchars($property['title']); ?></h5>
                                    <span class="badge bg-primary"><?= ucfirst(htmlspecialchars($property['type'])) ?></span>
                                </div>
                                <p class="location"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($property['location']); ?></p>
                                <p class="price">Rs. <?php echo number_format($property['price']); ?><span class="text-muted">/<?php echo htmlspecialchars($property['price_type']); ?></span></p>
                                <div class="stars mb-2">
                                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="far fa-star"></i> (0)
                                </div>
                                <p class="features"><?php echo (int)$property['bedrooms']; ?> bedrooms | <?php echo (int)$property['bathrooms']; ?> bathrooms</p>
                                <a href="property_details.php?id=<?php echo $property['id']; ?>" class="btn btn-primary btn-sm">View Details</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <div class="text-center mt-4">
            <a href="properties.php?type=house_sale" class="btn show-more-btn">Show more...</a>
        </div>
    </div>

    <!-- Call to Action Section -->
    <div class="container my-5 cta-section">
        <h2 class="mb-3">Are you a property owner?</h2>
        <p class="lead">Post your property now and reach thousands of potential guests!</p>
        <a href="user/add_property.php" class="btn btn-primary">Add your place</a>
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

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Custom JS -->
    <script src="assets/js/main.js"></script>
</body>
</html> 