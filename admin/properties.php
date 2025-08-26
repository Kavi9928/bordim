<?php
session_start();
require_once '../config/database.php';

// Redirect to login if not logged in or not an admin
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'admin') {
    header("Location: ../user/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$message = '';
$error = '';

// Handle property actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'approve_property':
                $property_id = $_POST['property_id'];
                $stmt = $db->prepare("UPDATE properties SET is_approved = 1 WHERE id = :property_id");
                $stmt->bindParam(':property_id', $property_id);
                
                if ($stmt->execute()) {
                    $message = "Property approved successfully!";
                } else {
                    $error = "Error approving property!";
                }
                break;
                
            case 'reject_property':
                $property_id = $_POST['property_id'];
                $stmt = $db->prepare("DELETE FROM properties WHERE id = :property_id");
                $stmt->bindParam(':property_id', $property_id);
                
                if ($stmt->execute()) {
                    $message = "Property rejected and deleted!";
                } else {
                    $error = "Error rejecting property!";
                }
                break;
                
            case 'toggle_featured':
                $property_id = $_POST['property_id'];
                $is_featured = $_POST['is_featured'];
                $stmt = $db->prepare("UPDATE properties SET is_featured = :is_featured WHERE id = :property_id");
                $stmt->bindParam(':is_featured', $is_featured);
                $stmt->bindParam(':property_id', $property_id);
                
                if ($stmt->execute()) {
                    $message = "Property featured status updated!";
                } else {
                    $error = "Error updating property!";
                }
                break;
                
            case 'delete_property':
                $property_id = $_POST['property_id'];
                $stmt = $db->prepare("DELETE FROM properties WHERE id = :property_id");
                $stmt->bindParam(':property_id', $property_id);
                
                if ($stmt->execute()) {
                    $message = "Property deleted successfully!";
                } else {
                    $error = "Error deleting property!";
                }
                break;
        }
    }
}

// Get properties with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_status = isset($_GET['filter_status']) ? $_GET['filter_status'] : '';
$filter_type = isset($_GET['filter_type']) ? $_GET['filter_type'] : '';

// Build query
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(p.title LIKE :search OR p.location LIKE :search OR p.city LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($filter_status)) {
    if ($filter_status === 'pending') {
        $where_conditions[] = "p.is_approved = 0";
    } elseif ($filter_status === 'approved') {
        $where_conditions[] = "p.is_approved = 1";
    }
}

