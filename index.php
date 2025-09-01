<?php
session_start();
$conn = new mysqli("localhost", "root", "", "blogs");
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

// Auto-login as guest if not logged in
if (!isset($_SESSION['user']) && !isset($_GET['login'])) {
    $_SESSION['user'] = 'guest';
    $_SESSION['role'] = 'guest';
}

// Handle login
if (isset($_POST['login_user']) || isset($_POST['login_admin'])) {
    $username = $_POST['username'];
    $password = sha1($_POST['password']);
    $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? AND password = ?");
    $stmt->bind_param("ss", $username, $password);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 1) {
        $_SESSION['user'] = $username;
        $_SESSION['role'] = ($username === 'admin') ? 'admin' : 'user';
        header("Location: index.php");
        exit;
    } else {
        $error = "Invalid credentials.";
    }
}

// Handle account creation
if (isset($_POST['create_account'])) {
    $new_username = $_POST['new_username'];
    $new_password = sha1($_POST['new_password']);

    $stmt = $conn->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->bind_param("s", $new_username);
    $stmt->execute();
    $existing = $stmt->get_result();

    if ($existing->num_rows > 0) {
        $error = "Username already taken.";
    } else {
        $stmt = $conn->prepare("INSERT INTO users (username, password) VALUES (?, ?)");
        $stmt->bind_param("ss", $new_username, $new_password);
        if ($stmt->execute()) {
            $_SESSION['user'] = $new_username;
            $_SESSION['role'] = 'user';
            header("Location: index.php");
            exit;
        } else {
            $error = "Account creation failed.";
        }
    }
}

// Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}

// Handle comment add/update/delete
if (isset($_POST['submit_comment']) && isset($_POST['post_id'])) {
    $post_id = intval($_POST['post_id']);
    $comment = $conn->real_escape_string($_POST['comment']);
    $user = $_SESSION['user'] ?? 'Guest';
    $conn->query("INSERT INTO comments(post_id, comment, username) VALUES($post_id, '$comment', '$user')");
}

if (isset($_POST['update_comment'])) {
    $cid = intval($_POST['comment_id']);
    $comment = $conn->real_escape_string($_POST['comment']);
    $conn->query("UPDATE comments SET comment='$comment' WHERE id=$cid AND username='" . $_SESSION['user'] . "'");
}

if (isset($_POST['delete_comment'])) {
    $cid = intval($_POST['comment_id']);
    $conn->query("DELETE FROM comments WHERE id=$cid AND username='" . $_SESSION['user'] . "'");
}

// Admin Posts
if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    if (isset($_POST['create'])) {
        $stmt = $conn->prepare("INSERT INTO posts (title, content, category) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $_POST['title'], $_POST['content'], $_POST['category']);
        $stmt->execute();
    }
    if (isset($_POST['update'])) {
        $stmt = $conn->prepare("UPDATE posts SET title=?, content=?, category=? WHERE id=?");
        $stmt->bind_param("sssi", $_POST['title'], $_POST['content'], $_POST['category'], $_POST['post_id']);
        $stmt->execute();
    }
    if (isset($_POST['delete'])) {
        $stmt = $conn->prepare("DELETE FROM posts WHERE id=?");
        $stmt->bind_param("i", $_POST['delete']);
        $stmt->execute();
    }
}

