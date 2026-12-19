<?php
declare(strict_types=1);

require_once __DIR__ . '/engine.php';

function roadqa_post(PDO $db, ?array $user): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        throw new RuntimeException('This action requires a POST request.');
    }
    roadqa_verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    switch ($action) {
        case 'login':
            roadqa_login($db);
            return;
        case 'setup_admin':
            roadqa_setup_admin($db);
            return;
        case 'forgot_password':
            roadqa_forgot_password($db);
            return;
        case 'reset_password':
            roadqa_reset_password($db);
            return;
        case 'logout':
            roadqa_require_user($user);
            roadqa_logout($db, $user);
            return;
        case 'change_password':
            roadqa_require_user($user);
            roadqa_change_password($db, $user);
            return;
        case 'create_team_member':
            roadqa_require_admin($user);
            roadqa_create_team_member($db, $user);
            return;
        case 'edit_team_member':
            roadqa_require_admin($user);
            roadqa_edit_team_member($db, $user);
            return;
        case 'delete_team_member':
            roadqa_require_admin($user);
            roadqa_delete_team_member($db, $user);
            return;
        case 'save_site_settings':
            roadqa_require_admin($user);
            roadqa_save_site_settings($db, $user);
            return;
        case 'create_work_item':
            roadqa_require_admin($user);
            roadqa_create_work_item($db, $user);
            return;
        case 'update_client_review':
            roadqa_require_admin($user);
            roadqa_update_client_review($db, $user);
            return;
        case 'submit_work':
            roadqa_require_user($user);
            roadqa_submit_work($db, $user);
            return;
        case 'review_work':
            roadqa_require_admin($user);
            roadqa_review_work($db, $user);
            return;
        case 'run_qa':
            roadqa_require_admin($user);
            roadqa_run_work_qa($db, $user);
            return;
        case 'run_manual_qa':
            roadqa_require_admin($user);
            roadqa_run_manual_qa($db, $user);
            return;
        case 'load_segments_schema':
            roadqa_require_admin($user);
            roadqa_load_segments_schema($db, $user);
            return;
        case 'load_segments_samples':
            roadqa_require_admin($user);
            roadqa_load_segments_samples($db, $user);
            return;
        case 'validate_segments_sample':
            roadqa_require_admin($user);
            roadqa_validate_segments_sample($db, $user);
            return;
        case 'assign_segments_task':
            roadqa_require_admin($user);
            roadqa_assign_segments_task($db, $user);
            return;
        case 'review_segments_dataset':
            roadqa_require_admin($user);
            roadqa_review_segments_dataset($db, $user);
            return;
        case 'train_ml':
            roadqa_require_admin($user);
            roadqa_train_ml($db, $user);
            return;
        case 'upload_label':
            roadqa_require_admin($user);
            roadqa_upload_label($db, $user);
            return;
        case 'import_report':
            roadqa_require_admin($user);
            roadqa_import_report($db, $user);
            return;
        case 'propose_correction':
            roadqa_require_admin($user);
            roadqa_propose_correction($db, $user);
            return;
        case 'approve_correction':
            roadqa_require_admin($user);
            roadqa_approve_correction($db, $user);
            return;
        case 'reject_correction':
            roadqa_require_admin($user);
            roadqa_reject_correction($db, $user);
            return;
        default:
            http_response_code(400);
            throw new RuntimeException('Unknown form action.');
    }
}

function roadqa_login(PDO $db): void
{
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
        roadqa_flash('error', 'Enter a valid email address and password.');
        roadqa_redirect('login');
    }
    $key = roadqa_login_key($email);
    $now = time();
    $attempt = $db->prepare('SELECT failures, window_started_at, locked_until FROM login_attempts WHERE attempt_key = :key');
    $attempt->execute([':key' => $key]);
    $state = $attempt->fetch() ?: null;
    if ($state && (int)$state['locked_until'] > $now) {
        roadqa_flash('error', 'Too many unsuccessful sign-in attempts. Try again later.');
        roadqa_redirect('login');
    }
    $query = $db->prepare('SELECT id,email,display_name,password_hash,role,is_active,must_change_password FROM users WHERE email = :email LIMIT 1');
    $query->execute([':email' => $email]);
    $candidate = $query->fetch();
    $dummyHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $valid = $candidate && (int)$candidate['is_active'] === 1
        && password_verify($password, $candidate['password_hash'] ?: $dummyHash);
    if (!$valid) {
        roadqa_record_failed_login($db, $key, $state, $now);
        roadqa_flash('error', 'Email or password is incorrect.');
        roadqa_redirect('login');
    }
    $db->prepare('DELETE FROM login_attempts WHERE attempt_key = :key')->execute([':key' => $key]);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$candidate['id'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    roadqa_audit($db, (int)$candidate['id'], (string)$candidate['display_name'], 'login', 'user', (int)$candidate['id']);
    roadqa_redirect(!empty($candidate['must_change_password']) ? 'change-password' : 'dashboard');
}

