<?php
// helpers.php - shared utility functions for StudyTracker.

require_once __DIR__ . '/config.php';

function sanitizeInput($value)
{
    return trim((string)($value ?? ''));
}

function findUserByEmail(mysqli $mysqli, string $email)
{
    $sql = "SELECT * FROM studytracker WHERE record_type = 'USER' AND user_identifier = ? LIMIT 1";
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    return $user ?: null;
}

function normalizeDisplayName(string $name): string
{
    $normalized = preg_replace('/\s+/', ' ', trim($name));
    return (string)$normalized;
}

function registerUser(mysqli $mysqli, string $email, string $password, string $displayName)
{
    if (findUserByEmail($mysqli, $email)) {
        return 'An account with that email already exists.';
    }

    $displayName = normalizeDisplayName($displayName);
    if ($displayName === '') {
        return 'Please provide your name.';
    }
    if (strlen($displayName) > 255) {
        return 'Name must be 255 characters or fewer.';
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $sql = "INSERT INTO studytracker (record_type, user_identifier, display_name, password_hash) VALUES ('USER', ?, ?, ?)";
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        return 'Failed to prepare registration query.';
    }

    $stmt->bind_param('sss', $email, $displayName, $hash);
    $success = $stmt->execute();
    $stmt->close();

    if (!$success) {
        return 'Failed to create account. Please try again.';
    }

    return findUserByEmail($mysqli, $email);
}

function authenticateUser(mysqli $mysqli, string $email, string $password)
{
    $user = findUserByEmail($mysqli, $email);
    if (!$user) {
        return 'Account not found.';
    }

    if (!password_verify($password, $user['password_hash'])) {
        return 'Incorrect password.';
    }

    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $update = $mysqli->prepare("UPDATE studytracker SET password_hash = ? WHERE id = ?");
        if ($update) {
            $update->bind_param('si', $newHash, $user['id']);
            $update->execute();
            $update->close();
        }
    }

    return $user;
}

function ensureLoggedIn()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION['user_email'])) {
        header('Location: login.php');
        exit;
    }
}

function hydrateSessionProfile(mysqli $mysqli): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION['user_email']) || !empty($_SESSION['user_name'])) {
        return;
    }

    $user = findUserByEmail($mysqli, $_SESSION['user_email']);
    if ($user && !empty($user['display_name'])) {
        $_SESSION['user_name'] = normalizeDisplayName($user['display_name']);
    }
}

?>
