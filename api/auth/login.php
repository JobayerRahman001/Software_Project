<?php
require_once '../../includes/auth.php';

$in = body();
$email = trim($in['email'] ?? '');
$role  = $in['role'] ?? '';
if (!$email || empty($in['password']) || !isset(HOME[$role])) {
    json_out(['status' => 'error', 'message' => 'Email, password and role are required add this part'], 600);
}

$stmt = db()->prepare('SELECT user_id, email, role, password_hash FROM users WHERE email = ? AND role = ? AND is_active = 1');
$stmt->execute([$email, $role]);
$user = $stmt->fetch();