function roadqa_record_failed_login(PDO $db, string $key, ?array $state, int $now): void
{
    $window = 900;
    if (!$state || $now - (int)$state['window_started_at'] >= $window) {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $db->prepare('INSERT INTO login_attempts(attempt_key,failures,window_started_at,locked_until) VALUES(:key,1,:now,0)
                ON DUPLICATE KEY UPDATE failures=1,window_started_at=:now2,locked_until=0')
                ->execute([':key' => $key, ':now' => $now, ':now2' => $now]);
        } else {
            $db->prepare('INSERT INTO login_attempts(attempt_key,failures,window_started_at,locked_until) VALUES(:key,1,:now,0)
                ON CONFLICT(attempt_key) DO UPDATE SET failures=1,window_started_at=excluded.window_started_at,locked_until=0')
                ->execute([':key' => $key, ':now' => $now]);
        }
        return;
    }
    $failures = (int)$state['failures'] + 1;
    $locked = $failures >= 5 ? $now + $window : 0;
    $db->prepare('UPDATE login_attempts SET failures=:failures,locked_until=:locked WHERE attempt_key=:key')
        ->execute([':failures' => $failures, ':locked' => $locked, ':key' => $key]);
}

function roadqa_setup_admin(PDO $db): void
{
    if (roadqa_has_admin($db)) {
        roadqa_redirect('login');
    }
    $name = trim((string)($_POST['display_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $confirmation = (string)($_POST['password_confirmation'] ?? '');
    if (strlen($name) < 2 || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        roadqa_flash('error', 'Enter a name and valid email address.');
        roadqa_redirect('setup');
    }
    if ($password !== $confirmation || roadqa_password_errors($password)) {
        roadqa_flash('error', 'The password confirmation did not match, or the password is too weak.');
        roadqa_redirect('setup');
    }
    roadqa_begin_write_transaction($db);
    try {
        $check = $db->prepare('SELECT id FROM users WHERE email=:email');
        $check->execute([':email' => $email]);
        if ($check->fetch()) {
            throw new RuntimeException('This email address is already registered.');
        }
        $now = roadqa_now();
        $insert = $db->prepare('INSERT INTO users(email,display_name,password_hash,role,is_active,must_change_password,created_by,created_at,updated_at)
            VALUES(:email,:name,:hash,\'admin\',1,0,NULL,:created,:updated)');
        $insert->execute([':email' => $email, ':name' => $name, ':hash' => password_hash($password, PASSWORD_DEFAULT),
            ':created' => $now, ':updated' => $now]);
        $id = (int)$db->lastInsertId();
        $db->commit();
        roadqa_audit($db, $id, $name, 'account_created', 'user', $id, ['role' => 'admin', 'method' => 'initial_setup']);
        session_regenerate_id(true);
        $_SESSION['user_id'] = $id;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        roadqa_redirect('dashboard');
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function roadqa_forgot_password(PDO $db): void
{
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        roadqa_flash('error', 'Enter the email address for your account.');
        roadqa_redirect('forgot-password');
    }
    $user = $db->prepare('SELECT id,display_name,email,is_active FROM users WHERE email=:email LIMIT 1');
    $user->execute([':email' => $email]);
    $account = $user->fetch();
    if ($account && (int)$account['is_active'] === 1 && roadqa_setup_mail_ready()) {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $now = time();
        $db->prepare('DELETE FROM password_reset_tokens WHERE user_id=:uid OR expires_at<=:now')
            ->execute([':uid' => (int)$account['id'], ':now' => $now]);
        $insert = $db->prepare('INSERT INTO password_reset_tokens(user_id,token_hash,expires_at,used_at,created_at)
            VALUES(:uid,:hash,:expires,NULL,:created)');
        $insert->execute([':uid' => (int)$account['id'], ':hash' => $hash, ':expires' => $now + 3600, ':created' => $now]);
        $base = rtrim((string)roadqa_env('ROADQA_PUBLIC_URL', ''), '/');
        $resetUrl = ($base !== '' ? $base : 'index.php') . '?page=reset-password&token=' . rawurlencode($token);
        roadqa_send_password_reset_email((string)$account['email'], (string)$account['display_name'], $resetUrl);
    }
    roadqa_flash('success', 'If an active account matches that email, a password-reset link has been sent.');
    roadqa_redirect('login');
}

function roadqa_reset_password(PDO $db): void
{
    $token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $confirmation = (string)($_POST['password_confirmation'] ?? '');
    if ($password !== $confirmation || roadqa_password_errors($password)) {
        roadqa_flash('error', 'The password confirmation did not match, or the password is too weak.');
        roadqa_redirect('reset-password', ['token' => $token]);
    }
    $hash = hash('sha256', $token);
    $now = time();
    $row = $db->prepare('SELECT id,user_id FROM password_reset_tokens WHERE token_hash=:hash AND used_at IS NULL AND expires_at>:now');
    $row->execute([':hash' => $hash, ':now' => $now]);
    $reset = $row->fetch();
    if (!$reset) {
        roadqa_flash('error', 'This password-reset link is invalid or has expired.');
        roadqa_redirect('forgot-password');
    }
    roadqa_begin_write_transaction($db);
    try {
        $db->prepare('UPDATE users SET password_hash=:hash,must_change_password=0,updated_at=:updated WHERE id=:id')
            ->execute([':hash' => password_hash($password, PASSWORD_DEFAULT), ':updated' => roadqa_now(), ':id' => (int)$reset['user_id']]);
        $db->prepare('UPDATE password_reset_tokens SET used_at=:used WHERE id=:id')
            ->execute([':used' => $now, ':id' => (int)$reset['id']]);
        $db->prepare('DELETE FROM password_reset_tokens WHERE user_id=:uid AND id<>:id')
            ->execute([':uid' => (int)$reset['user_id'], ':id' => (int)$reset['id']]);
        $db->commit();
        roadqa_audit($db, (int)$reset['user_id'], 'User', 'password_reset', 'user', (int)$reset['user_id']);
        roadqa_flash('success', 'Your password has been updated. Sign in with it now.');
        roadqa_redirect('login');
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function roadqa_logout(PDO $db, array $user): void
{
    roadqa_audit($db, (int)$user['id'], (string)$user['display_name'], 'logout', 'user', (int)$user['id']);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    roadqa_redirect('login');
}

function roadqa_change_password(PDO $db, array $user): void
{
    $current = (string)($_POST['current_password'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    $confirmation = (string)($_POST['password_confirmation'] ?? '');
    $query = $db->prepare('SELECT password_hash FROM users WHERE id=:id');
    $query->execute([':id' => (int)$user['id']]);
    $row = $query->fetch();
    if (!$row || !password_verify($current, (string)$row['password_hash'])) {
        roadqa_flash('error', 'Your current password is incorrect.');
        roadqa_redirect('change-password');
    }
    if ($password !== $confirmation || roadqa_password_errors($password)) {
        roadqa_flash('error', 'The new password confirmation did not match, or the password is too weak.');
        roadqa_redirect('change-password');
    }
    $db->prepare('UPDATE users SET password_hash=:hash,must_change_password=0,updated_at=:updated WHERE id=:id')
        ->execute([':hash' => password_hash($password, PASSWORD_DEFAULT), ':updated' => roadqa_now(), ':id' => (int)$user['id']]);
    roadqa_audit($db, (int)$user['id'], (string)$user['display_name'], 'password_changed', 'user', (int)$user['id']);
    roadqa_flash('success', 'Password changed.');
    roadqa_redirect('dashboard');
}

function roadqa_send_password_reset_email(string $email, string $name, string $resetUrl): void
{
    if (!roadqa_setup_mail_ready()) {
        throw new RuntimeException('Password recovery email is not configured.');
    }
    $username = (string)roadqa_env('ROADQA_MAIL_USERNAME', '');
    $password = (string)roadqa_env('ROADQA_MAIL_PASSWORD', '');
    $host = (string)roadqa_env('ROADQA_MAIL_HOST', 'smtp.gmail.com');
    $port = (int)roadqa_env('ROADQA_MAIL_PORT', '587');
    require_once __DIR__ . '/vendor/autoload.php';
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $host;
    $mail->Port = $port;
    $mail->SMTPAuth = true;
    $mail->Username = $username;
    $mail->Password = $password;
    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->setFrom($username, 'RoadQA');
    $mail->addAddress($email, $name);
    $mail->Subject = 'RoadQA password reset';
    $mail->isHTML(true);
    $mail->Body = '<p>Password reset request for RoadQA.</p><p><a href="' . htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8') . '">Reset password</a></p><p>This link expires in one hour.</p>';
    $mail->AltBody = 'Reset your password: ' . $resetUrl . "\nThis link expires in one hour.";
    $mail->send();
}

function roadqa_create_team_member(PDO $db, array $actor): void
{
    $name = trim((string)($_POST['display_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $role = (string)($_POST['role'] ?? 'tasker');
    if (!in_array($role, ['admin', 'manager', 'tasker'], true)) {
        throw new InvalidArgumentException('Choose a valid team role.');
    }
    if ($role === 'admin' && $actor['role'] !== 'admin') {
        throw new RuntimeException('Only an administrator can create another administrator.');
    }
    if (strlen($name) < 2 || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Enter a valid name and email address.');
    }
    $password = bin2hex(random_bytes(12));
    roadqa_begin_write_transaction($db);
    try {
        $check = $db->prepare('SELECT id FROM users WHERE email=:email');
        $check->execute([':email' => $email]);
        if ($check->fetch()) {
            throw new InvalidArgumentException('This email address is already registered.');
        }
        $now = roadqa_now();
        $db->prepare('INSERT INTO users(email,display_name,password_hash,role,is_active,must_change_password,created_by,created_at,updated_at)
            VALUES(:email,:name,:hash,:role,1,1,:actor,:created,:updated)')
            ->execute([':email' => $email, ':name' => $name, ':hash' => password_hash($password, PASSWORD_DEFAULT),
                ':role' => $role, ':actor' => (int)$actor['id'], ':created' => $now, ':updated' => $now]);
        $id = (int)$db->lastInsertId();
        $db->commit();
        roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'team_member_created', 'user', $id, ['role' => $role]);
        $_SESSION['new_team_credentials'] = ['email' => $email, 'password' => $password, 'role' => $role];
        roadqa_flash('success', 'Team account created.');
        roadqa_redirect('team');
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function roadqa_edit_team_member(PDO $db, array $actor): void
{
    $id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $name = trim((string)($_POST['display_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $role = (string)($_POST['role'] ?? '');
    $active = (string)($_POST['is_active'] ?? '1');
    if (!$id || strlen($name) < 2 || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('Enter a valid team member name and email.');
    }
    if (!in_array($role, ['admin', 'manager', 'tasker'], true)) {
        throw new InvalidArgumentException('Choose a valid team role.');
    }
    if ($role === 'admin' && $actor['role'] !== 'admin') {
        throw new RuntimeException('Only an administrator can assign the administrator role.');
    }
    if ((int)$id === (int)$actor['id'] && $active !== '1') {
        throw new InvalidArgumentException('You cannot deactivate your own account.');
    }
    $existing = $db->prepare('SELECT id,role,is_active FROM users WHERE id=:id');
    $existing->execute([':id' => $id]);
    $member = $existing->fetch();
    if (!$member) {
        throw new InvalidArgumentException('Team member not found.');
    }
    if ($actor['role'] !== 'admin' && ((string)$member['role'] === 'admin' || $role === 'admin')) {
        throw new RuntimeException('Only an administrator can manage administrator accounts.');
    }
    if ((int)$id === (int)$actor['id'] && $role !== (string)$member['role']) {
        throw new InvalidArgumentException('You cannot change your own role.');
    }
    $check = $db->prepare('SELECT id FROM users WHERE email=:email AND id<>:id');
    $check->execute([':email' => $email, ':id' => $id]);
    if ($check->fetch()) {
        throw new InvalidArgumentException('This email address is already registered.');
    }
    $db->prepare('UPDATE users SET display_name=:name,email=:email,role=:role,is_active=:active,updated_at=:updated WHERE id=:id')
        ->execute([
            ':name' => $name, ':email' => $email, ':role' => $role,
            ':active' => $active === '1' ? 1 : 0, ':updated' => roadqa_now(), ':id' => $id,
        ]);
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'team_member_updated', 'user', $id,
        ['display_name' => $name, 'email' => $email, 'role' => $role, 'is_active' => $active === '1']);
    roadqa_flash('success', 'Team member updated.');
    roadqa_redirect('team');
}

function roadqa_delete_team_member(PDO $db, array $actor): void
{
    $id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) {
        throw new InvalidArgumentException('Team member is required.');
    }
    if ((int)$id === (int)$actor['id']) {
        throw new InvalidArgumentException('You cannot delete your own account.');
    }
    $member = $db->prepare('SELECT id,display_name,role FROM users WHERE id=:id');
    $member->execute([':id' => $id]);
    $row = $member->fetch();
    if (!$row) {
        throw new InvalidArgumentException('Team member not found.');
    }
    if ($actor['role'] !== 'admin' && (string)$row['role'] === 'admin') {
        throw new RuntimeException('Only an administrator can delete or deactivate administrator accounts.');
    }
    $workCount = $db->prepare('SELECT COUNT(*) FROM work_items WHERE tasker_id=:id OR created_by=:id');
    $workCount->execute([':id' => $id]);
    if ((int)$workCount->fetchColumn() > 0) {
        $db->prepare('UPDATE users SET is_active=0,updated_at=:updated WHERE id=:id')
            ->execute([':updated' => roadqa_now(), ':id' => $id]);
        $action = 'team_member_deactivated';
        $message = 'Team member has work history and was deactivated instead of deleted.';
    } else {
        $db->prepare('DELETE FROM users WHERE id=:id')->execute([':id' => $id]);
        $action = 'team_member_deleted';
        $message = 'Team member deleted.';
    }
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], $action, 'user', $id,
        ['display_name' => (string)$row['display_name'], 'role' => (string)$row['role']]);
    roadqa_flash('success', $message);
    roadqa_redirect('team');
}

function roadqa_validate_optional_https_url(string $url): string
{
    if ($url === '') {
        return '';
    }
    $parts = parse_url($url);
    if (strlen($url) > 1000
        || filter_var($url, FILTER_VALIDATE_URL) === false
        || !is_array($parts)
        || strtolower((string)($parts['scheme'] ?? '')) !== 'https') {
        throw new InvalidArgumentException('Task link must be a valid HTTPS URL no longer than 1000 characters.');
    }
    return $url;
}

function roadqa_create_work_item(PDO $db, array $actor): void
{
    $title = trim((string)($_POST['title'] ?? ''));
    $externalRef = trim((string)($_POST['external_ref'] ?? ''));
    $instructions = trim((string)($_POST['instructions'] ?? ''));
    $batchCode = strtoupper(trim((string)($_POST['batch_code'] ?? '')));
    $startDate = trim((string)($_POST['start_date'] ?? ''));
    $segmentsUrl = roadqa_validate_optional_https_url(trim((string)($_POST['segments_url'] ?? '')));
    $taskerId = filter_var($_POST['tasker_id'] ?? null, FILTER_VALIDATE_INT);
    if ($title === '' || strlen($title) > 160 || !$taskerId || $taskerId < 1) {
        throw new InvalidArgumentException('Enter a title and assign the work to a tasker.');
    }
    if ($batchCode !== '' && !preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,31}\z/', $batchCode)) {
        throw new InvalidArgumentException('Batch code may contain letters, numbers, hyphens, and underscores only.');
    }
    $parsedStartDate = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate);
    if (!$parsedStartDate || $parsedStartDate->format('Y-m-d') !== $startDate) {
        throw new InvalidArgumentException('Enter a valid task start date.');
    }
    $tasker = $db->prepare("SELECT id FROM users WHERE id=:id AND role='tasker' AND is_active=1");
    $tasker->execute([':id' => $taskerId]);
    if (!$tasker->fetch()) {
        throw new InvalidArgumentException('The selected tasker is not active.');
    }
    $now = roadqa_now();
    $db->prepare('INSERT INTO work_items(title,external_ref,batch_code,start_date,segments_url,
            labeling_required,attributes_required,linking_required,instructions,tasker_id,created_by,status,revision,created_at,updated_at)
        VALUES(:title,:ref,:batch,:start_date,:segments_url,:labeling,:attributes,:linking,:instructions,:tasker,:actor,\'pending\',0,:created,:updated)')
        ->execute([
            ':title' => $title,
            ':ref' => $externalRef,
            ':batch' => $batchCode,
            ':start_date' => $startDate,
            ':segments_url' => $segmentsUrl,
            ':labeling' => isset($_POST['labeling_required']) && $_POST['labeling_required'] === '1' ? 1 : 0,
            ':attributes' => isset($_POST['attributes_required']) && $_POST['attributes_required'] === '1' ? 1 : 0,
            ':linking' => isset($_POST['linking_required']) && $_POST['linking_required'] === '1' ? 1 : 0,
            ':instructions' => $instructions,
            ':tasker' => $taskerId,
            ':actor' => (int)$actor['id'],
            ':created' => $now,
            ':updated' => $now,
        ]);
    $id = (int)$db->lastInsertId();
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'work_assigned', 'work_item', $id);
    roadqa_flash('success', 'Work item assigned.');
    roadqa_redirect('tasks');
}

function roadqa_save_site_settings(PDO $db, array $actor): void
{
    $batchPrefix = strtoupper(trim((string)($_POST['batch_prefix'] ?? '')));
    $internalReviewLabel = trim((string)($_POST['internal_review_label'] ?? ''));
    $clientReviewLabel = trim((string)($_POST['client_review_label'] ?? ''));
    if (!preg_match('/\A[A-Z][A-Z0-9]{0,7}\z/', $batchPrefix)) {
        throw new InvalidArgumentException('Batch prefix must start with a letter and contain up to 8 letters or numbers.');
    }
    foreach ([$internalReviewLabel, $clientReviewLabel] as $reviewLabel) {
        if ($reviewLabel === '' || strlen($reviewLabel) > 40 || preg_match('/[\x00-\x1F\x7F]/', $reviewLabel)) {
            throw new InvalidArgumentException('Review labels must be 1 to 40 printable characters.');
        }
    }
    $settings = [
        'batch_prefix' => $batchPrefix,
        'internal_review_label' => $internalReviewLabel,
        'client_review_label' => $clientReviewLabel,
        'task_default_labeling' => isset($_POST['task_default_labeling']) && $_POST['task_default_labeling'] === '1' ? '1' : '0',
        'task_default_attributes' => isset($_POST['task_default_attributes']) && $_POST['task_default_attributes'] === '1' ? '1' : '0',
        'task_default_linking' => isset($_POST['task_default_linking']) && $_POST['task_default_linking'] === '1' ? '1' : '0',
    ];
    roadqa_begin_write_transaction($db);
    try {
        foreach ($settings as $key => $value) {
            roadqa_save_site_setting($db, $key, $value);
        }
        roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'site_settings_updated', 'site_settings', null, $settings);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
    roadqa_flash('success', 'Task workflow settings saved.');
    roadqa_redirect('settings');
}

function roadqa_submit_work(PDO $db, array $actor): void
{
    $id = filter_var($_POST['work_item_id'] ?? null, FILTER_VALIDATE_INT);
    $annotationJson = (string)($_POST['annotation_json'] ?? '');
    $annotations = json_decode($annotationJson, true);
    if (!$id || !is_array($annotations)) {
        throw new InvalidArgumentException('Submit a valid work item and JSON annotation payload.');
    }
    $statement = $db->prepare(
        'SELECT tasker_id,status,revision,labeling_required,attributes_required,linking_required
         FROM work_items WHERE id=:id'
    );
    $statement->execute([':id' => $id]);
    $item = $statement->fetch();
    if (!$item || (int)$item['tasker_id'] !== (int)$actor['id']) {
        throw new RuntimeException('This work item is not assigned to you.');
    }
    $checklist = [
        'labeling_done' => isset($_POST['labeling_done']) && $_POST['labeling_done'] === '1',
        'attributes_done' => isset($_POST['attributes_done']) && $_POST['attributes_done'] === '1',
        'linking_done' => isset($_POST['linking_done']) && $_POST['linking_done'] === '1',
    ];
    foreach ([
        'labeling_required' => ['labeling_done', 'labeling'],
        'attributes_required' => ['attributes_done', 'attributes'],
        'linking_required' => ['linking_done', 'linking'],
    ] as $requiredField => [$doneField, $label]) {
        if ((int)$item[$requiredField] === 1 && !$checklist[$doneField]) {
            throw new InvalidArgumentException('Complete the required ' . $label . ' checklist before submitting.');
        }
    }
    $objectCountRaw = trim((string)($_POST['object_count'] ?? ''));
    $objectCount = $objectCountRaw === '' ? null : filter_var($objectCountRaw, FILTER_VALIDATE_INT);
    if ($objectCount === false || ($objectCount !== null && ($objectCount < 0 || $objectCount > 10000000))) {
        throw new InvalidArgumentException('Object count must be between 0 and 10,000,000.');
    }
    $tptRaw = trim((string)($_POST['tpt_minutes'] ?? ''));
    $tptMinutes = $tptRaw === '' ? null : filter_var($tptRaw, FILTER_VALIDATE_INT);
    if ($tptMinutes === false || ($tptMinutes !== null && ($tptMinutes < 0 || $tptMinutes > 10080))) {
        throw new InvalidArgumentException('Time spent must be between 0 and 10,080 minutes.');
    }
    $revision = (int)$item['revision'] + 1;
    $now = roadqa_now();
    roadqa_begin_write_transaction($db);
    try {
        $payload = json_encode($annotations, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $db->prepare('INSERT INTO work_revisions(work_item_id,revision,submitted_by,annotation_json,created_at)
            VALUES(:id,:revision,:actor,:payload,:created)')
            ->execute([':id' => $id, ':revision' => $revision, ':actor' => (int)$actor['id'], ':payload' => $payload, ':created' => $now]);
        $db->prepare("UPDATE work_items SET annotation_json=:payload,revision=:revision,submitted_at=:submitted,
                labeling_done=:labeling,attributes_done=:attributes,linking_done=:linking,
                object_count=:object_count,tpt_minutes=:tpt_minutes,task_completion_date=:completion_date,
                client_review_status='pending',status='pending',updated_at=:updated WHERE id=:id")
            ->execute([
                ':payload' => $payload,
                ':revision' => $revision,
                ':submitted' => $now,
                ':labeling' => $checklist['labeling_done'] ? 1 : 0,
                ':attributes' => $checklist['attributes_done'] ? 1 : 0,
                ':linking' => $checklist['linking_done'] ? 1 : 0,
                ':object_count' => $objectCount,
                ':tpt_minutes' => $tptMinutes,
                ':completion_date' => substr($now, 0, 10),
                ':updated' => $now,
                ':id' => $id,
            ]);
        $db->commit();
        roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'work_submitted', 'work_item', $id, ['revision' => $revision]);
        roadqa_flash('success', 'Annotation revision submitted for verification.');
        roadqa_redirect('task', ['id' => $id]);
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function roadqa_review_work(PDO $db, array $actor): void
{
    $id = filter_var($_POST['work_item_id'] ?? null, FILTER_VALIDATE_INT);
    $status = (string)($_POST['status'] ?? '');
    $feedback = trim((string)($_POST['feedback'] ?? ''));
    $reassignTo = filter_var($_POST['reassign_to'] ?? null, FILTER_VALIDATE_INT);
    if (!$id || !in_array($status, ['good', 'corrections_needed', 'rejected'], true)) {
        throw new InvalidArgumentException('Choose a valid review outcome.');
    }
    $statement = $db->prepare('SELECT status FROM work_items WHERE id=:id');
    $statement->execute([':id' => $id]);
    $item = $statement->fetch();
    if (!$item) {
        throw new RuntimeException('Work item not found.');
    }
    $now = roadqa_now();
    $reassignedTasker = null;
    if (in_array($status, ['corrections_needed', 'rejected'], true) && $reassignTo) {
        $tasker = $db->prepare("SELECT id,display_name FROM users WHERE id=:id AND role='tasker' AND is_active=1");
        $tasker->execute([':id' => $reassignTo]);
        $reassignedTasker = $tasker->fetch();
        if (!$reassignedTasker) {
            throw new InvalidArgumentException('Choose an active tasker for reassignment.');
        }
    }
    if ($reassignedTasker) {
        $db->prepare('UPDATE work_items SET status=:status,tasker_id=:tasker,updated_at=:updated WHERE id=:id')
            ->execute([
                ':status' => $status,
                ':tasker' => (int)$reassignedTasker['id'],
                ':updated' => $now,
                ':id' => $id,
            ]);
    } else {
        $db->prepare('UPDATE work_items SET status=:status,updated_at=:updated WHERE id=:id')
            ->execute([':status' => $status, ':updated' => $now, ':id' => $id]);
    }
    $db->prepare('INSERT INTO work_reviews(work_item_id,reviewer_id,previous_status,status,feedback,created_at)
        VALUES(:item,:reviewer,:previous,:status,:feedback,:created)')
        ->execute([':item' => $id, ':reviewer' => (int)$actor['id'], ':previous' => (string)$item['status'],
            ':status' => $status, ':feedback' => $feedback, ':created' => $now]);
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'work_reviewed', 'work_item', $id,
        [
            'status' => $status,
            'feedback' => $feedback,
            'reassigned_to' => $reassignedTasker ? (string)$reassignedTasker['display_name'] : null,
            'reassigned_tasker_id' => $reassignedTasker ? (int)$reassignedTasker['id'] : null,
        ]);
    roadqa_flash('success', 'Review recorded.');
    roadqa_redirect('task', ['id' => $id]);
}

function roadqa_update_client_review(PDO $db, array $actor): void
{
    $id = filter_var($_POST['work_item_id'] ?? null, FILTER_VALIDATE_INT);
    $reviewStatus = (string)($_POST['client_review_status'] ?? '');
    $feedback = trim((string)($_POST['feedback'] ?? ''));
    if (!$id || !in_array($reviewStatus, ['pending', 'verified', 'changes_requested'], true)) {
        throw new InvalidArgumentException('Choose a valid client review status.');
    }
    if (strlen($feedback) > 5000) {
        throw new InvalidArgumentException('Client review feedback cannot exceed 5,000 characters.');
    }
    $statement = $db->prepare('SELECT status,client_review_status FROM work_items WHERE id=:id');
    $statement->execute([':id' => $id]);
    $item = $statement->fetch();
    if (!$item) {
        throw new RuntimeException('Work item not found.');
    }
    if (in_array($reviewStatus, ['verified', 'changes_requested'], true) && $item['status'] !== 'good') {
        throw new InvalidArgumentException('Only internally approved tasks can be sent for client review.');
    }
    if ($reviewStatus === 'changes_requested' && $feedback === '') {
        throw new InvalidArgumentException('Add client feedback before returning the task for changes.');
    }

    $now = roadqa_now();
    $workStatus = $reviewStatus === 'changes_requested' ? 'corrections_needed' : (string)$item['status'];
    $db->prepare('UPDATE work_items SET client_review_status=:client_status,status=:status,updated_at=:updated WHERE id=:id')
        ->execute([
            ':client_status' => $reviewStatus,
            ':status' => $workStatus,
            ':updated' => $now,
            ':id' => $id,
        ]);
    if ($reviewStatus === 'changes_requested') {
        $clientLabel = roadqa_site_setting($db, 'client_review_label', 'Rivian');
        $db->prepare('INSERT INTO work_reviews(work_item_id,reviewer_id,previous_status,status,feedback,created_at)
            VALUES(:item,:reviewer,:previous,\'corrections_needed\',:feedback,:created)')
            ->execute([
                ':item' => $id,
                ':reviewer' => (int)$actor['id'],
                ':previous' => (string)$item['status'],
                ':feedback' => $clientLabel . ' review: ' . $feedback,
                ':created' => $now,
            ]);
    }
    roadqa_audit(
        $db,
        (int)$actor['id'],
        (string)$actor['display_name'],
        'client_review_updated',
        'work_item',
        $id,
        [
            'previous_client_review_status' => (string)$item['client_review_status'],
            'client_review_status' => $reviewStatus,
            'feedback' => $feedback,
        ]
    );
    roadqa_flash('success', 'Client review status updated.');
    roadqa_redirect('task', ['id' => $id]);
}

function roadqa_segments_dataset_identifier(string $input): string
{
    $input = trim($input);
    if (str_starts_with($input, '//')) {
        $input = 'https:' . $input;
    } elseif (preg_match('/^(?:[A-Za-z0-9-]+\.)*segments\.ai(?:\/|$)/i', $input)) {
        $input = 'https://' . $input;
    }
    if (preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $input)) {
        return $input;
    }
    $parts = parse_url($input);
    if (!$parts || !isset($parts['scheme'], $parts['host'], $parts['path'])) {
        throw new InvalidArgumentException(
            'Enter owner/dataset or a Segments.ai URL, such as segments.ai/owner/datasets/name.'
        );
    }
    $host = strtolower((string)$parts['host']);
    if (!in_array(strtolower($parts['scheme']), ['https', 'http'], true)
        || ($host !== 'segments.ai' && !str_ends_with($host, '.segments.ai'))) {
        throw new InvalidArgumentException('Only Segments.ai links, including Segments.ai subdomains, are accepted.');
    }
    $path = trim((string)$parts['path'], '/');
    $segments = explode('/', $path);
    $datasetsIndex = array_search('datasets', $segments, true);
    $samplesIndex = array_search('samples', $segments, true);
    if ($datasetsIndex === 0 && isset($segments[1], $segments[2])) {
        $identifier = $segments[1] . '/' . $segments[2];
    } elseif ($datasetsIndex !== false && $datasetsIndex > 0 && isset($segments[$datasetsIndex + 1])) {
        $identifier = $segments[$datasetsIndex - 1] . '/' . $segments[$datasetsIndex + 1];
    } elseif (count($segments) === 2) {
        $identifier = $segments[0] . '/' . $segments[1];
    } elseif ($samplesIndex !== false && $samplesIndex >= 2) {
        $identifier = $segments[0] . '/' . $segments[1];
    } else {
        throw new InvalidArgumentException('The Segments.ai dataset link is incomplete.');
    }
    if (!preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $identifier)) {
        throw new InvalidArgumentException('The Segments.ai dataset identifier is invalid.');
    }
    return $identifier;
}

function roadqa_load_segments_schema(PDO $db, array $actor): void
{
    $dataset = roadqa_segments_dataset_identifier((string)($_POST['dataset'] ?? ''));
    $result = roadqa_engine_json_request('GET', '/api/segments/schema?' . http_build_query(['dataset' => $dataset]));
    $now = roadqa_now();
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $db->prepare('INSERT INTO roadqa_datasets(segments_identifier,display_name,status,schema_json,last_sync_at,created_by,created_at,updated_at)
            VALUES(:identifier,:name,\'imported\',:schema,:sync,:actor,:created,:updated)
            ON DUPLICATE KEY UPDATE status=\'imported\',schema_json=VALUES(schema_json),last_sync_at=VALUES(last_sync_at),updated_at=VALUES(updated_at)')
            ->execute([':identifier' => $dataset, ':name' => $dataset, ':schema' => json_encode($result, JSON_THROW_ON_ERROR),
                ':sync' => $now, ':actor' => (int)$actor['id'], ':created' => $now, ':updated' => $now]);
    } else {
        $db->prepare('INSERT INTO roadqa_datasets(segments_identifier,display_name,status,schema_json,last_sync_at,created_by,created_at,updated_at)
            VALUES(:identifier,:name,\'imported\',:schema,:sync,:actor,:created,:updated)
            ON CONFLICT(segments_identifier) DO UPDATE SET status=\'imported\',schema_json=excluded.schema_json,last_sync_at=excluded.last_sync_at,updated_at=excluded.updated_at')
            ->execute([':identifier' => $dataset, ':name' => $dataset, ':schema' => json_encode($result, JSON_THROW_ON_ERROR),
                ':sync' => $now, ':actor' => (int)$actor['id'], ':created' => $now, ':updated' => $now]);
    }
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'segments_dataset_imported', 'dataset', null, ['dataset' => $dataset]);
    $_SESSION['segments_result'] = ['type' => 'schema', 'dataset' => $dataset, 'result' => $result];
    roadqa_redirect('qa');
}

function roadqa_load_segments_samples(PDO $db, array $actor): void
{
    $dataset = roadqa_segments_dataset_identifier((string)($_POST['dataset'] ?? ''));
    $result = roadqa_engine_json_request('GET', '/api/segments/samples?' . http_build_query([
        'dataset' => $dataset,
        'page' => 1,
        'per_page' => 100,
    ]));
    $now = roadqa_now();
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $db->prepare('INSERT INTO roadqa_datasets(segments_identifier,display_name,status,last_sync_at,created_by,created_at,updated_at)
            VALUES(:identifier,:name,\'synced\',:sync,:actor,:created,:updated)
            ON DUPLICATE KEY UPDATE status=\'synced\',last_sync_at=VALUES(last_sync_at),updated_at=VALUES(updated_at)')
            ->execute([':identifier' => $dataset, ':name' => $dataset, ':sync' => $now, ':actor' => (int)$actor['id'],
                ':created' => $now, ':updated' => $now]);
    } else {
        $db->prepare('INSERT INTO roadqa_datasets(segments_identifier,display_name,status,last_sync_at,created_by,created_at,updated_at)
            VALUES(:identifier,:name,\'synced\',:sync,:actor,:created,:updated)
            ON CONFLICT(segments_identifier) DO UPDATE SET status=\'synced\',last_sync_at=excluded.last_sync_at,updated_at=excluded.updated_at')
            ->execute([':identifier' => $dataset, ':name' => $dataset, ':sync' => $now, ':actor' => (int)$actor['id'],
                ':created' => $now, ':updated' => $now]);
    }
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'segments_samples_loaded', 'dataset', null, ['dataset' => $dataset]);
    $_SESSION['segments_result'] = ['type' => 'samples', 'dataset' => $dataset, 'result' => $result];
    roadqa_redirect('qa');
}

function roadqa_audit_context_from_session(string $action, string $type, ?int $id, array $details = []): void
{
    // The Segments lookup handlers do not have a database parameter.
    // Their POST entry point is recorded in the portal audit trail by the
    // database-aware handlers below where applicable.
}

function roadqa_validate_segments_sample(PDO $db, array $actor): void
{
    $dataset = roadqa_segments_dataset_identifier((string)($_POST['dataset'] ?? ''));
    $uuid = trim((string)($_POST['sample_uuid'] ?? ''));
    $labelset = trim((string)($_POST['labelset'] ?? 'ground-truth'));
    $batch = filter_var($_POST['batch'] ?? null, FILTER_VALIDATE_INT);
    $instructionVersion = trim((string)($_POST['instruction_version'] ?? ''));
    if ($batch === false || $batch < 0) {
        throw new InvalidArgumentException('Batch is required and must be zero or greater.');
    }
    if ($instructionVersion === '') {
        throw new InvalidArgumentException('Latest instruction version is required.');
    }
    if (!preg_match('/^[A-Za-z0-9_-]{8,128}$/', $uuid)) {
        throw new InvalidArgumentException('Enter a valid Segments.ai sample UUID.');
    }
    $query = ['dataset' => $dataset, 'sample_uuid' => $uuid, 'labelset' => $labelset];
    if ($batch !== false && $batch !== null) {
        $query['batch'] = $batch;
    }
    $report = roadqa_engine_json_request('GET', '/api/segments/validate?' . http_build_query($query));
    $reportId = roadqa_store_report($db, (int)$actor['id'], $report, null, 'segments',
        $dataset . ' / ' . $uuid);
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'segments_sample_verified',
        'qa_report', $reportId, ['dataset' => $dataset, 'sample_uuid' => $uuid, 'verdict' => $report['verdict'] ?? '']);
    $_SESSION['segments_result'] = ['type' => 'report', 'dataset' => $dataset, 'result' => $report,
        'report_id' => $reportId];
    roadqa_redirect('report', ['id' => $reportId]);
}

function roadqa_assign_segments_task(PDO $db, array $actor): void
{
    $dataset = roadqa_segments_dataset_identifier((string)($_POST['dataset'] ?? ''));
    $uuid = trim((string)($_POST['sample_uuid'] ?? ''));
    $segmentsUrl = roadqa_validate_optional_https_url(trim((string)($_POST['segments_url'] ?? '')));
    $taskerId = filter_var($_POST['tasker_id'] ?? null, FILTER_VALIDATE_INT);
    $batch = filter_var($_POST['batch'] ?? null, FILTER_VALIDATE_INT);
    $instructionVersion = trim((string)($_POST['instruction_version'] ?? ''));
    $labelset = trim((string)($_POST['labelset'] ?? 'ground-truth'));
    if (!preg_match('/^[A-Za-z0-9_-]{8,128}$/', $uuid)) {
        throw new InvalidArgumentException('Enter a valid Segments.ai sample UUID.');
    }
    if (!$taskerId || $batch === false || $batch < 0 || $instructionVersion === '') {
        throw new InvalidArgumentException('Choose a tasker and provide batch and instruction version.');
    }
    $tasker = $db->prepare("SELECT id,display_name FROM users WHERE id=:id AND role='tasker' AND is_active=1");
    $tasker->execute([':id' => $taskerId]);
    $taskerRow = $tasker->fetch();
    if (!$taskerRow) {
        throw new InvalidArgumentException('The selected tasker is not active.');
    }
    $query = ['dataset' => $dataset, 'sample_uuid' => $uuid, 'labelset' => $labelset, 'batch' => $batch];
    $report = roadqa_engine_json_request('GET', '/api/segments/validate?' . http_build_query($query));
    $externalRef = $dataset . ' / ' . $uuid;
    $instructions = 'Segments.ai dataset task. Batch ' . $batch . '; instruction version ' . $instructionVersion
        . '; label set ' . $labelset . '.\nAutomatic RoadQA verdict: ' . (string)$report['verdict']
        . '. Corrections must be returned to the assigned tasker.';
    $now = roadqa_now();
    $prefix = roadqa_site_setting($db, 'batch_prefix', 'BN');
    $batchCode = $prefix . '-' . str_pad((string)$batch, 3, '0', STR_PAD_LEFT);
    $defaults = roadqa_site_setting_defaults();
    $db->prepare('INSERT INTO work_items(title,external_ref,batch_code,start_date,segments_url,
            labeling_required,attributes_required,linking_required,instructions,tasker_id,created_by,status,revision,created_at,updated_at)
        VALUES(:title,:ref,:batch_code,:start_date,:segments_url,:labeling,:attributes,:linking,:instructions,:tasker,:actor,\'pending\',0,:created,:updated)')
        ->execute([
            ':title' => 'Segments.ai review · ' . $uuid,
            ':ref' => $externalRef,
            ':batch_code' => $batchCode,
            ':start_date' => substr($now, 0, 10),
            ':segments_url' => $segmentsUrl,
            ':labeling' => roadqa_site_setting($db, 'task_default_labeling', $defaults['task_default_labeling']),
            ':attributes' => roadqa_site_setting($db, 'task_default_attributes', $defaults['task_default_attributes']),
            ':linking' => roadqa_site_setting($db, 'task_default_linking', $defaults['task_default_linking']),
            ':instructions' => $instructions,
            ':tasker' => $taskerId,
            ':actor' => (int)$actor['id'],
            ':created' => $now,
            ':updated' => $now,
        ]);
    $workItemId = (int)$db->lastInsertId();
    $reportId = roadqa_store_report($db, (int)$actor['id'], $report, $workItemId, 'segments',
        $externalRef);
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'segments_task_assigned', 'work_item',
        $workItemId, [
            'dataset' => $dataset,
            'sample_uuid' => $uuid,
            'tasker_id' => (int)$taskerId,
            'tasker' => (string)$taskerRow['display_name'],
            'batch' => $batch,
            'instruction_version' => $instructionVersion,
            'automatic_verdict' => (string)$report['verdict'],
            'qa_report_id' => $reportId,
        ]);
    roadqa_flash('success', 'Segments.ai task assigned and automatically reviewed.');
    roadqa_redirect('task', ['id' => $workItemId]);
}

function roadqa_review_segments_dataset(PDO $db, array $actor): void
{
    $dataset = roadqa_segments_dataset_identifier((string)($_POST['dataset'] ?? ''));
    $batch = filter_var($_POST['batch'] ?? null, FILTER_VALIDATE_INT);
    $instructionVersion = trim((string)($_POST['instruction_version'] ?? ''));
    $labelset = trim((string)($_POST['labelset'] ?? 'ground-truth'));
    $page = filter_var($_POST['page'] ?? 1, FILTER_VALIDATE_INT);
    $perPage = filter_var($_POST['per_page'] ?? 100, FILTER_VALIDATE_INT);
    if ($batch === false || $batch < 0 || $instructionVersion === '') {
        throw new InvalidArgumentException('Batch and instruction version are required.');
    }
    if ($page === false || $page < 1 || $perPage === false || $perPage < 1 || $perPage > 100) {
        throw new InvalidArgumentException('Use page 1 or later and 1–100 samples per page.');
    }
    $result = roadqa_engine_json_request('POST', '/api/segments/dataset-review', [
        'dataset' => $dataset,
        'batch' => $batch,
        'labelset' => $labelset,
        'page' => $page,
        'per_page' => $perPage,
    ]);
    $result['instruction_version'] = $instructionVersion;
    $result['batch'] = $batch;
    $verdictCounts = $result['verdict_counts'] ?? [];
    $aggregateVerdict = 'PASS';
    if (!empty($verdictCounts['FAIL'])) {
        $aggregateVerdict = 'FAIL';
    } elseif (!empty($verdictCounts['NEEDS REVIEW']) || !empty($verdictCounts['NOT IMPLEMENTED'])) {
        $aggregateVerdict = 'NEEDS REVIEW';
    } elseif (!empty($verdictCounts['WARNING'])) {
        $aggregateVerdict = 'WARNING';
    }
    $reportId = roadqa_store_report($db, (int)$actor['id'], [
        'ruleset_id' => 'segments-dataset-review',
        'ruleset_status' => 'AUTOMATIC DATASET REVIEW',
        'annotations_checked' => array_sum(array_map(
            static fn(array $report): int => (int)($report['annotations_checked'] ?? 0),
            $result['reports'] ?? []
        )),
        'batch' => $batch,
        'instruction_version' => $instructionVersion,
        'verdict' => $aggregateVerdict,
        'counts_by_status' => [],
        'counts_by_severity' => [],
        'counts_by_rule' => [],
        'checks_not_implemented' => [],
        'module_status' => [],
        'dataset_schema_status' => 'loaded',
        'dataset_categories' => [],
        'category_geometry_types' => [],
        'findings' => [],
        'dataset_review' => $result,
    ], null, 'segments_dataset', $dataset);
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'segments_dataset_reviewed', 'qa_report',
        $reportId, [
            'dataset' => $dataset,
            'batch' => $batch,
            'instruction_version' => $instructionVersion,
            'sample_count' => (int)$result['sample_count'],
            'verdict_counts' => $result['verdict_counts'],
        ]);
    roadqa_flash('success', 'Dataset automatically reviewed.');
    roadqa_redirect('report', ['id' => $reportId]);
}

function roadqa_run_work_qa(PDO $db, array $actor): void
{
    $id = filter_var($_POST['work_item_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) {
        throw new InvalidArgumentException('Work item is required.');
    }
    $row = $db->prepare('SELECT annotation_json FROM work_items WHERE id=:id');
    $row->execute([':id' => $id]);
    $item = $row->fetch();
    if (!$item || $item['annotation_json'] === null) {
        throw new InvalidArgumentException('No annotation revision has been submitted yet.');
    }
    $annotations = json_decode((string)$item['annotation_json'], true, 512, JSON_THROW_ON_ERROR);
    $payload = is_array($annotations) ? ['annotations' => $annotations] : null;
    if (!is_array($payload)) {
        throw new InvalidArgumentException('The submitted annotation payload is not valid JSON.');
    }
    $report = roadqa_validate_with_engine($payload);
    $reportId = roadqa_store_report($db, (int)$actor['id'], $report, $id, 'work_item', 'Work item #' . $id);
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'work_qa_run', 'qa_report', $reportId,
        ['work_item_id' => $id, 'verdict' => $report['verdict'] ?? '']);
    roadqa_redirect('report', ['id' => $reportId]);
}

function roadqa_train_ml(PDO $db, array $actor): void
{
    $examplesJson = (string)($_POST['training_examples'] ?? '');
    $examples = json_decode($examplesJson, true);
    if (!is_array($examples)) {
        throw new InvalidArgumentException('Training examples must be a valid JSON array.');
    }
    $result = roadqa_engine_json_request('POST', '/api/ml/train', ['examples' => $examples]);
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'ml_model_trained', 'ml_model', null,
        [
            'training_rows' => (int)$result['training_rows'],
            'class_counts' => $result['class_counts'],
            'validation_status' => (string)$result['validation_status'],
            'model_type' => (string)$result['model_type'],
            'model' => (string)$result['model'],
        ]);
    roadqa_flash('success', 'Machine learning model trained with ' . (int)$result['training_rows'] . ' examples.');
    $_SESSION['segments_result'] = [
        'type' => 'ml',
        'dataset' => '',
        'result' => $result,
    ];
    roadqa_redirect('qa');
}

function roadqa_run_manual_qa(PDO $db, array $actor): void
{
    $annotationInput = (string)($_POST['annotations'] ?? ($_POST['annotations_json'] ?? ''));
    $annotations = json_decode($annotationInput, true);
    $batchRaw = trim((string)($_POST['batch'] ?? ''));
    $batch = filter_var($batchRaw, FILTER_VALIDATE_INT);
    $instructionVersion = trim((string)($_POST['instruction_version'] ?? ''));
    if ($batchRaw === '' || $batch === false || $batch < 0) {
        throw new InvalidArgumentException('Batch is required and must be zero or greater.');
    }
    if ($instructionVersion === '') {
        throw new InvalidArgumentException('Latest instruction version is required.');
    }
    if (!is_array($annotations) || !isset($annotations['annotations']) || !is_array($annotations['annotations'])) {
        throw new InvalidArgumentException('Enter a valid JSON object with an annotations array.');
    }
    $payload = [
        'annotations' => $annotations['annotations'],
        'batch' => $batch,
        'instruction_version' => $instructionVersion,
    ];
    $report = roadqa_validate_with_engine($payload);
    $reportId = roadqa_store_report($db, (int)$actor['id'], $report, null, 'manual', 'Manual JSON validation');
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'manual_qa_run', 'qa_report', $reportId,
        ['verdict' => $report['verdict'] ?? '']);
    roadqa_redirect('report', ['id' => $reportId]);
}

function roadqa_upload_label(PDO $db, array $actor): void
{
    if (empty($_FILES['label_file']['tmp_name']) || !is_uploaded_file($_FILES['label_file']['tmp_name'])) {
        throw new InvalidArgumentException('Choose a label JSON file.');
    }
    $size = (int)($_FILES['label_file']['size'] ?? 0);
    if ($size < 1 || $size > 160 * 1024 * 1024) {
        throw new InvalidArgumentException('The label file must be between 1 byte and 160 MB.');
    }
    $samplePath = null;
    $sampleName = null;
    if (!empty($_FILES['sample_file']['tmp_name']) && is_uploaded_file($_FILES['sample_file']['tmp_name'])) {
        $sampleSize = (int)($_FILES['sample_file']['size'] ?? 0);
        if ($sampleSize < 1 || $sampleSize > 160 * 1024 * 1024) {
            throw new InvalidArgumentException('The optional sample file exceeds 160 MB.');
        }
        $samplePath = (string)$_FILES['sample_file']['tmp_name'];
        $sampleName = (string)($_FILES['sample_file']['name'] ?? 'sample.json');
    }
    $dataset = trim((string)($_POST['dataset'] ?? ''));
    $dataset = $dataset === '' ? null : roadqa_segments_dataset_identifier($dataset);
    $batchRaw = trim((string)($_POST['batch'] ?? ''));
    $batch = $batchRaw === '' ? null : filter_var($batchRaw, FILTER_VALIDATE_INT);
    $instructionVersion = trim((string)($_POST['instruction_version'] ?? ''));
    if ($batch === null || $batch === false || $batch < 0) {
        throw new InvalidArgumentException('Batch is required and must be zero or greater.');
    }
    if ($instructionVersion === '') {
        throw new InvalidArgumentException('Latest instruction version is required.');
    }
    $report = roadqa_validate_uploaded_label(
        (string)$_FILES['label_file']['tmp_name'],
        (string)($_FILES['label_file']['name'] ?? 'label.json'),
        $samplePath,
        $sampleName,
        $dataset,
        $batch !== false ? $batch : null
    );
    $reportId = roadqa_store_report($db, (int)$actor['id'], $report, null, 'uploaded_label',
        (string)($_FILES['label_file']['name'] ?? 'label.json'));
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'label_uploaded_and_verified',
        'qa_report', $reportId);
    roadqa_redirect('report', ['id' => $reportId]);
}

function roadqa_import_report(PDO $db, array $actor): void
{
    if (empty($_FILES['report_file']['tmp_name']) || !is_uploaded_file($_FILES['report_file']['tmp_name'])) {
        throw new InvalidArgumentException('Choose a RoadQA report JSON file.');
    }
    $report = json_decode((string)file_get_contents($_FILES['report_file']['tmp_name']), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($report) || !isset($report['findings']) || !is_array($report['findings'])) {
        throw new InvalidArgumentException('The uploaded file is not a RoadQA report.');
    }
    $reportId = roadqa_store_report($db, (int)$actor['id'], $report, null, 'imported_report',
        (string)($_FILES['report_file']['name'] ?? 'report.json'));
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'report_imported', 'qa_report', $reportId);
    roadqa_redirect('report', ['id' => $reportId]);
}

function roadqa_propose_correction(PDO $db, array $actor): void
{
    $reportId = filter_var($_POST['report_id'] ?? null, FILTER_VALIDATE_INT);
    $original = json_decode((string)($_POST['original'] ?? '{}'), true);
    $proposed = json_decode((string)($_POST['proposed'] ?? '{}'), true);
    $reason = trim((string)($_POST['reason'] ?? ''));
    if (!$reportId || !is_array($original) || !is_array($proposed) || $original === $proposed || strlen($reason) < 3) {
        throw new InvalidArgumentException('Provide the original/proposed JSON and a meaningful correction reason.');
    }
    roadqa_begin_write_transaction($db);
    try {
        $insert = $db->prepare('INSERT INTO correction_proposals(work_item_id,qa_report_id,original_json,proposed_json,reason,status,
            created_by,created_by_label,decision_feedback,created_at,reviewed_by,reviewed_by_label,reviewed_at)
            VALUES(NULL,:report,:original,:proposed,:reason,\'pending\',:actor,:label,\'\',:created,NULL,NULL,NULL)');
        $insert->execute([
            ':report' => $reportId,
            ':original' => json_encode($original, JSON_THROW_ON_ERROR),
            ':proposed' => json_encode($proposed, JSON_THROW_ON_ERROR),
            ':reason' => $reason,
            ':actor' => (int)$actor['id'],
            ':label' => (string)$actor['display_name'],
            ':created' => roadqa_now(),
        ]);
        $proposalId = (int)$db->lastInsertId();
        $db->commit();
        roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'correction_proposed',
            'correction', $proposalId, ['qa_report_id' => $reportId]);
        roadqa_flash('success', 'Correction proposal recorded. The source annotation was not modified.');
        roadqa_redirect('report', ['id' => $reportId]);
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function roadqa_approve_correction(PDO $db, array $actor): void
{
    roadqa_decide_correction($db, $actor, 'approved');
}

function roadqa_reject_correction(PDO $db, array $actor): void
{
    roadqa_decide_correction($db, $actor, 'rejected');
}

function roadqa_decide_correction(PDO $db, array $actor, string $status): void
{
    $id = filter_var($_POST['proposal_id'] ?? null, FILTER_VALIDATE_INT);
    $feedback = trim((string)($_POST['feedback'] ?? ''));
    if (!$id) {
        throw new InvalidArgumentException('Correction proposal is required.');
    }
    $query = $db->prepare('SELECT qa_report_id,status FROM correction_proposals WHERE id=:id');
    $query->execute([':id' => $id]);
    $proposal = $query->fetch();
    if (!$proposal) {
        throw new RuntimeException('Correction proposal not found.');
    }
    if ($proposal['status'] !== 'pending') {
        throw new RuntimeException('This correction proposal has already been reviewed.');
    }
    $db->prepare('UPDATE correction_proposals SET status=:status,reviewed_by=:reviewer,reviewed_by_label=:label,
        decision_feedback=:feedback,reviewed_at=:reviewed WHERE id=:id')
        ->execute([':status' => $status, ':reviewer' => (int)$actor['id'], ':label' => (string)$actor['display_name'],
            ':feedback' => $feedback, ':reviewed' => roadqa_now(), ':id' => $id]);
    roadqa_audit($db, (int)$actor['id'], (string)$actor['display_name'], 'correction_' . rtrim($status, 'd'),
        'correction', $id, ['qa_report_id' => (int)$proposal['qa_report_id'], 'feedback' => $feedback]);
    roadqa_flash('success', 'Correction decision recorded.');
    roadqa_redirect('report', ['id' => (int)$proposal['qa_report_id']]);
}
