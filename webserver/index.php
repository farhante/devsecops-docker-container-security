<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$servername = getenv('MYSQL_HOST') ?: 'database';
$username = getenv('MYSQL_USER') ?: 'wwwclient23';
$password = getenv('MYSQL_PASSWORD') ?: '';
$dbname = getenv('MYSQL_DATABASE') ?: 'csvs23db';

try {
    $conn = new mysqli($servername, $username, $password, $dbname);
    $conn->set_charset('utf8mb4');
    $stmt = $conn->prepare("SELECT fullname, suggestion FROM suggestion ORDER BY id DESC");
    $stmt->execute();
    $stmt->bind_result($cuser, $csuggestion);

    session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    $rows = [];
    while ($stmt->fetch()) {
        $rows[] = [$cuser, $csuggestion];
    }
    $stmt->close();
    $conn->close();
} catch (Throwable $e) {
    http_response_code(503);
    error_log('Application database error: ' . $e->getMessage());
    $rows = [];
    $db_error = 'The suggestion service is temporarily unavailable.';
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Staff Suggestions</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <main class="container">
    <h1>Staff Suggestions</h1>
    <h3>Share your constructive ideas to improve our workplace!</h3>
    <?php if (!empty($db_error)): ?><p class="error"><?= h($db_error) ?></p><?php endif; ?>
    <form action="action.php" method="post">
      <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token'] ?? '') ?>">
      <label for="fullname">Username:</label>
      <input type="text" id="fullname" name="fullname" maxlength="64" required>
      <label for="suggestion">Suggestion:</label>
      <textarea id="suggestion" name="suggestion" rows="5" maxlength="5000" required></textarea>
      <button type="submit">Submit Suggestion</button>
    </form>
    <p>Submit your suggestions to help us create a better working environment.</p>
    <table>
      <thead><tr><th>User</th><th>Suggestion</th></tr></thead>
      <tbody>
      <?php foreach ($rows as [$user, $suggestion]): ?>
        <tr><td><?= h($user) ?></td><td><?= h($suggestion) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </main>
</body>
</html>
