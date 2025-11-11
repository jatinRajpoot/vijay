<?php
session_start();
require_once __DIR__ . '/helpers.php';

if (!empty($_SESSION['user_email'])) {
    header('Location: dashboard.php');
    exit;
}

$activeTab = 'login';
$message = '';
$messageType = 'error';
$formValues = [
    'login_email' => '',
    'register_email' => '',
    'register_name' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $email = strtolower(sanitizeInput($_POST['email'] ?? ''));
    $password = trim($_POST['password'] ?? '');
    $displayName = '';

    if ($action === 'register') {
        $displayName = normalizeDisplayName(sanitizeInput($_POST['display_name'] ?? ''));
        $formValues['register_name'] = $displayName;
        $formValues['register_email'] = $email;
        $activeTab = 'register';
    } else {
        $formValues['login_email'] = $email;
        $activeTab = 'login';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = 'Please provide a valid email address.';
    } elseif (strlen($password) < 6) {
        $message = 'Password must be at least 6 characters.';
    } else {
        if ($action === 'register') {
            $confirm = trim($_POST['confirm_password'] ?? '');
            if ($displayName === '') {
                $message = 'Please enter your name.';
            } elseif (strlen($displayName) > 255) {
                $message = 'Name must be 255 characters or fewer.';
            } elseif ($password !== $confirm) {
                $message = 'Passwords do not match.';
            } else {
                $result = registerUser($mysqli, $email, $password, $displayName);
                if (is_array($result)) {
                    $_SESSION['user_email'] = $result['user_identifier'];
                    $_SESSION['user_name'] = normalizeDisplayName($result['display_name'] ?? '');
                    header('Location: dashboard.php');
                    exit;
                } else {
                    $message = $result;
                }
            }
        } else {
            $result = authenticateUser($mysqli, $email, $password);
            if (is_array($result)) {
                $_SESSION['user_email'] = $result['user_identifier'];
                $_SESSION['user_name'] = normalizeDisplayName($result['display_name'] ?? '');
                header('Location: dashboard.php');
                exit;
            } else {
                $message = $result;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>StudyTracker · Access</title>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>
    <div class="loading-overlay active">
        <div class="spinner"></div>
    </div>

    <section class="main-card fade-in" style="width: min(540px, 100%);" role="main">
        <header class="reveal is-visible" style="text-align: center; display: grid; gap: 14px;">
            <span class="pill">Welcome back</span>
            <h1 class="section-title">Access StudyTracker</h1>
            <p class="lead" style="margin-bottom: 0;">Create an account to start logging your study sessions or sign back in to keep the streak alive. Your progress and motivation await.</p>
        </header>

        <div class="auth-tabs" style="margin-top: 30px;">
            <div class="chip-group" style="justify-content: center; margin-bottom: 24px;">
                <button type="button" class="chip <?php echo $activeTab === 'login' ? 'is-active' : ''; ?>" data-toggle-target="#login-card" data-toggle-sibling="#register-card">Sign In</button>
                <button type="button" class="chip <?php echo $activeTab === 'register' ? 'is-active' : ''; ?>" data-toggle-target="#register-card" data-toggle-sibling="#login-card">Create Account</button>
            </div>

            <div class="form-card reveal <?php echo $activeTab === 'login' ? '' : 'hidden'; ?>" id="login-card">
                <h2 class="section-title" style="font-size: 1.35rem;">Sign in</h2>
                <?php if (!empty($message) && $activeTab === 'login'): ?>
                    <div class="alert alert-error"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div>
                    <span class="hidden" data-toast-message data-toast-tone="error"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></span>
                <?php endif; ?>
                <form method="post" autocomplete="off" class="reveal">
                    <div class="field">
                        <label for="login-email">Email</label>
                        <input type="email" id="login-email" name="email" placeholder="you@example.com" required autofocus value="<?php echo htmlspecialchars($formValues['login_email'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="field">
                        <label for="login-password">Password</label>
                        <input type="password" id="login-password" name="password" placeholder="Minimum 6 characters" required>
                        <small class="helper">Passwords are securely stored using modern hashing.</small>
                    </div>
                    <input type="hidden" name="action" value="login">
                    <button type="submit" class="btn" style="width: 100%;">Log in</button>
                </form>
            </div>

            <div class="form-card reveal <?php echo $activeTab === 'register' ? '' : 'hidden'; ?>" id="register-card">
                <h2 class="section-title" style="font-size: 1.35rem;">Create account</h2>
                <?php if (!empty($message) && $activeTab === 'register'): ?>
                    <div class="alert alert-error"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div>
                    <span class="hidden" data-toast-message data-toast-tone="error"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></span>
                <?php endif; ?>
                <form method="post" autocomplete="off" class="reveal">
                    <div class="field">
                        <label for="register-name">Name</label>
                        <input type="text" id="register-name" name="display_name" placeholder="Your full name" required value="<?php echo htmlspecialchars($formValues['register_name'], ENT_QUOTES, 'UTF-8'); ?>">
                        <small class="helper">We use this to personalize your greetings.</small>
                    </div>
                    <div class="field">
                        <label for="register-email">Email</label>
                        <input type="email" id="register-email" name="email" placeholder="you@example.com" required value="<?php echo htmlspecialchars($formValues['register_email'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="field">
                        <label for="register-password">Password</label>
                        <input type="password" id="register-password" name="password" placeholder="Minimum 6 characters" required>
                        <small class="helper">Use 8+ characters with a mix of letters and numbers.</small>
                    </div>
                    <div class="field">
                        <label for="confirm-password">Confirm password</label>
                        <input type="password" id="confirm-password" name="confirm_password" placeholder="Repeat password" required>
                    </div>
                    <input type="hidden" name="action" value="register">
                    <button type="submit" class="btn" style="width: 100%;">Sign up</button>
                </form>
            </div>
        </div>
    </section>

    <div class="toast" role="status" aria-live="polite"></div>

    <script src="assets/js/main.js"></script>
</body>
</html>
