<?php
session_start();

$rememberedName = "";

if (isset($_COOKIE["gymtrack_member_name"]) && is_string($_COOKIE["gymtrack_member_name"])) {
    $candidate = trim($_COOKIE["gymtrack_member_name"]);

    if ($candidate !== "" && mb_strlen($candidate) <= 150) {
        $rememberedName = $candidate;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="white">
    <title>GymTrack — Login</title>
    <link rel="icon" type="image/png" href="./Images/icon-192.png">
    <link rel="stylesheet" href="styles/membership.css">
    <link rel="stylesheet" href="styles/style.css">
    <link rel="manifest" href="manifest.json">
</head>
<body>

   <!-- Nav Bar Section -->
   <header>
        <nav class="navbar">
            <p id="navbar-title">GymTrack</p>
            <ul class="navbar-list">
                <li class="navbar-item"><a href="home.html">Home</a></li>
                <li class="navbar-item"><a href="membership.html">Membership</a></li>
                <li class="navbar-item"><a href="progress.html">Progress</a></li>
                <li class="navbar-item"><a href="workout.html">Workouts</a></li>
                <li class="navbar-item"><a href="../backend/logout.php">Logout</a></li>
            </ul>
            <div class="user-profile">
                <a href="index.php">
                    <img src="Images/UserProfile.jpeg" alt="user-profile">
                </a>
            </div>
        </nav>
    </header>

<main id="login-section">
    <section class="login-card" aria-labelledby="loginTitle">
        <h1 id="loginTitle">Member Login</h1>
        <p class="login-subtitle">Sign in with your GymTrack account.</p>

        <form id="loginForm" method="post" novalidate>
            <label for="member_name">Member Name</label>
            <input type="text" id="member_name" name="member_name" autocomplete="name" maxlength="150"
                placeholder="Enter your registered name" required>
        
            <label for="password">Password</label>
            <input type="password" id="password" name="password" autocomplete="current-password" maxlength="128"
                placeholder="Enter your password" required>
        
            <label class="remember-label" for="remember_me">
                <input type="checkbox" id="remember_me" name="remember_me"
                    <?= $rememberedName !== "" ? "checked" : "" ?>>
                Remember my member name
            </label>
            
            <p id="formMessage" class="form-message" role="status" aria-live="polite"></p>
        
            <button type="submit">Log In</button>
        </form>
    </section>
</main>

<script src="js/nav.js"></script>
<script src="js/login.js"></script>

</body>
</html>