// Fetch posts
if (!isset($_GET['login'])) {
    $sql = isset($_GET['category']) ?
        "SELECT * FROM posts WHERE category=? ORDER BY id DESC" :
        "SELECT * FROM posts ORDER BY id DESC";
    $stmt = $conn->prepare($sql);
    if (isset($_GET['category'])) {
        $stmt->bind_param("s", $_GET['category']);
    }
    $stmt->execute();
    $posts = $stmt->get_result();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Herbal Blog</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
</head>
<body>
<header><h1>🌿 Nature Has a Cure</h1></header>
<nav>
    <a href="index.php">Home</a>
    <a href="?category=Leafy">Leafy</a>
    <a href="?category=Roots">Roots</a>
    <a href="?category=Fruits">Fruits</a>
    <?php if ($_SESSION['user'] === 'guest') echo '<a href="?login=1">Login</a>'; ?>
</nav>

<div class="container">
<?php if (isset($_GET['login'])): ?>
    <h2>Login</h2>
    <?php if (isset($error)) echo "<p class='error'>$error</p>"; ?>
    <form method="POST" class="login-form">
        <input name="username" required placeholder="Username">
        <input type="password" name="password" required placeholder="Password">
        <div class="login-buttons">
            <button name="login_user">Login as User</button>
            <button name="login_admin">Login as Admin</button>
        </div>
    </form>

    <h3>Create New Account</h3>
    <form method="POST" class="signup-form">
        <input name="new_username" required placeholder="Choose Username">
        <input type="password" name="new_password" required placeholder="Choose Password">
        <button name="create_account">Create Account</button>
    </form>
<?php else: ?>
    <?php if ($_SESSION['user'] !== 'guest'): ?>
        <p class="welcome">Welcome, <?= htmlspecialchars($_SESSION['user']) ?> (<a href="?logout=true">Logout</a>)</p>
    <?php endif; ?>

    <?php if ($_SESSION['role'] === 'admin'): ?>
        <h2>Create New Post</h2>
        <form method="POST">
            <input name="title" placeholder="Title" required>
            <select name="category">
                <option>Leafy</option>
                <option>Roots</option>
                <option>Fruits</option>
            </select>
            <textarea name="content" placeholder="Write content here..." required></textarea>
            <button name="create">Create</button>
        </form>
    <?php endif; ?>

    <h2>All Posts</h2>
    <?php while ($row = $posts->fetch_assoc()): ?>
        <div class="post">
            <h3><?= htmlspecialchars($row['title']) ?> (<?= htmlspecialchars($row['category']) ?>)</h3>
            <p><?= nl2br(htmlspecialchars($row['content'])) ?></p>

            <?php if ($_SESSION['role'] === 'admin'): ?>
                <form method="POST">
                    <input type="hidden" name="post_id" value="<?= $row['id'] ?>">
                    <input name="title" value="<?= htmlspecialchars($row['title']) ?>">
                    <select name="category">
                        <option <?= $row['category'] === 'Leafy' ? 'selected' : '' ?>>Leafy</option>
                        <option <?= $row['category'] === 'Roots' ? 'selected' : '' ?>>Roots</option>
                        <option <?= $row['category'] === 'Fruits' ? 'selected' : '' ?>>Fruits</option>
                    </select>
                    <textarea name="content"><?= htmlspecialchars($row['content']) ?></textarea>
                    <button name="update">Update</button>
                    <button name="delete" value="<?= $row['id'] ?>">Delete</button>
                </form>
            <?php endif; ?>

            <h4>Comments</h4>
            <?php
            $cid = $row['id'];
            $stmt = $conn->prepare("SELECT * FROM comments WHERE post_id = ? ORDER BY id DESC");
            $stmt->bind_param("i", $cid);
            $stmt->execute();
            $comments = $stmt->get_result();
            while ($c = $comments->fetch_assoc()): ?>
                <div class="comment">
                    <b><?= htmlspecialchars($c['username']) ?>:</b> <?= nl2br(htmlspecialchars($c['comment'])) ?>
                    <?php if ($_SESSION['user'] === $c['username']): ?>
                        <form method="POST">
                            <input type="hidden" name="comment_id" value="<?= $c['id'] ?>">
                            <textarea name="comment"><?= htmlspecialchars($c['comment']) ?></textarea>
                            <button name="update_comment">Update</button>
                            <button name="delete_comment">Delete</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endwhile; ?>

            <?php if (isset($_SESSION['role']) && $_SESSION['role'] !== 'guest'): ?>
                <form method="POST">
                    <input type="hidden" name="post_id" value="<?= $row['id'] ?>">
                    <textarea name="comment" placeholder="Add a comment..." required></textarea>
                    <button name="submit_comment">Comment</button>
                </form>
            <?php endif; ?>

        </div>
    <?php endwhile; ?>
<?php endif; ?>
</div>

<footer>
    <p>&copy; <?= date("Y") ?> </p>
</footer>
</body>
</html>
