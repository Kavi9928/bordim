<?php
session_start();
require_once '../config/database.php';

$message = '';
$current_page = basename($_SERVER['PHP_SELF']);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $full_name = trim($_POST['full_name'] ?? '');
    $user_type = $_POST['user_type'] ?? 'tenant'; // Default to tenant

    if (empty($username) || empty($email) || empty($password) || empty($full_name)) {
        $message = "All fields are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Invalid email format.";
    } elseif ($password !== $confirm_password) {
        $message = "Passwords do not match.";
    } elseif (strlen($password) < 6) {
        $message = "Password must be at least 6 characters long.";
    } else {
        $database = new Database();
        $db = $database->getConnection();

        // Check if username or email already exists
        $stmt = $db->prepare("SELECT id FROM users WHERE username = :username OR email = :email LIMIT 1");
        $stmt->bindParam(':username', $username);
        $stmt->bindParam(':email', $email);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            $message = "Username or email already exists.";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            // Generate avatar URL
            $avatar_url = "https://api.dicebear.com/7.x/initials/svg?seed=" . urlencode($username);
            $stmt = $db->prepare("INSERT INTO users (username, email, password, full_name, user_type, is_verified, avatar_url) VALUES (:username, :email, :password, :full_name, :user_type, :is_verified, :avatar_url)");
            $stmt->bindParam(':username', $username);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':password', $hashed_password);
            $stmt->bindParam(':full_name', $full_name);
            $stmt->bindParam(':user_type', $user_type);
            // Auto-verify admin users
            $is_verified = ($user_type === 'admin') ? 1 : 0;
            $stmt->bindParam(':is_verified', $is_verified);
            $stmt->bindParam(':avatar_url', $avatar_url);

            if ($stmt->execute()) {
                $message = "Registration successful! You can now login.";
                // Optionally redirect to login page
                // header("Location: login.php");
                // exit();
            } else {
                $message = "Something went wrong. Please try again.";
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
    <title>Register - Bordim</title>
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
            <a class="btn btn-info me-2" href="#">Add your place <i class="fas fa-plus"></i></a>
            <a class="btn btn-danger me-2" href="login.php">Sign In <i class="fas fa-sign-in-alt"></i></a>
            <a class="btn btn-success" href="register.php">Register <i class="fas fa-user-plus"></i></a>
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
                        <a class="nav-link <?php if($current_page == 'index.php') echo 'active'; ?>" href="../index.php">Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php if($current_page == 'properties.php') echo 'active'; ?>" href="../properties.php">Properties</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php if($current_page == 'about.php') echo 'active'; ?>" href="../about.php">About</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php if($current_page == 'contact.php') echo 'active'; ?>" href="../contact.php">Contact</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    <div class="container my-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header text-center">
                        <h3>User Registration</h3>
                    </div>
                    <div class="card-body">
                        <?php if ($message): ?>
                            <div class="alert <?php echo strpos($message, 'successful') !== false ? 'alert-success' : 'alert-danger'; ?>" role="alert">
                                <?php echo $message; ?>
                            </div>
                        <?php endif; ?>
                        <form action="register.php" method="POST">
                            <div class="mb-3">
                                <label for="full_name" class="form-label">Full Name</label>
                                <input type="text" class="form-control" id="full_name" name="full_name" required value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label for="username" class="form-label">Username</label>
                                <input type="text" class="form-control" id="username" name="username" required value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label for="email" class="form-label">Email address</label>
                                <input type="email" class="form-control" id="email" name="email" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                            </div>
                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input type="password" class="form-control" id="password" name="password" required>
                            </div>
                            <div class="mb-3">
                                <label for="confirm_password" class="form-label">Confirm Password</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                            </div>
                            <div class="mb-3">
                                <label for="user_type" class="form-label">Register as</label>
                                <select class="form-select" id="user_type" name="user_type">
                                    <option value="tenant" <?php echo (($_POST['user_type'] ?? '') == 'tenant') ? 'selected' : ''; ?>>Tenant</option>
                                    <option value="landlord" <?php echo (($_POST['user_type'] ?? '') == 'landlord') ? 'selected' : ''; ?>>Landlord</option>
                                </select>
                                <small class="form-text text-muted">Choose your role on the platform</small>
                            </div>
                            <button type="submit" class="btn btn-success w-100">Register</button>
                        </form>
                        <p class="mt-3 text-center">Already have an account? <a href="login.php">Login here</a></p>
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