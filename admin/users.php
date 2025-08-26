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

// Handle user actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_user':
                $username = trim($_POST['username']);
                $email = trim($_POST['email']);
                $password = $_POST['password'];
                $full_name = trim($_POST['full_name']);
                $phone = trim($_POST['phone']);
                $user_type = $_POST['user_type'];
                
                // Generate avatar URL
                $avatar_url = "https://api.dicebear.com/7.x/initials/svg?seed=" . urlencode($username);
                
                // Check if username or email already exists
                $stmt = $db->prepare("SELECT id FROM users WHERE username = :username OR email = :email");
                $stmt->bindParam(':username', $username);
                $stmt->bindParam(':email', $email);
                $stmt->execute();
                
                if ($stmt->rowCount() > 0) {
                    $error = "Username or email already exists!";
                } else {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $db->prepare("INSERT INTO users (username, email, password, full_name, phone, user_type, is_verified, avatar_url) VALUES (:username, :email, :password, :full_name, :phone, :user_type, 1, :avatar_url)");
                    $stmt->bindParam(':username', $username);
                    $stmt->bindParam(':email', $email);
                    $stmt->bindParam(':password', $hashed_password);
                    $stmt->bindParam(':full_name', $full_name);
                    $stmt->bindParam(':phone', $phone);
                    $stmt->bindParam(':user_type', $user_type);
                    $stmt->bindParam(':avatar_url', $avatar_url);
                    
                    if ($stmt->execute()) {
                        $message = "User added successfully!";
                    } else {
                        $error = "Error adding user!";
                    }
                }
                break;
                
            case 'update_user':
                $user_id = $_POST['user_id'];
                $full_name = trim($_POST['full_name']);
                $phone = trim($_POST['phone']);
                $user_type = $_POST['user_type'];
                $is_active = isset($_POST['is_active']) ? 1 : 0;
                $is_verified = isset($_POST['is_verified']) ? 1 : 0;
                
                $stmt = $db->prepare("UPDATE users SET full_name = :full_name, phone = :phone, user_type = :user_type, is_active = :is_active, is_verified = :is_verified WHERE id = :user_id");
                $stmt->bindParam(':full_name', $full_name);
                $stmt->bindParam(':phone', $phone);
                $stmt->bindParam(':user_type', $user_type);
                $stmt->bindParam(':is_active', $is_active);
                $stmt->bindParam(':is_verified', $is_verified);
                $stmt->bindParam(':user_id', $user_id);
                
                if ($stmt->execute()) {
                    $message = "User updated successfully!";
                } else {
                    $error = "Error updating user!";
                }
                break;
                
            case 'delete_user':
                $user_id = $_POST['user_id'];
                
                // Don't allow admin to delete themselves
                if ($user_id == $_SESSION['user_id']) {
                    $error = "You cannot delete your own account!";
                } else {
                    $stmt = $db->prepare("DELETE FROM users WHERE id = :user_id");
                    $stmt->bindParam(':user_id', $user_id);
                    
                    if ($stmt->execute()) {
                        $message = "User deleted successfully!";
                    } else {
                        $error = "Error deleting user!";
                    }
                }
                break;
        }
    }
}

// Get users with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_type = isset($_GET['filter_type']) ? $_GET['filter_type'] : '';

// Build query
$where_conditions = ["user_type != 'admin'"];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(username LIKE :search OR email LIKE :search OR full_name LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($filter_type)) {
    $where_conditions[] = "user_type = :filter_type";
    $params[':filter_type'] = $filter_type;
}

$where_clause = implode(' AND ', $where_conditions);

// Get total count
$count_stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE $where_clause");
foreach ($params as $key => $value) {
    $count_stmt->bindValue($key, $value);
}
$count_stmt->execute();
$total_users = $count_stmt->fetchColumn();
$total_pages = ceil($total_users / $limit);

