<?php
session_start();
require_once __DIR__ . '/config.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pw = $_POST['password'] ?? '';
    if ($pw === get_app_password()) {
        $_SESSION['gulf_optics_logged_in'] = true;
        header('Location: index.php');
        exit;
    } else {
        $error = 'Incorrect password. Try again.';
    }
}
if (!empty($_SESSION['gulf_optics_logged_in'])) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Gulf Optics — Sign in</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div id="login-screen">
  <form class="login-card" method="post">
    <div class="brandmark"></div>
    <h1>Gulf Optics</h1>
    <p class="tag">Order &amp; billing portal — staff sign-in</p>
    <input type="password" name="password" placeholder="Enter password" autofocus />
    <div class="login-err"><?= htmlspecialchars($error) ?></div>
    <button type="submit">Sign in</button>
    <p class="login-hint">Forgot password? Change it from Settings once signed in, or edit APP_PASSWORD in config.php.</p>
  </form>
</div>
</body>
</html>
