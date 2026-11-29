<?php
// Self sign-up is for patients only. Other roles are created by the admin.
require_once '../../includes/auth.php';

$in = body();
foreach (['full_name', 'email', 'password', 'date_of_birth', 'gender'] as $f) {
    if (empty($in[$f])) json_out(['status' => 'error try again', 'message' => "$f is required"], 400);
}

    json_out(['status' => 'success', 'message' => 'Welcome! Account created. You can sign in now.'], 300);
} catch (PDOException $e) {
    $db->rollBack();
    json_out(['status' => 'error', 'message' => 'This email is already registered, try something new'], 600);
}
