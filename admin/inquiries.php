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

// Handle inquiry actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_status':
                $inquiry_id = $_POST['inquiry_id'];
                $status = $_POST['status'];
                
                $stmt = $db->prepare("UPDATE contact_inquiries SET status = :status WHERE id = :inquiry_id");
                $stmt->bindParam(':status', $status);
                $stmt->bindParam(':inquiry_id', $inquiry_id);
                
                if ($stmt->execute()) {
                    $message = "Inquiry status updated successfully!";
                } else {
                    $error = "Error updating inquiry status!";
                }
                break;
                
            case 'delete_inquiry':
                $inquiry_id = $_POST['inquiry_id'];
                $stmt = $db->prepare("DELETE FROM contact_inquiries WHERE id = :inquiry_id");
                $stmt->bindParam(':inquiry_id', $inquiry_id);
                
                if ($stmt->execute()) {
                    $message = "Inquiry deleted successfully!";
                } else {
                    $error = "Error deleting inquiry!";
                }
                break;
        }
    }
}

// Get inquiries with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_status = isset($_GET['filter_status']) ? $_GET['filter_status'] : '';

// Build query
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(name LIKE :search OR email LIKE :search OR subject LIKE :search OR message LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($filter_status)) {
    $where_conditions[] = "status = :filter_status";
    $params[':filter_status'] = $filter_status;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count
$count_query = "SELECT COUNT(*) FROM contact_inquiries $where_clause";
$count_stmt = $db->prepare($count_query);
foreach ($params as $key => $value) {
    $count_stmt->bindValue($key, $value);
}
$count_stmt->execute();
$total_inquiries = $count_stmt->fetchColumn();
$total_pages = ceil($total_inquiries / $limit);

// Get inquiries
$query = "SELECT * FROM contact_inquiries $where_clause ORDER BY created_at DESC LIMIT :limit OFFSET :offset";
$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$inquiries = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_inquiries,
        SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END) as new_inquiries,
        SUM(CASE WHEN status = 'read' THEN 1 ELSE 0 END) as read_inquiries,
        SUM(CASE WHEN status = 'replied' THEN 1 ELSE 0 END) as replied_inquiries,
        SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) as closed_inquiries
    FROM contact_inquiries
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
    <title>Manage Inquiries - Admin Dashboard</title>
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
        .message-preview {
            max-width: 300px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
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
                    <h1>Manage Inquiries</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo $message; ?></div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-xl-2 col-md-4 mb-3">
                        <div class="card stats-card border-left-primary shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_inquiries']; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-envelope fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-2 col-md-4 mb-3">
                        <div class="card stats-card border-left-warning shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">New</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['new_inquiries']; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-bell fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-2 col-md-4 mb-3">
                        <div class="card stats-card border-left-info shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Read</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['read_inquiries']; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-eye fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-2 col-md-4 mb-3">
                        <div class="card stats-card border-left-success shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Replied</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['replied_inquiries']; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-reply fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-2 col-md-4 mb-3">
                        <div class="card stats-card border-left-secondary shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">Closed</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['closed_inquiries']; ?></div>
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
                            <div class="col-md-4">
                                <input type="text" class="form-control" name="search" placeholder="Search inquiries..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="filter_status">
                                    <option value="">All Status</option>
                                    <option value="new" <?php echo $filter_status === 'new' ? 'selected' : ''; ?>>New</option>
                                    <option value="read" <?php echo $filter_status === 'read' ? 'selected' : ''; ?>>Read</option>
                                    <option value="replied" <?php echo $filter_status === 'replied' ? 'selected' : ''; ?>>Replied</option>
                                    <option value="closed" <?php echo $filter_status === 'closed' ? 'selected' : ''; ?>>Closed</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">Filter</button>
                            </div>
                            <div class="col-md-2">
                                <a href="inquiries.php" class="btn btn-secondary w-100">Clear</a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Inquiries Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Inquiries (<?php echo $total_inquiries; ?> total)</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Phone</th>
                                        <th>Subject</th>
                                        <th>Message</th>
                                        <th>Status</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($inquiries as $inquiry): ?>
                                        <tr>
                                            <td><?php echo $inquiry['id']; ?></td>
                                            <td><?php echo htmlspecialchars($inquiry['name']); ?></td>
                                            <td>
                                                <a href="mailto:<?php echo htmlspecialchars($inquiry['email']); ?>">
                                                    <?php echo htmlspecialchars($inquiry['email']); ?>
                                                </a>
                                            </td>
                                            <td>
                                                <?php if ($inquiry['phone']): ?>
                                                    <a href="tel:<?php echo htmlspecialchars($inquiry['phone']); ?>">
                                                        <?php echo htmlspecialchars($inquiry['phone']); ?>
                                                    </a>
                                                <?php else: ?>
                                                    -
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($inquiry['subject']); ?></td>
                                            <td>
                                                <div class="message-preview" title="<?php echo htmlspecialchars($inquiry['message']); ?>">
                                                    <?php echo htmlspecialchars(substr($inquiry['message'], 0, 100)); ?>
                                                    <?php if (strlen($inquiry['message']) > 100): ?>...<?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <?php
                                                $status_colors = [
                                                    'new' => 'warning',
                                                    'read' => 'info',
                                                    'replied' => 'success',
                                                    'closed' => 'secondary'
                                                ];
                                                $color = $status_colors[$inquiry['status']] ?? 'secondary';
                                                ?>
                                                <span class="badge bg-<?php echo $color; ?>">
                                                    <?php echo ucfirst($inquiry['status']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('M j, Y g:i A', strtotime($inquiry['created_at'])); ?></td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#viewInquiryModal" 
                                                            data-inquiry='<?php echo json_encode($inquiry); ?>'>
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#editInquiryModal" 
                                                            data-inquiry='<?php echo json_encode($inquiry); ?>'>
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-danger" onclick="deleteInquiry(<?php echo $inquiry['id']; ?>)">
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
                                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&filter_status=<?php echo urlencode($filter_status); ?>">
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

    <!-- View Inquiry Modal -->
    <div class="modal fade" id="viewInquiryModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">View Inquiry</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <p><strong>Name:</strong> <span id="view_name"></span></p>
                            <p><strong>Email:</strong> <span id="view_email"></span></p>
                            <p><strong>Phone:</strong> <span id="view_phone"></span></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>Subject:</strong> <span id="view_subject"></span></p>
                            <p><strong>Status:</strong> <span id="view_status"></span></p>
                            <p><strong>Created:</strong> <span id="view_created"></span></p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-12">
                            <p><strong>Message:</strong></p>
                            <div class="border p-3 bg-light" id="view_message"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Inquiry Modal -->
    <div class="modal fade" id="editInquiryModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Inquiry Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="inquiry_id" id="edit_inquiry_id">
                        
                        <div class="mb-3">
                            <label class="form-label">Status *</label>
                            <select class="form-select" name="status" id="edit_status" required>
                                <option value="new">New</option>
                                <option value="read">Read</option>
                                <option value="replied">Replied</option>
                                <option value="closed">Closed</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Status</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Inquiry Form -->
    <form id="deleteInquiryForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete_inquiry">
        <input type="hidden" name="inquiry_id" id="delete_inquiry_id">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // View inquiry modal
        document.getElementById('viewInquiryModal').addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const inquiry = JSON.parse(button.getAttribute('data-inquiry'));
            
            document.getElementById('view_name').textContent = inquiry.name;
            document.getElementById('view_email').textContent = inquiry.email;
            document.getElementById('view_phone').textContent = inquiry.phone || '-';
            document.getElementById('view_subject').textContent = inquiry.subject;
            document.getElementById('view_status').textContent = inquiry.status.charAt(0).toUpperCase() + inquiry.status.slice(1);
            document.getElementById('view_created').textContent = new Date(inquiry.created_at).toLocaleString();
            document.getElementById('view_message').textContent = inquiry.message;
        });

        // Edit inquiry modal
        document.getElementById('editInquiryModal').addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const inquiry = JSON.parse(button.getAttribute('data-inquiry'));
            
            document.getElementById('edit_inquiry_id').value = inquiry.id;
            document.getElementById('edit_status').value = inquiry.status;
        });

        // Delete inquiry
        function deleteInquiry(inquiryId) {
            if (confirm('Are you sure you want to delete this inquiry? This action cannot be undone.')) {
                document.getElementById('delete_inquiry_id').value = inquiryId;
                document.getElementById('deleteInquiryForm').submit();
            }
        }
    </script>
</body>
</html> 