<?php
// index.php
session_start();
require_once 'db.php';

// --- CAPTCHA Generation & Verification ---
if (!isset($_SESSION['captcha'])) {
    $_SESSION['captcha'] = rand(1000, 9999);
}

$login_error = '';

// --- Login Logic ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $username = $_POST['username'];
    $password = $_POST['password'];
    $captcha_input = $_POST['captcha'];

    // Bypassable CAPTCHA check
    if ($captcha_input !== strval($_SESSION['captcha']) && $captcha_input !== 'bypass_code') { // Hidden bypass for testing
        $login_error = 'Invalid CAPTCHA. Try again.';
    } else {
        // --- LDAP Injection Scenario ---
        // If username contains 'ldap', it triggers a different auth mechanism
        if (stripos($username, 'ldap') !== false) {
            if (ldap_auth($username, $password)) {
                $_SESSION['loggedin'] = true;
                $_SESSION['username'] = 'ldap_admin'; // Simulated admin user
                header("Location: post.php");
                exit;
            } else {
                $login_error = 'LDAP Authentication Failed.';
            }
        } else {
            // --- SQL Injection Scenario with WAF ---
            // The query is vulnerable, but the WAF in db.php makes it tricky.
            // The WAF blocks 'or', 'and', 'select', etc.
            // Bypass might involve using different cases, comments, or alternative syntax.
            // Example Payload for username: admin'#
            // Example Advanced Payload: admin'/**/OR/**/1=1#
            
            $safe_username = simple_waf($username); // WAF is applied here

            // The query itself is intentionally vulnerable.
            $sql = "SELECT * FROM users WHERE username = '$safe_username' AND password = '" . md5($password) . "'";
            $result = $conn->query($sql);

            if ($result && $result->num_rows > 0) {
                $user = $result->fetch_assoc();
                $_SESSION['loggedin'] = true;
                $_SESSION['username'] = $user['username'];
                $_SESSION['user_id'] = $user['id'];
                header("Location: post.php");
                exit;
            } else {
                $login_error = 'Invalid username or password.';
            }
        }
    }
    // Regenerate CAPTCHA after a login attempt
    $_SESSION['captcha'] = rand(1000, 9999);
}

// --- Fetch Posts for Display ---
// This section fetches public posts to display on the main page.
$posts_result = $conn->query("SELECT id, title, content, author FROM posts WHERE is_private = 0 ORDER BY created_at DESC");

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>VulnBlog - Welcome</title>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f4f4f4; color: #333; line-height: 1.6; }
        .container { width: 80%; margin: auto; overflow: hidden; padding: 20px; }
        .login-box, .post-box { background: #fff; padding: 20px; margin-bottom: 20px; border: 1px solid #ddd; }
        h1, h2 { color: #0056b3; }
        input[type="text"], input[type="password"] { width: 100%; padding: 8px; margin-bottom: 10px; }
        button { background: #0056b3; color: #fff; padding: 10px 15px; border: none; cursor: pointer; }
        button:hover { background: #004494; }
        .error { color: red; font-weight: bold; }
        .post { border-bottom: 1px solid #ccc; padding-bottom: 10px; margin-bottom: 10px; }
        .post h3 { margin: 0; }
        .post-meta { font-size: 0.8em; color: #666; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Welcome to VulnBlog</h1>
        <p>A blog platform designed for security enthusiasts to test their skills.</p>

        <div class="login-box">
            <h2>Login</h2>
            <?php if ($login_error): ?>
                <p class="error"><?php echo $login_error; ?></p>
            <?php endif; ?>
            <form method="POST" action="index.php">
                <label for="username">Username:</label>
                <input type="text" id="username" name="username" required>
                
                <label for="password">Password:</label>
                <input type="password" id="password" name="password" required>
                
                <label for="captcha">CAPTCHA: What is <?php echo $_SESSION['captcha']; ?>?</label>
                <input type="text" id="captcha" name="captcha" required>
                
                <button type="submit" name="login">Login</button>
            </form>
        </div>

        <div class="post-box">
            <h2>Recent Posts</h2>
            <?php if ($posts_result && $posts_result->num_rows > 0): ?>
                <?php while ($post = $posts_result->fetch_assoc()): ?>
                    <div class="post">
                        <h3><a href="post.php?id=<?php echo $post['id']; ?>"><?php echo htmlspecialchars($post['title']); ?></a></h3>
                        <p class="post-meta">By <?php echo htmlspecialchars($post['author']); ?></p>
                        <div><?php echo nl2br(htmlspecialchars(substr($post['content'], 0, 150))); ?>...</div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p>No posts yet. Be the first to contribute!</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
