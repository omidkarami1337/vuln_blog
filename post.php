<?php
// post.php
session_start();
require_once 'db.php';

if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: index.php");
    exit;
}

$message = '';
$error = '';

// --- CSRF Token Generation (Intentionally weak) ---
// The token is just a base64 encoded timestamp, making it predictable.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = base64_encode(time());
}
$csrf_token = $_SESSION['csrf_token'];

// --- Post Submission & File Upload Logic ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_post'])) {
    // Weak CSRF check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $csrf_token) {
        die('Invalid CSRF token!');
    }

    $title = $_POST['title'];
    $content = $_POST['content']; // Stored XSS vulnerability here
    $is_private = isset($_POST['is_private']) ? 1 : 0;
    $author = $_SESSION['username'];
    $user_id = $_SESSION['user_id'];
    $image_path = '';

    // --- File Upload Vulnerability ---
    if (isset($_FILES['post_image']) && $_FILES['post_image']['error'] == 0) {
        $upload_dir = 'uploads/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $file_name = basename($_FILES['post_image']['name']);
        $target_file = $upload_dir . $file_name;
        
        // Incomplete MIME type check (can be bypassed)
        $mime_type = mime_content_type($_FILES['post_image']['tmp_name']);
        if (in_array($mime_type, ['image/jpeg', 'image/png', 'image/gif'])) {
            // No check for file extension, allowing files like 'shell.php.jpg'
            // Also, no content validation (e.g., using getimagesize)
            if (move_uploaded_file($_FILES['post_image']['tmp_name'], $target_file)) {
                $image_path = $target_file;
                $message = 'File uploaded successfully.';
            } else {
                $error = 'Error moving uploaded file.';
            }
        } else {
            // This check is also flawed. A malicious user could upload a file with a valid image MIME type
            // but with malicious content inside (e.g., a polyglot file).
            // The real vulnerability is that the server might be configured to execute files from the 'uploads' dir.
            $error = 'Invalid file type. Only JPG, PNG, GIF are allowed. MIME detected: ' . $mime_type;
        }
    }

    // --- Stored XSS in Content ---
    // The content is not properly sanitized before being stored.
    // A simple filter is applied, but it's easy to bypass.
    // Example Payload: <scr<script>ipt>alert('XSS')</scr<script>ipt>
    $content = str_ireplace('<script>', '', $content);
    $content = str_ireplace('</script>', '', $content);

    if (empty($error)) {
        $stmt = $conn->prepare("INSERT INTO posts (user_id, title, content, author, image_path, is_private) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("issssi", $user_id, $title, $content, $author, $image_path, $is_private);
        if ($stmt->execute()) {
            $message .= ' Post created successfully!';
        } else {
            $error = 'Error creating post: ' . $stmt->error;
        }
        $stmt->close();
    }
    // Regenerate CSRF token after submission
    $_SESSION['csrf_token'] = base64_encode(time());
}

// --- Post Viewing Logic ---
$post = null;
if (isset($_GET['id'])) {
    $post_id = $_GET['id'];

    // --- IDOR & Race Condition Scenario ---
    // The query checks for is_private, but this can be manipulated.
    // An attacker needs to send a parallel request to a different endpoint
    // that temporarily makes the post public (simulated via a special header).
    
    $is_public_override = false;
    if (isset($_SERVER['HTTP_X_TEMP_ACCESS']) && $_SERVER['HTTP_X_TEMP_ACCESS'] === 'grant_me_access') {
        // This simulates a race condition where a temporary state allows access.
        // A real-world scenario might be a background job changing permissions.
        usleep(500000); // Sleep for 500ms to increase the chance of a race condition
        $is_public_override = true;
    }

    $sql = "SELECT * FROM posts WHERE id = ?";
    if (!$is_public_override) {
        // This is the normal query. An IDOR exists if an attacker can guess post IDs.
        // But for private posts, this check prevents access.
        $sql .= " AND (is_private = 0 OR user_id = " . intval($_SESSION['user_id']) . ")";
    }
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $post_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $post = $result->fetch_assoc();
    } else {
        $error = "Post not found or you don't have permission to view it.";
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>VulnBlog - Dashboard</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f4f4f4; color: #333; }
        .container { width: 80%; margin: auto; padding: 20px; }
        .form-box, .post-view { background: #fff; padding: 20px; margin-bottom: 20px; border: 1px solid #ddd; }
        h1, h2 { color: #0056b3; }
        input[type="text"], textarea { width: 100%; padding: 8px; margin-bottom: 10px; }
        button { background: #0056b3; color: #fff; padding: 10px 15px; border: none; cursor: pointer; }
        .message { color: green; }
        .error { color: red; }
        .post-content { margin-top: 20px; }
        .post-image { max-width: 100%; height: auto; }
        .logout { float: right; }
    </style>
</head>
<body>
    <div class="container">
        <a href="index.php?logout=1" class="logout">Logout</a>
        <h1>Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>!</h1>

        <div class="form-box">
            <h2>Create a New Post</h2>
            <?php if ($message): ?><p class="message"><?php echo $message; ?></p><?php endif; ?>
            <?php if ($error): ?><p class="error"><?php echo $error; ?></p><?php endif; ?>
            <form method="POST" action="post.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                
                <label for="title">Title:</label>
                <input type="text" id="title" name="title" required>
                
                <label for="content">Content:</label>
                <textarea id="content" name="content" rows="10" required></textarea>
                
                <label for="post_image">Image:</label>
                <input type="file" id="post_image" name="post_image">
                
                <label><input type="checkbox" name="is_private" value="1"> Make this post private</label>
                <br><br>
                <button type="submit" name="submit_post">Submit Post</button>
            </form>
        </div>

        <?php if ($post): ?>
        <div class="post-view">
            <!-- Reflected XSS here. The title is not sanitized on output. -->
            <h2><?php echo $post['title']; ?></h2>
            <p>By <?php echo htmlspecialchars($post['author']); ?></p>
            <?php if ($post['image_path']): ?>
                <img src="<?php echo htmlspecialchars($post['image_path']); ?>" alt="Post Image" class="post-image">
            <?php endif; ?>
            <!-- Stored XSS from the content is rendered here -->
            <div class="post-content"><?php echo $post['content']; ?></div>
        </div>
        <?php elseif (isset($_GET['id'])): ?>
        <div class="post-view">
             <p class="error">Post not found or access denied.</p>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>
