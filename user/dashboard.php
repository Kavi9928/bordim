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
$current_page = basename($_SERVER['PHP_SELF']);

// You can fetch user specific data here
$database = new Database();
$db = $database->getConnection();

// Check if database connection is successful
if (!$db) {
    die("Database connection failed. Please run setup_database.php first.");
}

// Get unread notification count (placeholder for future implementation)
$unread_notifications = 0;

try {
    $stmt = $db->prepare("SELECT full_name, user_type, email, avatar_url FROM users WHERE id = :user_id");
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Error fetching user data: " . $e->getMessage() . ". Please run setup_database.php first.");
}

// Fetch user's properties if landlord
$properties = [];
if ($user_type === 'landlord' || $user_type === 'admin') {
    try {
        $stmt = $db->prepare("SELECT id, title, price, location, is_approved, is_available, created_at FROM properties WHERE landlord_id = :landlord_id ORDER BY created_at DESC LIMIT 5");
        $stmt->bindParam(':landlord_id', $user_id);
        $stmt->execute();
        $properties = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // If table doesn't exist, just continue with empty properties array
        $properties = [];
    }
}

// Fetch messages for landlord
$messages = [];
if ($user_type === 'landlord' || $user_type === 'admin') {
    try {
        $stmt = $db->prepare("
            SELECT m.*, p.title as property_title, u.full_name as sender_name, u.email as sender_email
            FROM messages m 
            JOIN properties p ON m.property_id = p.id 
            JOIN users u ON m.sender_id = u.id 
            WHERE m.receiver_id = :landlord_id 
            ORDER BY m.created_at DESC 
            LIMIT 5
        ");
        $stmt->bindParam(':landlord_id', $user_id);
        $stmt->execute();
        $messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // If table doesn't exist, just continue with empty messages array
        $messages = [];
    }
}

// Fetch notifications for landlord
$notifications = [];
if ($user_type === 'landlord' || $user_type === 'admin') {
    try {
        $stmt = $db->prepare("
            SELECT * FROM notifications 
            WHERE user_id = :user_id 
            ORDER BY created_at DESC 
            LIMIT 5
        ");
        $stmt->bindParam(':user_id', $user_id);
        $stmt->execute();
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // If table doesn't exist, just continue with empty notifications array
        $notifications = [];
    }
}

// Fetch user's bookings if tenant
$bookings = [];
if ($user_type === 'tenant') {
    try {
        $stmt = $db->prepare("SELECT b.id, b.start_date, b.end_date, b.status, b.total_amount, p.title FROM bookings b JOIN properties p ON b.property_id = p.id WHERE b.tenant_id = :tenant_id ORDER BY b.created_at DESC LIMIT 5");
        $stmt->bindParam(':tenant_id', $user_id);
        $stmt->execute();
        $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // If table doesn't exist, just continue with empty bookings array
        $bookings = [];
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard - Bordim</title>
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
            <?php if (
                $user_type === 'landlord'
            ): ?>
                <a class="btn btn-info me-2" href="add_property.php">Add your place <i class="fas fa-plus"></i></a>
            <?php endif; ?>
            <a class="btn btn-danger me-2" href="logout.php">Logout <i class="fas fa-sign-out-alt"></i></a>
        </div>
    </div>

    <div class="d-flex">
        <!-- Sidebar -->
        <div class="sidebar" style="min-width:250px;background:linear-gradient(90deg,#43cea2 0%,#185a9d 100%);color:#fff;min-height:100vh;box-shadow:2px 0 12px rgba(30,64,175,0.08);border-top-right-radius:18px;border-bottom-right-radius:18px;">
            <div class="sidebar-title" style="font-size:1.5rem;font-weight:bold;letter-spacing:1px;color:#fff;text-align:center;padding:28px 0 18px 0;margin-bottom:0;">Dashboard</div>
            <nav class="nav flex-column" style="gap:2px;padding:0 0.5rem;">
                <?php if (
                    $user_type === 'landlord'
                ): ?>
                    <a class="nav-link" style="color:#fff;padding:13px 24px;border-radius:8px 0 0 8px;margin:2px 0;font-size:1rem;font-weight:500;" href="../index.php"><i class="fas fa-home"></i> Home</a>
                    <a class="nav-link" style="color:#fff;padding:13px 24px;border-radius:8px 0 0 8px;margin:2px 0;font-size:1rem;font-weight:500;" href="add_property.php"><i class="fas fa-plus-circle"></i> Add New Property</a>
                    <a class="nav-link" style="color:#fff;padding:13px 24px;border-radius:8px 0 0 8px;margin:2px 0;font-size:1rem;font-weight:500;" href="my_properties.php"><i class="fas fa-home"></i> My Properties</a>
                    <a class="nav-link" style="color:#fff;padding:13px 24px;border-radius:8px 0 0 8px;margin:2px 0;font-size:1rem;font-weight:500;" href="../about.php"><i class="fas fa-info-circle"></i> About</a>
                    <a class="nav-link" style="color:#fff;padding:13px 24px;border-radius:8px 0 0 8px;margin:2px 0;font-size:1rem;font-weight:500;" href="../contact.php"><i class="fas fa-envelope"></i> Contact</a>
                <?php else: ?>
                    <a class="nav-link" style="color:#fff;padding:13px 24px;border-radius:8px 0 0 8px;margin:2px 0;font-size:1rem;font-weight:500;" href="../index.php"><i class="fas fa-home"></i> Home</a>
                    <a class="nav-link" style="color:#fff;padding:13px 24px;border-radius:8px 0 0 8px;margin:2px 0;font-size:1rem;font-weight:500;" href="../properties.php"><i class="fas fa-search"></i> Browse Properties</a>
                    <a class="nav-link" style="color:#fff;padding:13px 24px;border-radius:8px 0 0 8px;margin:2px 0;font-size:1rem;font-weight:500;" href="../about.php"><i class="fas fa-info-circle"></i> About</a>
                    <a class="nav-link" style="color:#fff;padding:13px 24px;border-radius:8px 0 0 8px;margin:2px 0;font-size:1rem;font-weight:500;" href="../contact.php"><i class="fas fa-envelope"></i> Contact</a>
                <?php endif; ?>
            </nav>
        </div>
        <!-- Main Content -->
        <div class="flex-grow-1">
            <div class="container-fluid my-5">
                <div class="row">
                    <div class="col-md-12 text-center">
                        <h1 class="mb-4">Welcome, <?php echo htmlspecialchars($user['full_name']); ?>!</h1>
                        <p class="lead">This is your <?php echo htmlspecialchars($user['user_type']); ?> dashboard.</p>
                    </div>
                </div>

                <!-- Recent Activity -->
                <div class="row justify-content-center">
                    <div class="col-md-7 col-lg-6">
                        <?php if ($user_type === 'landlord'): ?>
                            <!-- Landlord Profile Card -->
                            <div class="dashboard-profile-card">
                                <div class="avatar">
                                    <?php if (!empty($user['avatar_url'])): ?>
                                        <img src="<?php echo htmlspecialchars($user['avatar_url']); ?>" alt="Avatar" width="90" height="90">
                                    <?php else: ?>
                                        <i class="fas fa-user"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="name"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                <div class="email"><?php echo htmlspecialchars($user['email']); ?></div>
                                <a href="profile.php" class="btn btn-outline-primary w-100 btn-edit-profile">
                                    <i class="fas fa-user-edit me-1"></i> Edit Profile
                                </a>
                            </div>
                        <?php else: ?>
                            <!-- Tenant Profile Card -->
                            <div class="dashboard-profile-card">
                                <div class="avatar">
                                    <?php if (!empty($user['avatar_url'])): ?>
                                        <img src="<?php echo htmlspecialchars($user['avatar_url']); ?>" alt="Avatar" width="90" height="90">
                                    <?php else: ?>
                                        <i class="fas fa-user"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="name"><?php echo htmlspecialchars($user['full_name']); ?></div>
                                <div class="email"><?php echo htmlspecialchars($user['email']); ?></div>
                                <a href="profile.php" class="btn btn-outline-primary w-100 btn-edit-profile">
                                    <i class="fas fa-user-edit me-1"></i> Edit Profile
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Data Table -->
                <div class="row justify-content-center mt-4">
                    <div class="col-md-10">
                        <?php if ($user_type === 'landlord'): ?>
                            <!-- My Recent Properties Table -->
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0"><i class="fas fa-home"></i> My Recent Properties</h5>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($properties)): ?>
                                        <p class="text-muted">No properties added yet. <a href="add_property.php">Add your first property</a></p>
                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="table table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Title</th>
                                                        <th>Location</th>
                                                        <th>Price</th>
                                                        <th>Status</th>
                                                        <th>Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($properties as $property): ?>
                                                        <tr>
                                                            <td><?php echo htmlspecialchars($property['title']); ?></td>
                                                            <td><?php echo htmlspecialchars($property['location']); ?></td>
                                                            <td>Rs. <?php echo number_format($property['price']); ?></td>
                                                            <td>
                                                                <?php if ($property['is_approved']): ?>
                                                                    <span class="badge bg-success">Approved</span>
                                                                <?php else: ?>
                                                                    <span class="badge bg-warning">Pending</span>
                                                                <?php endif; ?>
                                                                <?php if ($property['is_available']): ?>
                                                                    <span class="badge bg-info">Available</span>
                                                                <?php else: ?>
                                                                    <span class="badge bg-secondary">Not Available</span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td>
                                                                <a href="edit_property.php?id=<?php echo $property['id']; ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                                                                <a href="../properties.php?id=<?php echo $property['id']; ?>" class="btn btn-sm btn-outline-info">View</a>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        <div class="text-center mt-3">
                                            <a href="my_properties.php" class="btn btn-primary">View All Properties</a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <!-- My Recent Bookings Table -->
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0"><i class="fas fa-calendar-alt"></i> My Recent Bookings</h5>
                                </div>
                                <div class="card-body">
                                    <?php if (empty($bookings)): ?>
                                        <p class="text-muted">No bookings yet. <a href="../properties.php">Browse properties</a> to make your first booking.</p>
                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="table table-hover">
                                                <thead>
                                                    <tr>
                                                        <th>Property</th>
                                                        <th>Dates</th>
                                                        <th>Amount</th>
                                                        <th>Status</th>
                                                        <th>Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($bookings as $booking): ?>
                                                        <tr>
                                                            <td><?php echo htmlspecialchars($booking['title']); ?></td>
                                                            <td>
                                                                <?php echo date('M d', strtotime($booking['start_date'])); ?> -
                                                                <?php echo date('M d, Y', strtotime($booking['end_date'])); ?>
                                                            </td>
                                                            <td>Rs. <?php echo number_format($booking['total_amount']); ?></td>
                                                            <td>
                                                                <?php
                                                                $status_class = '';
                                                                switch ($booking['status']) {
                                                                    case 'pending': $status_class = 'bg-warning'; break;
                                                                    case 'approved': $status_class = 'bg-success'; break;
                                                                    case 'rejected': $status_class = 'bg-danger'; break;
                                                                    case 'cancelled': $status_class = 'bg-secondary'; break;
                                                                    case 'completed': $status_class = 'bg-info'; break;
                                                                }
                                                                ?>
                                                                <span class="badge <?php echo $status_class; ?>"><?php echo ucfirst($booking['status']); ?></span>
                                                            </td>
                                                            <td>
                                                                <a href="view_booking.php?id=<?php echo $booking['id']; ?>" class="btn btn-sm btn-outline-info">View</a>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                        <div class="text-center mt-3">
                                            <a href="my_bookings.php" class="btn btn-primary">View All Bookings</a>
                                        </div>
                                    <?php endif; ?>
                                </div>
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