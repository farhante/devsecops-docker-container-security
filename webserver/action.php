<?php
session_start();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed');
}

$token = $_POST['csrf_token'] ?? '';
if (!is_string($token) || empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $token)) {
    http_response_code(403);
    exit('Invalid request token');
}

$fullname = trim((string)($_POST['fullname'] ?? ''));
$suggestion = trim((string)($_POST['suggestion'] ?? ''));
if ($fullname === '' || mb_strlen($fullname) > 64 ||
    $suggestion === '' || mb_strlen($suggestion) > 5000) {
    http_response_code(400);
    exit('Please provide a username (maximum 64 characters) and a suggestion (maximum 5000 characters).');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli(
        getenv('MYSQL_HOST') ?: 'database',
        getenv('MYSQL_USER') ?: 'wwwclient23',
        getenv('MYSQL_PASSWORD') ?: '',
        getenv('MYSQL_DATABASE') ?: 'csvs23db'
    );
    $conn->set_charset('utf8mb4');
    $stmt = $conn->prepare("INSERT INTO suggestion (fullname, suggestion) VALUES (?, ?)");
    $stmt->bind_param("ss", $fullname, $suggestion);
    $stmt->execute();
    $stmt->close();
    $conn->close();
    unset($_SESSION['csrf_token']);
    header('Location: /index.php', true, 303);
    exit;
} catch (Throwable $e) {
    http_response_code(503);
    error_log('Suggestion insert failed: ' . $e->getMessage());
    exit('The suggestion could not be saved. Please try again later.');
}