if (!empty($filter_type)) {
    $where_conditions[] = "p.type = :filter_type";
    $params[':filter_type'] = $filter_type;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count
$count_query = "SELECT COUNT(*) FROM properties p $where_clause";
$count_stmt = $db->prepare($count_query);
foreach ($params as $key => $value) {
    $count_stmt->bindValue($key, $value);
}
$count_stmt->execute();
$total_properties = $count_stmt->fetchColumn();
$total_pages = ceil($total_properties / $limit);

// Get properties
$query = "
    SELECT p.*, u.full_name as landlord_name, pc.name as category_name,
           CASE WHEN p.image_path IS NOT NULL THEN 1 ELSE 0 END as image_count,
           (SELECT COUNT(*) FROM bookings WHERE property_id = p.id) as booking_count
    FROM properties p 
    LEFT JOIN users u ON p.landlord_id = u.id 
    LEFT JOIN property_categories pc ON p.category_id = pc.id 
    $where_clause 
    ORDER BY p.created_at DESC 
    LIMIT :limit OFFSET :offset
";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$properties = $stmt->fetchAll(PDO::FETCH_ASSOC);

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Properties - Admin Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link href="../assets/css/style.css" rel="stylesheet">
    <link href="../assets/css/admin_sidebar.css" rel="stylesheet">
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
        .property-image {
            width: 80px;
            height: 60px;
            object-fit: cover;
            border-radius: 5px;
        }
    </style>
</head>
<body>
    <!-- Top Header Bar -->
    <div class="top-header-bar d-flex justify-content-between align-items-center px-4">
        <div class="d-flex align-items-center">
            <a class="navbar-brand me-3" href="../index.php">
                <img src="../assets/images/logo.png" alt="Bordima.lk" height="30" class="me-2">Bordima.lk
            </a>
        </div>
        <div class="d-flex align-items-center">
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
            <div class="sidebar-bottom">
                <a class="btn" href="../user/logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content flex-grow-1" style="margin-top: 60px;">
            <div class="container-fluid p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1>Manage Properties</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo $message; ?></div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <!-- Search and Filter -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="search" placeholder="Search properties..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="filter_status">
                                    <option value="">All Status</option>
                                    <option value="pending" <?php echo $filter_status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="approved" <?php echo $filter_status === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="filter_type">
                                    <option value="">All Types</option>
                                    <option value="room" <?php echo $filter_type === 'room' ? 'selected' : ''; ?>>Room</option>
                                    <option value="house" <?php echo $filter_type === 'house' ? 'selected' : ''; ?>>House</option>
                                    <option value="apartment" <?php echo $filter_type === 'apartment' ? 'selected' : ''; ?>>Apartment</option>
                                    <option value="annex" <?php echo $filter_type === 'annex' ? 'selected' : ''; ?>>Annex</option>
                                    <option value="bungalow" <?php echo $filter_type === 'bungalow' ? 'selected' : ''; ?>>Bungalow</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">Filter</button>
                            </div>
                            <div class="col-md-2">
                                <a href="properties.php" class="btn btn-secondary w-100">Clear</a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Properties Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Properties (<?php echo $total_properties; ?> total)</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Image</th>
                                        <th>Title</th>
                                        <th>Landlord</th>
                                        <th>Type</th>
                                        <th>Location</th>
                                        <th>Price</th>
                                        <th>Status</th>
                                        <th>Featured</th>
                                        <th>Stats</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($properties as $property): ?>
                                        <tr>
                                            <td><?php echo $property['id']; ?></td>
                                            <td>
                                                <?php if (!empty($property['image_path'])): ?>
                                                    <img src="../<?php echo htmlspecialchars($property['image_path']); ?>" 
                                                         alt="Property" class="property-image" 
                                                         onerror="this.src='../assets/images/no-image.jpg'">
                                                <?php else: ?>
                                                    <img src="../assets/images/no-image.jpg" alt="No Image" class="property-image">
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($property['title']); ?></strong>
                                                <br>
                                                <small class="text-muted"><?php echo htmlspecialchars($property['category_name'] ?? 'Uncategorized'); ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars($property['landlord_name']); ?></td>
                                            <td>
                                                <span class="badge bg-info"><?php echo ucfirst($property['type']); ?></span>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($property['city']); ?>
                                                <br>
                                                <small class="text-muted"><?php echo htmlspecialchars($property['location']); ?></small>
                                            </td>
                                            <td>
                                                <strong>Rs. <?php echo number_format($property['price'], 2); ?></strong>
                                                <br>
                                                <small class="text-muted"><?php echo ucfirst($property['price_type']); ?></small>
                                            </td>
                                            <td>
                                                <?php if ($property['is_approved']): ?>
                                                    <span class="badge bg-success">Approved</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Pending</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($property['is_featured']): ?>
                                                    <span class="badge bg-primary">Featured</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Regular</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <small>
                                                    <i class="fas fa-eye"></i> <?php echo $property['views_count']; ?> views<br>
                                                    <i class="fas fa-calendar"></i> <?php echo $property['booking_count']; ?> bookings
                                                </small>
                                            </td>
                                            <td><?php echo date('M j, Y', strtotime($property['created_at'])); ?></td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <a href="../property_details.php?id=<?php echo $property['id']; ?>" 
                                                       class="btn btn-sm btn-info" target="_blank">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    
                                                    <?php if (!$property['is_approved']): ?>
                                                        <button class="btn btn-sm btn-success" onclick="approveProperty(<?php echo $property['id']; ?>)">
                                                            <i class="fas fa-check"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-danger" onclick="rejectProperty(<?php echo $property['id']; ?>)">
                                                            <i class="fas fa-times"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    
                                                    <button class="btn btn-sm btn-<?php echo $property['is_featured'] ? 'warning' : 'primary'; ?>" 
                                                            onclick="toggleFeatured(<?php echo $property['id']; ?>, <?php echo $property['is_featured'] ? 0 : 1; ?>)">
                                                        <i class="fas fa-star"></i>
                                                    </button>
                                                    
                                                    <button class="btn btn-sm btn-danger" onclick="deleteProperty(<?php echo $property['id']; ?>)">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination -->
                        <?php if ($total_pages > 1): ?>
                            <nav>
                                <ul class="pagination justify-content-center">
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&filter_status=<?php echo urlencode($filter_status); ?>&filter_type=<?php echo urlencode($filter_type); ?>">
                                                <?php echo $i; ?>
                                            </a>
                                        </li>
                                    <?php endfor; ?>
                                </ul>
                            </nav>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Action Forms -->
    <form id="approvePropertyForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="approve_property">
        <input type="hidden" name="property_id" id="approve_property_id">
    </form>

    <form id="rejectPropertyForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="reject_property">
        <input type="hidden" name="property_id" id="reject_property_id">
    </form>

    <form id="toggleFeaturedForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="toggle_featured">
        <input type="hidden" name="property_id" id="toggle_property_id">
        <input type="hidden" name="is_featured" id="toggle_is_featured">
    </form>

    <form id="deletePropertyForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete_property">
        <input type="hidden" name="property_id" id="delete_property_id">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function approveProperty(propertyId) {
            if (confirm('Are you sure you want to approve this property?')) {
                document.getElementById('approve_property_id').value = propertyId;
                document.getElementById('approvePropertyForm').submit();
            }
        }

        function rejectProperty(propertyId) {
            if (confirm('Are you sure you want to reject and delete this property? This action cannot be undone.')) {
                document.getElementById('reject_property_id').value = propertyId;
                document.getElementById('rejectPropertyForm').submit();
            }
        }

        function toggleFeatured(propertyId, isFeatured) {
            const action = isFeatured ? 'feature' : 'unfeature';
            if (confirm(`Are you sure you want to ${action} this property?`)) {
                document.getElementById('toggle_property_id').value = propertyId;
                document.getElementById('toggle_is_featured').value = isFeatured;
                document.getElementById('toggleFeaturedForm').submit();
            }
        }

        function deleteProperty(propertyId) {
            if (confirm('Are you sure you want to delete this property? This action cannot be undone.')) {
                document.getElementById('delete_property_id').value = propertyId;
                document.getElementById('deletePropertyForm').submit();
            }
        }
    </script>
</body>
</html> 