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

// Handle message actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'delete_message':
                $message_id = $_POST['message_id'];
                $stmt = $db->prepare("DELETE FROM messages WHERE id = :message_id");
                $stmt->bindParam(':message_id', $message_id);
                
                if ($stmt->execute()) {
                    $message = "Message deleted successfully!";
                } else {
                    $error = "Error deleting message!";
                }
                break;
        }
    }
}

// Get messages with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_read = isset($_GET['filter_read']) ? $_GET['filter_read'] : '';

// Build query
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(u1.full_name LIKE :search OR u2.full_name LIKE :search OR m.subject LIKE :search OR m.message LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($filter_read)) {
    if ($filter_read === 'unread') {
        $where_conditions[] = "m.is_read = 0";
    } elseif ($filter_read === 'read') {
        $where_conditions[] = "m.is_read = 1";
    }
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count
$count_query = "
    SELECT COUNT(*) 
    FROM messages m 
    JOIN users u1 ON m.sender_id = u1.id 
    JOIN users u2 ON m.receiver_id = u2.id 
    $where_clause
";
$count_stmt = $db->prepare($count_query);
foreach ($params as $key => $value) {
    $count_stmt->bindValue($key, $value);
}
$count_stmt->execute();
$total_messages = $count_stmt->fetchColumn();
$total_pages = ceil($total_messages / $limit);

// Get messages
$query = "
    SELECT m.*, u1.full_name as sender_name, u1.email as sender_email,
           u2.full_name as receiver_name, u2.email as receiver_email,
           p.title as property_title
    FROM messages m 
    JOIN users u1 ON m.sender_id = u1.id 
    JOIN users u2 ON m.receiver_id = u2.id 
    LEFT JOIN properties p ON m.property_id = p.id 
    $where_clause 
    ORDER BY m.created_at DESC 
    LIMIT :limit OFFSET :offset
";

$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate statistics
$stats_query = "
    SELECT 
        COUNT(*) as total_messages,
        SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END) as unread_messages,
        SUM(CASE WHEN is_read = 1 THEN 1 ELSE 0 END) as read_messages
    FROM messages
