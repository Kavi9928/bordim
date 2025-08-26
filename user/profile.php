<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$user_type = $_SESSION['user_type'];
$current_page = basename($_SERVER['PHP_SELF']);

$database = new Database();
$db = $database->getConnection();

// Fetch user info
$user = [];
try {
    $stmt = $db->prepare("SELECT full_name, email, phone, address, avatar_url FROM users WHERE id = :user_id");
    $stmt->bindParam(':user_id', $user_id);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $user = [];
}

$success = false;
$error = '';
$password_success = false;
$password_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');

    // Profile update
    if (isset($_POST['update_profile'])) {
        if (empty($full_name) || empty($email)) {
            $error = 'Full name and email are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Invalid email format.';
        } else {
            try {
                $stmt = $db->prepare("UPDATE users SET full_name = :full_name, email = :email, phone = :phone, address = :address WHERE id = :user_id");
                $stmt->bindParam(':full_name', $full_name);
                $stmt->bindParam(':email', $email);
                $stmt->bindParam(':phone', $phone);
                $stmt->bindParam(':address', $address);
                $stmt->bindParam(':user_id', $user_id);
                $stmt->execute();
                $success = true;
                $user['full_name'] = $full_name;
                $user['email'] = $email;
                $user['phone'] = $phone;
                $user['address'] = $address;
            } catch (PDOException $e) {
                $error = 'Error updating profile: ' . $e->getMessage();
            }
        }
    }
    // Password update
    if (isset($_POST['update_password'])) {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_new_password = $_POST['confirm_new_password'] ?? '';
        if (empty($current_password) || empty($new_password) || empty($confirm_new_password)) {
            $password_error = 'All password fields are required.';
        } elseif (strlen($new_password) < 6) {
            $password_error = 'New password must be at least 6 characters.';
        } elseif ($new_password !== $confirm_new_password) {
            $password_error = 'New passwords do not match.';
        } else {
            // Check current password
            $stmt = $db->prepare("SELECT password FROM users WHERE id = :user_id");
            $stmt->bindParam(':user_id', $user_id);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row || !password_verify($current_password, $row['password'])) {
                $password_error = 'Current password is incorrect.';
            } else {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $db->prepare("UPDATE users SET password = :password WHERE id = :user_id");
                $stmt->bindParam(':password', $hashed);
                $stmt->bindParam(':user_id', $user_id);
                $stmt->execute();
                $password_success = true;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profile - Bordim</title>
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
            <div class="input-group search-input">
                <input type="text" class="form-control" placeholder="Search..." aria-label="Search">
                <button class="btn btn-dark" type="button"><i class="fas fa-search"></i></button>
            </div>
        </div>
        <div class="d-flex align-items-center">
            <?php if ($user_type === 'landlord'): ?>
                <a class="btn btn-info me-2" href="add_property.php">Add your place <i class="fas fa-plus"></i></a>
            <?php endif; ?>
            <a class="btn btn-danger me-2" href="logout.php">Logout <i class="fas fa-sign-out-alt"></i></a>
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
                        <a class="nav-link" href="../index.php">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../properties.php">Properties</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../about.php">About</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="../contact.php">Contact</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php if($current_page == 'dashboard.php') echo 'active'; ?>" href="dashboard.php">Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php if($current_page == 'my_properties.php') echo 'active'; ?>" href="my_properties.php">My Properties</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php if($current_page == 'bookings.php') echo 'active'; ?>" href="bookings.php">My Bookings</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php if($current_page == 'profile.php') echo 'active'; ?>" href="profile.php">Edit Profile</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">Logout</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    <div class="container my-5">
        <h1 class="mb-4 text-center">Manage Your Profile</h1>
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header text-center" style="background-color: transparent; border-bottom: 0; padding-top: 2rem; padding-bottom: 1rem;">
                        <div class="mb-3">
                            <?php if (!empty($user['avatar_url'])): ?>
                                <img src="<?php echo htmlspecialchars($user['avatar_url']); ?>" alt="Avatar" width="110" height="110" style="border-radius:50%;object-fit:cover;box-shadow:0 3px 12px rgba(0,0,0,0.1);border:4px solid #fff;">
                            <?php else: ?>
                                <span style="display:inline-block;width:110px;height:110px;border-radius:50%;background:#e9ecef;box-shadow:0 3px 12px rgba(0,0,0,0.1);border:4px solid #fff;line-height:100px;">
                                    <i class="fas fa-user" style="font-size:4rem;color:#185a9d;vertical-align:middle;"></i>
                                </span>
                            <?php endif; ?>
                        </div>
                        <h4 class="mb-0"><?php echo htmlspecialchars($user['full_name']); ?></h4>
                        <p class="text-muted mb-0"><?php echo ucfirst($user_type); ?></p>
                    </div>
                    <div class="card-body pt-0">
                        <ul class="nav nav-tabs nav-fill" id="profileTab" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="details-tab" data-bs-toggle="tab" data-bs-target="#details-pane" type="button" role="tab" aria-controls="details-pane" aria-selected="true">
                                    <i class="fas fa-user-edit me-2"></i>Edit Profile
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="password-tab" data-bs-toggle="tab" data-bs-target="#password-pane" type="button" role="tab" aria-controls="password-pane" aria-selected="false">
                                    <i class="fas fa-key me-2"></i>Change Password
                                </button>
                            </li>
                        </ul>
                        <div class="tab-content p-3" id="profileTabContent">
                            <div class="tab-pane fade show active" id="details-pane" role="tabpanel" aria-labelledby="details-tab" tabindex="0">
                                <?php if ($success): ?>
                                    <div class="alert alert-success">Profile updated successfully.</div>
                                <?php elseif ($error): ?>
                                    <div class="alert alert-danger"><?php echo $error; ?></div>
                                <?php endif; ?>
                                <form method="POST" action="profile.php" class="mt-3">
                                    <input type="hidden" name="update_profile" value="1">
                                    <div class="mb-3">
                                        <label for="full_name" class="form-label">Full Name</label>
                                        <input type="text" class="form-control" id="full_name" name="full_name" required value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>">
                                    </div>
                                    <div class="mb-3">
                                        <label for="email" class="form-label">Email</label>
                                        <input type="email" class="form-control" id="email" name="email" required value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>">
                                    </div>
                                    <div class="mb-3">
                                        <label for="phone" class="form-label">Phone</label>
                                        <input type="text" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                                    </div>
                                    <div class="mb-3">
                                        <label for="address" class="form-label">Address</label>
                                        <textarea class="form-control" id="address" name="address" rows="2"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-primary">Update Profile</button>
                                </form>
                            </div>
                            <div class="tab-pane fade" id="password-pane" role="tabpanel" aria-labelledby="password-tab" tabindex="0">
                                <?php if ($password_success): ?>
                                    <div class="alert alert-success">Password updated successfully.</div>
                                <?php elseif ($password_error): ?>
                                    <div class="alert alert-danger"><?php echo $password_error; ?></div>
                                <?php endif; ?>
                                <form method="POST" action="profile.php" class="mt-3">
                                    <input type="hidden" name="update_password" value="1">
                                    <div class="mb-3">
                                        <label for="current_password" class="form-label">Current Password</label>
                                        <input type="password" class="form-control" id="current_password" name="current_password" required>
                                    </div>
                                    <div class="mb-3">
                                        <label for="new_password" class="form-label">New Password</label>
                                        <input type="password" class="form-control" id="new_password" name="new_password" required>
                                    </div>
                                    <div class="mb-3">
                                        <label for="confirm_new_password" class="form-label">Confirm New Password</label>
                                        <input type="password" class="form-control" id="confirm_new_password" name="confirm_new_password" required>
                                    </div>
                                    <button type="submit" class="btn btn-warning">Update Password</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Account Information Table -->
                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-info-circle"></i> Account Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover">
                                <tbody>
                                    <tr>
                                        <th style="width: 30%; background-color: #f8f9fa;">User Type</th>
                                        <td>
                                            <span class="badge bg-<?php echo $user_type === 'landlord' ? 'success' : 'info'; ?>">
                                                <?php echo ucfirst($user_type); ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th style="background-color: #f8f9fa;">Full Name</th>
                                        <td><?php echo htmlspecialchars($user['full_name'] ?? 'Not provided'); ?></td>
                                    </tr>
                                    <tr>
                                        <th style="background-color: #f8f9fa;">Email Address</th>
                                        <td><?php echo htmlspecialchars($user['email'] ?? 'Not provided'); ?></td>
                                    </tr>
                                    <tr>
                                        <th style="background-color: #f8f9fa;">Phone Number</th>
                                        <td><?php echo htmlspecialchars($user['phone'] ?? 'Not provided'); ?></td>
                                    </tr>
                                    <tr>
                                        <th style="background-color: #f8f9fa;">Address</th>
                                        <td><?php echo htmlspecialchars($user['address'] ?? 'Not provided'); ?></td>
                                    </tr>
                                    <tr>
                                        <th style="background-color: #f8f9fa;">Account Status</th>
                                        <td>
                                            <span class="badge bg-success">Active</span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th style="background-color: #f8f9fa;">Member Since</th>
                                        <td><?php echo date('F j, Y'); ?></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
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