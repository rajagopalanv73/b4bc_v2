<?php
// index.php (login)
session_start();

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginUser = trim($_POST['username'] ?? '');
    $loginPass = $_POST['password'] ?? '';

    // Admin user — always hardcoded
    $users = [
        'b4bc_admin' => '@Admin2026',
    ];

    // Dynamically add zone users from DB: b4bc_{zone} => @{TitleCase}2026
    // NOTE: members_db.php re-uses $username/$password for DB creds, so we
    // saved the posted values as $loginUser/$loginPass above.
    require __DIR__ . '/people/members_db.php';
    $zRes = $mysqli->query("SELECT DISTINCT member_zone FROM b4b_members WHERE member_zone != '' AND member_zone IS NOT NULL");
    if ($zRes) {
        while ($zRow = $zRes->fetch_assoc()) {
            $z = trim($zRow['member_zone']);
            $userKey = 'b4bc_' . strtolower($z); // e.g. b4bc_mumbai
            $userPass = '@' . ucwords(strtolower($z)) . '2026'; // e.g. @Mumbai2026
            $users[$userKey] = $userPass;
        }
    }

    $login_ok = false;

    if (isset($users[$loginUser]) && $users[$loginUser] === $loginPass) {
        $login_ok = true;
        $_SESSION['b4bc_user'] = $loginUser;
        $_SESSION['b4b_logged_in'] = true;
        header('Location: people/dashboard.php');
        exit;
    }
    if (!$login_ok) {
        $message = 'Invalid username or password';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>B4BC Members Viewer Login</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Optional: Bootstrap 5 for styling -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container d-flex justify-content-center align-items-center" style="min-height: 100vh;">
    <div class="card shadow-sm" style="max-width: 400px; width: 100%;">
        <div class="card-body">
            <h3 class="card-title mb-3 text-center">B4BC Members Viewer Login</h3>

            <?php if ($message): ?>
                <div class="alert alert-danger">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php
endif; ?>

            <form method="post" action="">
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input
                        type="text"
                        class="form-control"
                        id="username"
                        name="username"
                        required>
<!--                        value="b4bc_admin"-->
<!--                        readonly-->
<!--                    >-->
<!--                    <div class="form-text">Default admin username is fixed as <strong>b4bc_admin</strong>.</div>-->
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <input
                        type="password"
                        class="form-control"
                        id="password"
                        name="password"
                        required
                    >
                </div>

                <button type="submit" class="btn btn-primary w-100">Login</button>
            </form>
        </div>
    </div>
</div>

<!-- Optional Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

