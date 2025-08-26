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

// Only landlords can add properties
if ($user_type !== 'landlord') {
    header("Location: dashboard.php"); // Or an access denied page
    exit();
}

$database = new Database();
$db = $database->getConnection();

$message = '';
$error = '';

// Fetch categories for the dropdown
$categories = [];
try {
    $stmt = $db->prepare("SELECT id, name FROM property_categories ORDER BY name");
    $stmt->execute();
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // This error will occur if property_categories table doesn't exist.
    // The user needs to run setup_database.php for this.
    $error = "Error fetching categories: " . $e->getMessage() . ". Please ensure your database is set up by running setup_database.php.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect form data for the simple form
    $category_id = $_POST['category_id'] ?? '';
    $title = $_POST['title'] ?? '';
    $description = $_POST['description'] ?? '';
    $type = $_POST['type'] ?? '';
    $listing_type = $_POST['listing_type'] ?? 'rent'; // Default to rent
    $price = $_POST['price'] ?? '';
    $price_type = $_POST['price_type'] ?? 'monthly'; // Default to monthly
    $location = $_POST['location'] ?? ''; // e.g., Area Name
    $address = $_POST['address'] ?? ''; // Full Address
    $city = $_POST['city'] ?? '';
    $bedrooms = $_POST['bedrooms'] ?? 0;
    $bathrooms = $_POST['bathrooms'] ?? 0;
    $contact_number = $_POST['contact_number'] ?? '';
    $is_furnished = isset($_POST['is_furnished']) ? 1 : 0;
    $is_pet_friendly = isset($_POST['is_pet_friendly']) ? 1 : 0;
    $suitable_for = $_POST['suitable_for'] ?? '';

    // Basic validation
    if (empty($title) || empty($description) || empty($category_id) || empty($type) || empty($price) || empty($location) || empty($address) || empty($city) || empty($suitable_for) || empty($contact_number)) {
        $error = "Please fill in all required fields.";
    } else {
        try {
            $db->beginTransaction();

            // Insert into properties table with simplified columns
            $query = "INSERT INTO properties (landlord_id, category_id, title, description, type, listing_type, price, price_type, location, address, city, bedrooms, bathrooms, contact_number, is_furnished, is_pet_friendly, suitable_for, is_approved) VALUES (:landlord_id, :category_id, :title, :description, :type, :listing_type, :price, :price_type, :location, :address, :city, :bedrooms, :bathrooms, :contact_number, :is_furnished, :is_pet_friendly, :suitable_for, :is_approved)";
            $stmt = $db->prepare($query);

            $stmt->bindParam(':landlord_id', $user_id);
            $stmt->bindParam(':category_id', $category_id);
            $stmt->bindParam(':title', $title);
            $stmt->bindParam(':description', $description);
            $stmt->bindParam(':type', $type);
            $stmt->bindParam(':listing_type', $listing_type);
            $stmt->bindParam(':price', $price);
            $stmt->bindParam(':price_type', $price_type);
            $stmt->bindParam(':location', $location);
            $stmt->bindParam(':address', $address);
            $stmt->bindParam(':city', $city);
            $stmt->bindParam(':bedrooms', $bedrooms);
            $stmt->bindParam(':bathrooms', $bathrooms);
            $stmt->bindParam(':contact_number', $contact_number);
            $stmt->bindParam(':is_furnished', $is_furnished, PDO::PARAM_INT);
            $stmt->bindParam(':is_pet_friendly', $is_pet_friendly, PDO::PARAM_INT);
            $stmt->bindParam(':suitable_for', $suitable_for);
            
            $is_approved = 0; // Default to pending approval for landlords
            $stmt->bindParam(':is_approved', $is_approved, PDO::PARAM_INT);

            $stmt->execute();
            $property_id = $db->lastInsertId();

            // Handle image upload
            if (!empty($_FILES['images']['name'][0]) && $_FILES['images']['error'][0] === UPLOAD_ERR_OK) {
                $upload_dir = "../uploads/properties/" . $property_id . "/";
                
                // Create directory if it doesn't exist
                if (!file_exists($upload_dir)) {
                    if (!mkdir($upload_dir, 0777, true)) {
                        throw new Exception("Failed to create upload directory: " . $upload_dir);
                    }
                }

                $allowed_types = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
                $max_size = 5 * 1024 * 1024; // 5MB

                // Only process the first image for the main property image
                $file_name = $_FILES['images']['name'][0];
                $file_size = $_FILES['images']['size'][0];
                $file_type = $_FILES['images']['type'][0];
                $tmp_name = $_FILES['images']['tmp_name'][0];

                // Debug information
                error_log("Uploading file: " . $file_name);
                error_log("File size: " . $file_size);
                error_log("File type: " . $file_type);
                error_log("Temp path: " . $tmp_name);

                // Validate file type and size
                if (!in_array($file_type, $allowed_types)) {
                    throw new Exception("Invalid file type: " . $file_type . ". Only JPG, PNG, and GIF are allowed.");
                }

                if ($file_size > $max_size) {
                    throw new Exception("File size too large: " . $file_size . " bytes. Maximum size is 5MB.");
                }

                // Generate unique filename
                $file_extension = pathinfo($file_name, PATHINFO_EXTENSION);
                $unique_filename = uniqid() . '_' . time() . '.' . $file_extension;
                $file_path = $upload_dir . $unique_filename;

                error_log("Target path: " . $file_path);

                // Move uploaded file
                if (move_uploaded_file($tmp_name, $file_path)) {
                    error_log("File moved successfully to: " . $file_path);
                    
                    // Update the property record with image information
                    $image_path = "uploads/properties/" . $property_id . "/" . $unique_filename;
                    $image_name = $file_name;
                    
                    $update_query = "UPDATE properties SET image_path = :image_path, image_name = :image_name WHERE id = :property_id";
                    $update_stmt = $db->prepare($update_query);
                    $update_stmt->bindParam(':image_path', $image_path);
                    $update_stmt->bindParam(':image_name', $image_name);
                    $update_stmt->bindParam(':property_id', $property_id);
                    $update_stmt->execute();
                    
                    error_log("Property updated with image information");
                } else {
                    $upload_error = error_get_last();
                    throw new Exception("Failed to upload image: " . $file_name . ". Error: " . ($upload_error['message'] ?? 'Unknown error'));
                }
            } else {
                error_log("No images uploaded or upload error occurred");
            }

            $db->commit();
            $message = "Property added successfully!" . (($is_approved === 0) ? " It is pending admin approval." : "");
            
            // Clear form fields after successful submission
            unset($_POST); // Clears the form fields after submission

        } catch (PDOException $e) {
            $db->rollBack();
            $error = "Database error: " . $e->getMessage();
        } catch (Exception $e) {
            $db->rollBack();
            $error = "Error: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New Property - Bordim</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .image-preview {
            max-width: 150px;
            max-height: 150px;
            object-fit: cover;
            border-radius: 8px;
            margin: 5px;
        }
        .image-preview-container {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 10px;
        }
        .image-preview-item {
            position: relative;
            display: inline-block;
        }
        .remove-image {
            position: absolute;
            top: -5px;
            right: -5px;
            background: red;
            color: white;
            border: none;
            border-radius: 50%;
            width: 25px;
            height: 25px;
            cursor: pointer;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <!-- Top Header Bar (from your existing structure) -->
    <div class="top-header-bar d-flex justify-content-between align-items-center px-4">
        <div class="d-flex align-items-center">
            <a class="navbar-brand me-3" href="../index.php">
                Bordima.lk
            </a>
            <div class="input-group search-input">
                <input type="text" class="form-control" placeholder="Search..." aria-label="Search">
                <button class="btn btn-dark" type="button"><i class="fas fa-search"></i></button>
            </div>
        </div>
        <div class="d-flex align-items-center">
            <?php if (isset($_SESSION['user_id']) && $_SESSION['user_type'] === 'landlord'): ?>
                <a class="btn btn-info me-2" href="add_property.php">Add your place <i class="fas fa-plus"></i></a>
            <?php elseif (!isset($_SESSION['user_id'])): ?>
                <a class="btn btn-info me-2" href="login.php">Add your place <i class="fas fa-plus"></i></a>
            <?php endif; ?>
            <?php if(isset($_SESSION['user_id'])): ?>
                <a class="btn btn-danger me-2" href="logout.php">Logout <i class="fas fa-sign-out-alt"></i></a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Navigation (from your existing structure) -->
    <nav class="navbar navbar-expand-lg navbar-light bg-light sticky-top">
        <div class="container">
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse justify-content-center" id="navbarNav">
                <ul class="navbar-nav">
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
                </ul>
                <ul class="navbar-nav">
                    <?php if(isset($_SESSION['user_id'])): ?>
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">Dashboard</a>
                        </li>
                        <?php if ($user_type === 'landlord'): ?>
                            <li class="nav-item">
                                <a class="nav-link active" href="add_property.php">Add Property</a>
                            </li>
                        <?php endif; ?>
                        <li class="nav-item">
                            <a class="nav-link" href="logout.php">Logout</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container my-5">
        <h1 class="mb-4">Add New Property</h1>

        <?php if ($message): ?>
            <div class="alert alert-success" role="alert">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert">
                <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <form action="add_property.php" method="POST" enctype="multipart/form-data">
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Basic Information</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="title" class="form-label">Property Title <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="title" name="title" required value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="description" name="description" rows="5" required><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="category_id" class="form-label">Category <span class="text-danger">*</span></label>
                            <select class="form-select" id="category_id" name="category_id" required>
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?php echo htmlspecialchars($category['id']); ?>" <?php echo ((isset($_POST['category_id']) && $_POST['category_id'] == $category['id']) ? 'selected' : ''); ?>><?php echo htmlspecialchars($category['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="type" class="form-label">Property Type <span class="text-danger">*</span></label>
                            <select class="form-select" id="type" name="type" required>
                                <option value="">Select Property Type</option>
                                <option value="single_room" <?php echo ((isset($_POST['type']) && $_POST['type'] == 'single_room') ? 'selected' : ''); ?>>Single Room</option>
                                <option value="shared_room" <?php echo ((isset($_POST['type']) && $_POST['type'] == 'shared_room') ? 'selected' : ''); ?>>Shared Room</option>
                                <option value="apartment" <?php echo ((isset($_POST['type']) && $_POST['type'] == 'apartment') ? 'selected' : ''); ?>>Apartment</option>
                                <option value="house" <?php echo ((isset($_POST['type']) && $_POST['type'] == 'house') ? 'selected' : ''); ?>>House</option>
                                <option value="annex" <?php echo ((isset($_POST['type']) && $_POST['type'] == 'annex') ? 'selected' : ''); ?>>Annex</option>
                                <option value="bungalow" <?php echo ((isset($_POST['type']) && $_POST['type'] == 'bungalow') ? 'selected' : ''); ?>>Bungalow</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="listing_type" class="form-label">Listing Type</label>
                            <select class="form-select" id="listing_type" name="listing_type">
                                <option value="rent" <?php echo ((isset($_POST['listing_type']) && $_POST['listing_type'] == 'rent') ? 'selected' : ''); ?>>For Rent</option>
                                <option value="sale" <?php echo ((isset($_POST['listing_type']) && $_POST['listing_type'] == 'sale') ? 'selected' : ''); ?>>For Sale</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="price" class="form-label">Price <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">Rs.</span>
                                <input type="number" step="0.01" class="form-control" id="price" name="price" required value="<?php echo htmlspecialchars($_POST['price'] ?? ''); ?>">
                                <select class="form-select" name="price_type">
                                    <option value="monthly" <?php echo ((isset($_POST['price_type']) && $_POST['price_type'] == 'monthly') ? 'selected' : ''); ?>>Monthly</option>
                                    <option value="daily" <?php echo ((isset($_POST['price_type']) && $_POST['price_type'] == 'daily') ? 'selected' : ''); ?>>Daily</option>
                                    <option value="yearly" <?php echo ((isset($_POST['price_type']) && $_POST['price_type'] == 'yearly') ? 'selected' : ''); ?>>Yearly</option>
                                    <option value="total" <?php echo ((isset($_POST['price_type']) && $_POST['price_type'] == 'total') ? 'selected' : ''); ?>>Total</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Property Images</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="images" class="form-label">Upload Main Image</label>
                        <input type="file" class="form-control" id="images" name="images[]" accept="image/*">
                        <div class="form-text">
                            <i class="fas fa-info-circle"></i> 
                            Upload the main image for your property. 
                            Maximum file size: 5MB. Allowed formats: JPG, PNG, GIF
                        </div>
                    </div>
                    <div id="image-preview" class="image-preview-container"></div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Location Details</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="location" class="form-label">Location (e.g., Area Name) <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="location" name="location" required value="<?php echo htmlspecialchars($_POST['location'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="address" class="form-label">Full Address <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="address" name="address" required value="<?php echo htmlspecialchars($_POST['address'] ?? ''); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="city" class="form-label">City <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="city" name="city" required value="<?php echo htmlspecialchars($_POST['city'] ?? ''); ?>">
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Property Details</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <label for="bedrooms" class="form-label">Bedrooms</label>
                            <input type="number" class="form-control" id="bedrooms" name="bedrooms" value="<?= htmlspecialchars($_POST['bedrooms'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="bathrooms" class="form-label">Bathrooms</label>
                            <input type="number" class="form-control" id="bathrooms" name="bathrooms" value="<?= htmlspecialchars($_POST['bathrooms'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="contact_number" class="form-label">Contact Number</label>
                            <input type="text" class="form-control" id="contact_number" name="contact_number" required value="<?= htmlspecialchars($_POST['contact_number'] ?? '') ?>" placeholder="e.g., 0771234567">
                        </div>
                    </div>
                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" id="is_furnished" name="is_furnished" <?php echo (isset($_POST['is_furnished']) && $_POST['is_furnished'] == 1) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="is_furnished">Furnished</label>
                    </div>
                    <div class="mb-3 form-check">
                        <input type="checkbox" class="form-check-input" id="is_pet_friendly" name="is_pet_friendly" <?php echo (isset($_POST['is_pet_friendly']) && $_POST['is_pet_friendly'] == 1) ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="is_pet_friendly">Pet Friendly</label>
                    </div>
                    <div class="mb-3">
                        <label for="suitable_for" class="form-label">For whom? <span class="text-danger">*</span></label>
                        <select class="form-select" id="suitable_for" name="suitable_for" required>
                            <option value="">Select...</option>
                            <option value="girl" <?= (($_POST['suitable_for'] ?? '') === 'girl') ? 'selected' : '' ?>>For Girl</option>
                            <option value="boy" <?= (($_POST['suitable_for'] ?? '') === 'boy') ? 'selected' : '' ?>>For Boy</option>
                            <option value="couple" <?= (($_POST['suitable_for'] ?? '') === 'couple') ? 'selected' : '' ?>>For Couple</option>
                            <option value="family" <?= (($_POST['suitable_for'] ?? '') === 'family') ? 'selected' : '' ?>>For Family</option>
                        </select>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-lg">Add Property</button>
        </form>
    </div>

    <footer class="footer bg-dark text-white text-center py-3 mt-5">
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> Bordim.lk. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Image preview functionality
        document.getElementById('images').addEventListener('change', function(e) {
            const previewContainer = document.getElementById('image-preview');
            previewContainer.innerHTML = '';
            
            const files = e.target.files;
            for (let i = 0; i < files.length; i++) {
                const file = files[i];
                if (file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        const previewItem = document.createElement('div');
                        previewItem.className = 'image-preview-item';
                        
                        const img = document.createElement('img');
                        img.src = e.target.result;
                        img.className = 'image-preview';
                        img.alt = 'Preview';
                        
                        const removeBtn = document.createElement('button');
                        removeBtn.type = 'button';
                        removeBtn.className = 'remove-image';
                        removeBtn.innerHTML = '×';
                        removeBtn.onclick = function() {
                            previewItem.remove();
                        };
                        
                        previewItem.appendChild(img);
                        previewItem.appendChild(removeBtn);
                        previewContainer.appendChild(previewItem);
                    };
                    reader.readAsDataURL(file);
                }
            }
        });
    </script>
</body>
</html>
