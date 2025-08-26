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

// Handle review actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'approve_review':
                $review_id = $_POST['review_id'];
                $stmt = $db->prepare("UPDATE reviews SET is_approved = 1 WHERE id = :review_id");
                $stmt->bindParam(':review_id', $review_id);
                
                if ($stmt->execute()) {
                    $message = "Review approved successfully!";
                } else {
                    $error = "Error approving review!";
                }
                break;
                
            case 'delete_review':
                $review_id = $_POST['review_id'];
                $stmt = $db->prepare("DELETE FROM reviews WHERE id = :review_id");
                $stmt->bindParam(':review_id', $review_id);
                
                if ($stmt->execute()) {
                    $message = "Review deleted successfully!";
                } else {
                    $error = "Error deleting review!";
                }
                break;
        }
    }
}

// Get reviews with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_rating = isset($_GET['filter_rating']) ? $_GET['filter_rating'] : '';
$filter_status = isset($_GET['filter_status']) ? $_GET['filter_status'] : '';

// Build query
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(p.title LIKE :search OR u.full_name LIKE :search OR r.title LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($filter_rating)) {
    $where_conditions[] = "r.rating = :filter_rating";
    $params[':filter_rating'] = $filter_rating;
}

if (!empty($filter_status)) {
    if ($filter_status === 'pending') {
        $where_conditions[] = "r.is_approved = 0";
    } elseif ($filter_status === 'approved') {
        $where_conditions[] = "r.is_approved = 1";
    }
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count
$count_query = "
    SELECT COUNT(*) 
    FROM reviews r 
    JOIN properties p ON r.property_id = p.id 
    JOIN users u ON r.user_id = u.id 
    $where_clause
";
$count_stmt = $db->prepare($count_query);
foreach ($params as $key => $value) {
    $count_stmt->bindValue($key, $value);
}
$count_stmt->execute();
$total_reviews = $count_stmt->fetchColumn();
$total_pages = ceil($total_reviews / $limit);

// Get reviews
$query = "
    SELECT r.*, p.title as property_title, u.full_name as reviewer_name, u.email as reviewer_email
    FROM reviews r 
    JOIN properties p ON r.property_id = p.id 
    JOIN users u ON r.user_id = u.id 
    $where_clause 
    ORDER BY r.created_at DESC 
    LIMIT :limit OFFSET :offset
";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_reviews,
        AVG(rating) as avg_rating,
        SUM(CASE WHEN is_approved = 0 THEN 1 ELSE 0 END) as pending_reviews,
        SUM(CASE WHEN is_approved = 1 THEN 1 ELSE 0 END) as approved_reviews
    FROM reviews
";
$stats_stmt = $db->query($stats_query);
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Reviews - Admin Dashboard</title>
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
        .stats-card {
            transition: transform 0.2s;
        }
        .stats-card:hover {
            transform: translateY(-2px);
        }
        .star-rating {
            color: #ffc107;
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
                    <h1>Manage Reviews</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo $message; ?></div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-xl-3 col-md-6 mb-3">
                        <div class="card stats-card border-left-primary shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Reviews</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_reviews']; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-star fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6 mb-3">
                        <div class="card stats-card border-left-success shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Average Rating</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['avg_rating'], 1); ?>/5</div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-star-half-alt fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6 mb-3">
                        <div class="card stats-card border-left-warning shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Pending</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['pending_reviews']; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-clock fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-3 col-md-6 mb-3">
                        <div class="card stats-card border-left-info shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Approved</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['approved_reviews']; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-check-circle fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Search and Filter -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="search" placeholder="Search reviews..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="filter_rating">
                                    <option value="">All Ratings</option>
                                    <option value="5" <?php echo $filter_rating === '5' ? 'selected' : ''; ?>>5 Stars</option>
                                    <option value="4" <?php echo $filter_rating === '4' ? 'selected' : ''; ?>>4 Stars</option>
                                    <option value="3" <?php echo $filter_rating === '3' ? 'selected' : ''; ?>>3 Stars</option>
                                    <option value="2" <?php echo $filter_rating === '2' ? 'selected' : ''; ?>>2 Stars</option>
                                    <option value="1" <?php echo $filter_rating === '1' ? 'selected' : ''; ?>>1 Star</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <select class="form-select" name="filter_status">
                                    <option value="">All Status</option>
                                    <option value="pending" <?php echo $filter_status === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="approved" <?php echo $filter_status === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">Filter</button>
                            </div>
                            <div class="col-md-2">
                                <a href="reviews.php" class="btn btn-secondary w-100">Clear</a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Reviews Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Reviews (<?php echo $total_reviews; ?> total)</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Property</th>
                                        <th>Reviewer</th>
                                        <th>Rating</th>
                                        <th>Title</th>
                                        <th>Comment</th>
                                        <th>Status</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($reviews as $review): ?>
                                        <tr>
                                            <td><?php echo $review['id']; ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($review['property_title']); ?></strong>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($review['reviewer_name']); ?>
                                                <br>
                                                <small class="text-muted"><?php echo htmlspecialchars($review['reviewer_email']); ?></small>
                                            </td>
                                            <td>
                                                <div class="star-rating">
                                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                                        <i class="fas fa-star<?php echo $i <= $review['rating'] ? '' : '-o'; ?>"></i>
                                                    <?php endfor; ?>
                                                </div>
                                                <small class="text-muted"><?php echo $review['rating']; ?>/5</small>
                                            </td>
                                            <td><?php echo htmlspecialchars($review['title'] ?? '-'); ?></td>
                                            <td>
                                                <div style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" 
                                                     title="<?php echo htmlspecialchars($review['comment']); ?>">
                                                    <?php echo htmlspecialchars($review['comment']); ?>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if ($review['is_approved']): ?>
                                                    <span class="badge bg-success">Approved</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Pending</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo date('M j, Y', strtotime($review['created_at'])); ?></td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <?php if (!$review['is_approved']): ?>
                                                        <button class="btn btn-sm btn-success" onclick="approveReview(<?php echo $review['id']; ?>)">
                                                            <i class="fas fa-check"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <button class="btn btn-sm btn-danger" onclick="deleteReview(<?php echo $review['id']; ?>)">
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
                                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&filter_rating=<?php echo urlencode($filter_rating); ?>&filter_status=<?php echo urlencode($filter_status); ?>">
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
    <form id="approveReviewForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="approve_review">
        <input type="hidden" name="review_id" id="approve_review_id">
    </form>

    <form id="deleteReviewForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete_review">
        <input type="hidden" name="review_id" id="delete_review_id">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function approveReview(reviewId) {
            if (confirm('Are you sure you want to approve this review?')) {
                document.getElementById('approve_review_id').value = reviewId;
                document.getElementById('approveReviewForm').submit();
            }
        }

        function deleteReview(reviewId) {
            if (confirm('Are you sure you want to delete this review? This action cannot be undone.')) {
                document.getElementById('delete_review_id').value = reviewId;
                document.getElementById('deleteReviewForm').submit();
            }
        }
    </script>
</body>
</html> 