// Get users
$stmt = $db->prepare("SELECT * FROM users WHERE $where_clause ORDER BY created_at DESC LIMIT :limit OFFSET :offset");
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!isset($current_page)) {
    $current_page = basename($_SERVER['PHP_SELF']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - Admin Dashboard</title>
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
        }
        .stats-card:hover {
            transform: translateY(-2px);
        }
        .activity-item {
            border-left: 2px solid #007bff;
            padding-left: 10px;
            margin-bottom: 8px;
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
        .card {
            border: 1px solid #dee2e6;
            box-shadow: 0 1px 3px rgba(0,0,0,0.07);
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
                    <h1>Manage Users</h1>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                        <i class="fas fa-plus me-1"></i> Add New User
                    </button>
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
                            <div class="col-md-4">
                                <input type="text" class="form-control" name="search" placeholder="Search users..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col-md-3">
                                <select class="form-select" name="filter_type">
                                    <option value="">All Types</option>
                                    <option value="tenant" <?php echo $filter_type === 'tenant' ? 'selected' : ''; ?>>Tenant</option>
                                    <option value="landlord" <?php echo $filter_type === 'landlord' ? 'selected' : ''; ?>>Landlord</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary w-100">Filter</button>
                            </div>
                            <div class="col-md-2">
                                <a href="users.php" class="btn btn-secondary w-100">Clear</a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Users Table -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Users (<?php echo $total_users; ?> total)</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Username</th>
                                        <th>Full Name</th>
                                        <th>Email</th>
                                        <th>Phone</th>
                                        <th>Type</th>
                                        <th>Status</th>
                                        <th>Verified</th>
                                        <th>Created</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($users as $user): ?>
                                        <tr>
                                            <td><?php echo $user['id']; ?></td>
                                            <td><?php echo htmlspecialchars($user['username']); ?></td>
                                            <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                                            <td><?php echo htmlspecialchars($user['phone'] ?? '-'); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $user['user_type'] === 'landlord' ? 'success' : 'info'; ?>">
                                                    <?php echo ucfirst($user['user_type']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $user['is_active'] ? 'success' : 'danger'; ?>">
                                                    <?php echo $user['is_active'] ? 'Active' : 'Inactive'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php echo $user['is_verified'] ? 'success' : 'warning'; ?>">
                                                    <?php echo $user['is_verified'] ? 'Verified' : 'Pending'; ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#editUserModal" 
                                                        data-user='<?php echo json_encode($user); ?>'>
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                                    <button class="btn btn-sm btn-danger" onclick="deleteUser(<?php echo $user['id']; ?>)">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                <?php endif; ?>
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
                                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&filter_type=<?php echo urlencode($filter_type); ?>">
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

    <!-- Add User Modal -->
    <div class="modal fade" id="addUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Add New User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add_user">
                        
                        <div class="mb-3">
                            <label class="form-label">Username *</label>
                            <input type="text" class="form-control" name="username" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Email *</label>
                            <input type="email" class="form-control" name="email" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Password *</label>
                            <input type="password" class="form-control" name="password" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Full Name *</label>
                            <input type="text" class="form-control" name="full_name" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" class="form-control" name="phone">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">User Type *</label>
                            <select class="form-select" name="user_type" required>
                                <option value="tenant">Tenant</option>
                                <option value="landlord">Landlord</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div class="modal fade" id="editUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Edit User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update_user">
                        <input type="hidden" name="user_id" id="edit_user_id">
                        
                        <div class="mb-3">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control" id="edit_username" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" id="edit_email" readonly>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Full Name *</label>
                            <input type="text" class="form-control" name="full_name" id="edit_full_name" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" class="form-control" name="phone" id="edit_phone">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">User Type *</label>
                            <select class="form-select" name="user_type" id="edit_user_type" required>
                                <option value="tenant">Tenant</option>
                                <option value="landlord">Landlord</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_active" id="edit_is_active">
                                <label class="form-check-label">Active</label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_verified" id="edit_is_verified">
                                <label class="form-check-label">Verified</label>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete User Form -->
    <form id="deleteUserForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete_user">
        <input type="hidden" name="user_id" id="delete_user_id">
    </form>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Edit user modal
        document.getElementById('editUserModal').addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const user = JSON.parse(button.getAttribute('data-user'));
            
            document.getElementById('edit_user_id').value = user.id;
            document.getElementById('edit_username').value = user.username;
            document.getElementById('edit_email').value = user.email;
            document.getElementById('edit_full_name').value = user.full_name;
            document.getElementById('edit_phone').value = user.phone || '';
            document.getElementById('edit_user_type').value = user.user_type;
            document.getElementById('edit_is_active').checked = user.is_active == 1;
            document.getElementById('edit_is_verified').checked = user.is_verified == 1;
        });

        // Delete user
        function deleteUser(userId) {
            if (confirm('Are you sure you want to delete this user? This action cannot be undone.')) {
                document.getElementById('delete_user_id').value = userId;
                document.getElementById('deleteUserForm').submit();
            }
        }
    </script>
</body>
</html> 