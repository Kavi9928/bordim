<?php
session_start();
require_once '../config/database.php';

// Redirect to login if not logged in or not admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: ../user/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$current_page = basename($_SERVER['PHP_SELF']);

$database = new Database();
$db = $database->getConnection();

// Check if database connection is successful
if (!$db) {
    die("Database connection failed. Please run setup_database.php first.");
}

// Get admin user info
$stmt = $db->prepare("SELECT full_name FROM users WHERE id = :user_id");
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Get dashboard statistics
try {
    // Total users
    $stmt = $db->query("SELECT COUNT(*) as total_users FROM users WHERE user_type != 'admin'");
    $total_users = $stmt->fetch(PDO::FETCH_ASSOC)['total_users'];
    
    // Total properties
    $stmt = $db->query("SELECT COUNT(*) as total_properties FROM properties");
    $total_properties = $stmt->fetch(PDO::FETCH_ASSOC)['total_properties'];
    
    // Pending properties
    $stmt = $db->query("SELECT COUNT(*) as pending_properties FROM properties WHERE is_approved = 0");
    $pending_properties = $stmt->fetch(PDO::FETCH_ASSOC)['pending_properties'];
    
    // Total bookings
    $stmt = $db->query("SELECT COUNT(*) as total_bookings FROM bookings");
    $total_bookings = $stmt->fetch(PDO::FETCH_ASSOC)['total_bookings'];
    
    // Pending bookings
    $stmt = $db->query("SELECT COUNT(*) as pending_bookings FROM bookings WHERE status = 'pending'");
    $pending_bookings = $stmt->fetch(PDO::FETCH_ASSOC)['pending_bookings'];
    
    // Total revenue
    $stmt = $db->query("SELECT SUM(total_amount) as total_revenue FROM bookings WHERE status = 'completed'");
    $total_revenue = $stmt->fetch(PDO::FETCH_ASSOC)['total_revenue'] ?? 0;
    
    // New inquiries
    $stmt = $db->query("SELECT COUNT(*) as new_inquiries FROM contact_inquiries WHERE status = 'new'");
    $new_inquiries = $stmt->fetch(PDO::FETCH_ASSOC)['new_inquiries'];
    
    // Recent activities
    $stmt = $db->query("
        SELECT 'property' as type, p.title, p.created_at, u.full_name as user_name
        FROM properties p 
        JOIN users u ON p.landlord_id = u.id 
        ORDER BY p.created_at DESC 
        LIMIT 5
    ");
    $recent_properties = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $stmt = $db->query("
        SELECT 'booking' as type, b.id, p.title as property_title, u.full_name as tenant_name, b.created_at
        FROM bookings b 
        JOIN properties p ON b.property_id = p.id 
        JOIN users u ON b.tenant_id = u.id 
        ORDER BY b.created_at DESC 
        LIMIT 5
    ");
    $recent_bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    // Handle database errors gracefully
    $error_message = "Database error: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        :root {
            --primary: #22223B;
            --background: #F8F9FA;
            --surface: #FFFFFF;
            --text: #22223B;
            --button-gradient-from: #43cea2;
            --button-gradient-to: #185a9d;
            --button-gradient: linear-gradient(90deg, #43cea2 0%, #185a9d 100%);
            --button-gradient-hover: linear-gradient(90deg, #185a9d 0%, #43cea2 100%);
        }
        .stats-card {
            transition: transform 0.2s;
            min-height: 120px;
            margin-bottom: 0 !important;
        }
        .stats-card:hover {
            transform: translateY(-2px);
        }
        .activity-item {
            border-left: 2px solid #007bff;
            padding-left: 10px;
            margin-bottom: 16px;
        }
        .sidebar {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 100vh;
            width: 250px;
            background: var(--button-gradient);
            color: #fff;
            box-shadow: 2px 0 12px rgba(30,64,175,0.08);
            border-top-right-radius: 18px;
            border-bottom-right-radius: 18px;
            padding: 0;
        }
        .sidebar .sidebar-title {
            font-size: 1.5rem;
            font-weight: bold;
            letter-spacing: 1px;
            color: #fff;
            text-align: center;
            padding: 28px 0 18px 0;
            margin-bottom: 0;
        }
        .sidebar .nav {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            gap: 2px;
            padding: 0 0.5rem;
        }
        .sidebar .nav-link {
            color: #fff;
            padding: 13px 24px;
            border-radius: 8px 0 0 8px;
            margin: 2px 0;
            border: none;
            font-size: 1rem;
            font-weight: 500;
            transition: background 0.18s, color 0.18s;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            background: var(--button-gradient-hover);
            color: #43cea2;
            font-weight: 600;
        }
        .sidebar-bottom {
            padding: 1.5rem 0 1.2rem 0;
            text-align: center;
        }
        .sidebar-bottom .btn {
            background: #fff;
            color: var(--button-gradient-to) !important;
            border: none;
            font-weight: 600;
            border-radius: 20px;
            padding: 8px 24px;
            box-shadow: 0 2px 8px rgba(67,206,162,0.08);
            transition: background 0.3s, color 0.3s;
        }
        .sidebar-bottom .btn:hover {
            background: var(--button-gradient-from);
            color: #fff !important;
        }
        .main-content {
            margin-left: 0;
            background: var(--background);
            min-height: 100vh;
            border-top-left-radius: 18px;
            border-bottom-left-radius: 18px;
            box-shadow: -2px 0 12px rgba(30,64,175,0.04);
            padding-left: 0;
        }
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                border-radius: 0;
            }
            .sidebar {
                border-radius: 0;
                width: 100vw;
                min-height: unset;
            }
        }
        .top-header-bar {
            background: var(--primary);
            border-bottom: 1px solid var(--button-gradient-to);
        }
        .card {
            border: 1px solid #dee2e6;
            box-shadow: 0 1px 3px rgba(0,0,0,0.07);
            margin-bottom: 24px;
            border-radius: 14px;
        }
        .card-header {
            background: #f8f9fa;
            border-bottom: 1px solid #e9ecef;
            border-radius: 14px 14px 0 0;
        }
        .card-body {
            padding: 1.2rem 1.5rem;
        }
        .main-content .container-fluid {
            max-width: 1100px;
            margin: 0 auto;
        }
        .row.mb-4 > [class^="col-"] {
            margin-bottom: 0 !important;
        }
        .quick-actions .btn {
            min-height: 44px;
            font-size: 1rem;
            margin-bottom: 8px;
        }
        .quick-actions .row {
            gap: 0.5rem 0;
        }
        @media (min-width: 992px) {
            .main-content .row.align-items-stretch > .col-lg-6 {
                display: flex;
                flex-direction: column;
            }
            .main-content .card.shadow {
                flex: 1 1 0;
                min-height: 260px;
            }
        }
    </style>
</head>
<body>
    <!-- Top Header Bar -->
    <div class="top-header-bar d-flex justify-content-between align-items-center px-4">
        <div class="d-flex align-items-center">
            <a class="navbar-brand me-3 d-flex flex-column align-items-center" href="../index.php" style="line-height:1;">
                <img src="../assets/images/logo.png" alt="Bordima.lk" height="60" class="mb-1">
                <span style="font-size:1.1rem;font-weight:600;letter-spacing:1px; color:#43cea2;">Bordima.lk</span>
            </a>
            
        </div>
        <div class="d-flex align-items-center">
            <span class="text-white me-3">Welcome, <?php echo htmlspecialchars($user['full_name']); ?></span>
            <a class="btn btn-danger me-2" href="../user/logout.php">Logout <i class="fas fa-sign-out-alt"></i></a>
        </div>
    </div>

    <div class="d-flex">
        <!-- Sidebar -->
        <div class="sidebar">
            <div>
                <div class="sidebar-title">Bordim Admin</div>
                <nav class="nav flex-column">
                    <a class="nav-link<?= $current_page == 'dashboard.php' ? ' active' : '' ?>" href="dashboard.php">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                    <a class="nav-link<?= $current_page == 'users.php' ? ' active' : '' ?>" href="users.php">
                        <i class="fas fa-users"></i> Users
                    </a>
                    <a class="nav-link<?= $current_page == 'properties.php' ? ' active' : '' ?>" href="properties.php">
                        <i class="fas fa-home"></i> Properties
                    </a>
                    <a class="nav-link<?= $current_page == 'reviews.php' ? ' active' : '' ?>" href="reviews.php">
                        <i class="fas fa-star"></i> Reviews
                    </a>
                    <a class="nav-link<?= $current_page == 'inquiries.php' ? ' active' : '' ?>" href="inquiries.php">
                        <i class="fas fa-envelope"></i> Inquiries
                    </a>
                </nav>
            </div>
            <!-- Landlord & Tenant Functions Section -->
            <div class="sidebar-bottom">
                <a class="btn" href="../user/logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content flex-grow-1">
            <div class="container-fluid p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1>Admin Dashboard</h1>
                    <div class="text-muted">Last updated: <?php echo date('F j, Y g:i A'); ?></div>
                </div>

                <?php if (isset($error_message)): ?>
                    <div class="alert alert-danger"><?php echo $error_message; ?></div>
                <?php endif; ?>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card stats-card border-left-primary h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Users</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($total_users ?? 0); ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-users fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card stats-card border-left-success h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Total Properties</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($total_properties ?? 0); ?></div>
                                        <?php if (($pending_properties ?? 0) > 0): ?>
                                            <small class="text-warning"><?php echo $pending_properties; ?> pending approval</small>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-home fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card stats-card border-left-info h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total Bookings</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($total_bookings ?? 0); ?></div>
                                        <?php if (($pending_bookings ?? 0) > 0): ?>
                                            <small class="text-warning"><?php echo $pending_bookings; ?> pending</small>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-calendar-check fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6 mb-4">
                        <div class="card stats-card border-left-warning h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Total Revenue</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800">Rs. <?php echo number_format($total_revenue ?? 0, 2); ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-dollar-sign fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="row mb-4 quick-actions">
                    <div class="col-12">
                        <div class="card shadow">
                            <div class="card-header">
                                <h5 class="mb-0">Quick Actions</h5>
                            </div>
                            <div class="card-body">
                                <div class="row g-2">
                                    <div class="col-md-3">
                                        <a href="properties.php?filter=pending" class="btn btn-warning btn-sm w-100">
                                            <i class="fas fa-clock me-1"></i> Review Pending Properties
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="bookings.php?filter=pending" class="btn btn-info btn-sm w-100">
                                            <i class="fas fa-calendar me-1"></i> Pending Bookings
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="inquiries.php?filter=new" class="btn btn-primary btn-sm w-100">
                                            <i class="fas fa-envelope me-1"></i> New Inquiries (<?php echo $new_inquiries ?? 0; ?>)
                                        </a>
                                    </div>
                                    <div class="col-md-3">
                                        <a href="users.php?action=add" class="btn btn-success btn-sm w-100">
                                            <i class="fas fa-user-plus me-1"></i> Add New User
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Activities -->
                <div class="row align-items-stretch">
                    <div class="col-lg-6 mb-4">
                        <div class="card shadow">
                            <div class="card-header">
                                <h5 class="mb-0">Recent Properties</h5>
                            </div>
                            <div class="card-body">
                                <?php if (!empty($recent_properties)): ?>
                                    <?php foreach ($recent_properties as $property): ?>
                                        <div class="activity-item">
                                            <div class="d-flex justify-content-between">
                                                <div>
                                                    <strong><?php echo htmlspecialchars($property['title']); ?></strong>
                                                    <br>
                                                    <small class="text-muted">by <?php echo htmlspecialchars($property['user_name']); ?></small>
                                                </div>
                                                <small class="text-muted"><?php echo date('M j, Y', strtotime($property['created_at'])); ?></small>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-muted">No recent properties</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6 mb-4">
                        <div class="card shadow">
                            <div class="card-header">
                                <h5 class="mb-0">Recent Bookings</h5>
                            </div>
                            <div class="card-body">
                                <?php if (!empty($recent_bookings)): ?>
                                    <?php foreach ($recent_bookings as $booking): ?>
                                        <div class="activity-item">
                                            <div class="d-flex justify-content-between">
                                                <div>
                                                    <strong><?php echo htmlspecialchars($booking['property_title']); ?></strong>
                                                    <br>
                                                    <small class="text-muted">by <?php echo htmlspecialchars($booking['tenant_name']); ?></small>
                                                </div>
                                                <small class="text-muted"><?php echo date('M j, Y', strtotime($booking['created_at'])); ?></small>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-muted">No recent bookings</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html> 