";
$stats_stmt = $db->query($stats_query);
$stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Messages - Admin Dashboard</title>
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
            margin-left: 250px;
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
            max-width: 200px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .unread {
            background-color: #f8f9fa;
            font-weight: bold;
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
                    <a class="nav-link<?= $current_page == 'bookings.php' ? ' active' : '' ?>" href="bookings.php">
                        <i class="fas fa-calendar-check"></i> Bookings
                    </a>
                    <a class="nav-link<?= $current_page == 'reviews.php' ? ' active' : '' ?>" href="reviews.php">
                        <i class="fas fa-star"></i> Reviews
                    </a>
                    <a class="nav-link<?= $current_page == 'inquiries.php' ? ' active' : '' ?>" href="inquiries.php">
                        <i class="fas fa-envelope"></i> Inquiries
                    </a>
                    <a class="nav-link<?= $current_page == 'messages.php' ? ' active' : '' ?>" href="messages.php">
                        <i class="fas fa-comments"></i> Messages
                    </a>
                    <a class="nav-link<?= $current_page == 'settings.php' ? ' active' : '' ?>" href="settings.php">
                        <i class="fas fa-cog"></i> Settings
                    </a>
                    <a class="nav-link<?= $current_page == 'reports.php' ? ' active' : '' ?>" href="reports.php">
                        <i class="fas fa-chart-bar"></i> Reports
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
                    <h1>Manage Messages</h1>
                </div>

                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo $message; ?></div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-xl-4 col-md-6 mb-3">
                        <div class="card stats-card border-left-primary shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Messages</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_messages']; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-comments fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-4 col-md-6 mb-3">
                        <div class="card stats-card border-left-warning shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Unread</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['unread_messages']; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-envelope fa-2x text-gray-300"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-4 col-md-6 mb-3">
                        <div class="card stats-card border-left-success shadow h-100 py-2">
                            <div class="card-body">
                                <div class="row no-gutters align-items-center">
                                    <div class="col mr-2">
                                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Read</div>
                                        <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['read_messages']; ?></div>
                                    </div>
                                    <div class="col-auto">
                                        <i class="fas fa-envelope-open fa-2x text-gray-300"></i>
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
                                <input type="text" class="form-control" name="search" placeholder="Search messages..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="filter_read">
                                    <option value="">All Messages</option>
                                    <option value="unread" <?php echo $filter_read === 'unread' ? 'selected' : ''; ?>>Unread</option>
                                    <option value="read" <?php echo $filter_read === 'read' ? 'selected' : ''; ?>>Read</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">Filter</button>
                            </div>
                            <div class="col-md-2">
                                <a href="messages.php" class="btn btn-secondary w-100">Clear</a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Messages Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Messages (<?php echo $total_messages; ?> total)</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>From</th>
                                        <th>To</th>
                                        <th>Subject</th>
                                        <th>Message</th>
                                        <th>Property</th>
                                        <th>Status</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($messages as $msg): ?>
                                        <tr class="<?php echo !$msg['is_read'] ? 'unread' : ''; ?>">
                                            <td><?php echo $msg['id']; ?></td>
                                            <td>
                                                <?php echo htmlspecialchars($msg['sender_name']); ?>
                                                <br>
                                                <small class="text-muted"><?php echo htmlspecialchars($msg['sender_email']); ?></small>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($msg['receiver_name']); ?>
                                                <br>
                                                <small class="text-muted"><?php echo htmlspecialchars($msg['receiver_email']); ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars($msg['subject'] ?? '-'); ?></td>
                                            <td>
                                                <div class="message-preview" title="<?php echo htmlspecialchars($msg['message']); ?>">
                                                    <?php echo htmlspecialchars($msg['message']); ?>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if ($msg['property_title']): ?>
                                                    <small><?php echo htmlspecialchars($msg['property_title']); ?></small>
                                                <?php else: ?>
                                                    -
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($msg['is_read']): ?>
                                                    <span class="badge bg-success">Read</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Unread</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo date('M j, Y g:i A', strtotime($msg['created_at'])); ?></td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <button class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#viewMessageModal" 
                                                            data-message='<?php echo json_encode($msg); ?>'>
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-danger" onclick="deleteMessage(<?php echo $msg['id']; ?>)">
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
                                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&filter_read=<?php echo urlencode($filter_read); ?>">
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

    <!-- View Message Modal -->
    <div class="modal fade" id="viewMessageModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">View Message</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <p><strong>From:</strong> <span id="view_sender_name"></span></p>
                            <p><strong>Email:</strong> <span id="view_sender_email"></span></p>
                        </div>
                        <div class="col-md-6">
                            <p><strong>To:</strong> <span id="view_receiver_name"></span></p>
                            <p><strong>Email:</strong> <span id="view_receiver_email"></span></p>
                        </div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-12">
                            <p><strong>Subject:</strong> <span id="view_subject"></span></p>
                            <p><strong>Property:</strong> <span id="view_property"></span></p>
                            <p><strong>Date:</strong> <span id="view_created"></span></p>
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

    <!-- Delete Message Form -->
    <form id="deleteMessageForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete_message">
        <input type="hidden" name="message_id" id="delete_message_id">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // View message modal
        document.getElementById('viewMessageModal').addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const message = JSON.parse(button.getAttribute('data-message'));
            
            document.getElementById('view_sender_name').textContent = message.sender_name;
            document.getElementById('view_sender_email').textContent = message.sender_email;
            document.getElementById('view_receiver_name').textContent = message.receiver_name;
            document.getElementById('view_receiver_email').textContent = message.receiver_email;
            document.getElementById('view_subject').textContent = message.subject || '-';
            document.getElementById('view_property').textContent = message.property_title || '-';
            document.getElementById('view_created').textContent = new Date(message.created_at).toLocaleString();
            document.getElementById('view_message').textContent = message.message;
        });

        // Delete message
        function deleteMessage(messageId) {
            if (confirm('Are you sure you want to delete this message? This action cannot be undone.')) {
                document.getElementById('delete_message_id').value = messageId;
                document.getElementById('deleteMessageForm').submit();
            }
        }
    </script>
</body>
</html> 