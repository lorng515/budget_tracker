<?php
session_start();
require_once 'db.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'សូមបញ្ចូល Email និង Password។';
    } elseif ($password !== '123456') {
        $error = 'Password ត្រូវតែជា 123456។';
    } else {
        // ពិនិត្យមើលថាតើមាន Email នេះក្នុងតារាង Users ឬនៅ
        $stmt = $pdo->prepare("SELECT user_id, name, email FROM Users WHERE email = :email LIMIT 1");
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            // បើមិនទាន់មាន Email នេះទេ បង្កើត User ថ្មីឱ្យដោយស្វ័យប្រវត្តិ
            $defaultName = ucfirst(strstr($email, '@', true) ?: 'User');
            $hashedPass = password_hash('123456', PASSWORD_DEFAULT);

            $insertStmt = $pdo->prepare("
                INSERT INTO Users (name, email, password)
                VALUES (:name, :email, :password)
            ");
            $insertStmt->execute([
                ':name' => $defaultName,
                ':email' => $email,
                ':password' => $hashedPass
            ]);

            $userId = (int) $pdo->lastInsertId();
            $userName = $defaultName;
        } else {
            $userId = (int) $user['user_id'];
            $userName = $user['name'];
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_name'] = $userName;
        $_SESSION['user_email'] = $email;

        header('Location: index.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Budget Tracking System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center min-vh-100 py-4">
<div class="container" style="max-width: 440px;">
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
            <h4 class="fw-bold mb-1">Sign In</h4>
            <p class="text-muted small mb-4">Budget Tracking System</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger py-2 small" role="alert">
                    <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php">
                <div class="mb-3">
                    <label for="email" class="form-label small fw-semibold">Email</label>
                    <input type="email" id="email" name="email" class="form-control"
                           placeholder="any@example.com"
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label small fw-semibold">Password</label>
                    <input type="password" id="password" name="password" class="form-control"
                           placeholder="123456" required>
                </div>

                <button type="submit" class="btn btn-primary w-100 fw-semibold">Login</button>
            </form>

            <!-- <div class="mt-3 pt-3 border-top small text-muted">
                Any Email + Password: <code>123456</code>
            </div> -->
        </div>
    </div>
</div>
</body>
</html>