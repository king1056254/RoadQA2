<?php
declare(strict_types=1);

function roadqa_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . roadqa_h(roadqa_csrf_token()) . '">';
}

function roadqa_status_text(string $status): string
{
    return [
        'pending' => 'Pending',
        'reviewed' => 'Reviewed',
        'good' => 'Good',
        'corrections_needed' => 'Corrections needed',
        'rejected' => 'Rejected',
    ][$status] ?? 'Unknown';
}

function roadqa_status_badge(string $status): string
{
    return '<span class="status status-' . roadqa_h($status) . '">' . roadqa_h(roadqa_status_text($status)) . '</span>';
}

function roadqa_page_start(string $title, string $active, ?array $user): void
{
    $name = $user ? (string)$user['display_name'] : 'RoadQA';
    $navigation = $user
        ? [
            'dashboard' => ['Overview', '⌂'],
            'tasks' => ['Work queue', '▤'],
        ]
        : [];
    if ($user && in_array($user['role'], ['admin', 'manager'], true)) {
        $navigation['team'] = ['Team', '♙'];
        $navigation['qa'] = ['QA validation', '⌕'];
        $navigation['settings'] = ['Settings', '⚙'];
    }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="theme-color" content="#111c2c">';
    echo '<title>' . roadqa_h($title) . ' · RoadQA</title>';
    echo '<link rel="stylesheet" href="frontend/public/assets/app.css?v=6"></head><body>';
    echo '<div class="shell">';
    if ($user) {
        echo '<aside class="sidebar"><a class="brand" href="index.php?page=dashboard">';
        echo '<span class="brand-mark">R</span><span><b>RoadQA</b><small>QUALITY WORKSPACE</small></span></a>';
        echo '<p class="nav-caption">WORKSPACE</p><nav class="nav">';
        foreach ($navigation as $page => [$label, $icon]) {
            $class = $active === $page ? 'nav-item active' : 'nav-item';
            echo '<a class="' . $class . '" href="index.php?page=' . roadqa_h($page) . '">';
            echo '<span>' . roadqa_h($icon) . '</span>' . roadqa_h($label) . '</a>';
        }
        echo '</nav><div class="sidebar-bottom"><span class="online-dot"></span>';
        echo '<div><b>Private workspace</b><small>Role-based access enabled</small></div></div></aside>';
    } else {
        echo '<aside class="auth-aside"><a class="brand" href="index.php?page=login">';
        echo '<span class="brand-mark">R</span><span><b>RoadQA</b><small>ANNOTATION QUALITY</small></span></a>';
        echo '<div class="auth-aside-copy"><span class="eyebrow">ROAD ANNOTATION QUALITY</span>';
        echo '<h1>Better reviews.<br><em>Clearer outcomes.</em></h1>';
        echo '<p>Assign annotation work, review every submission, and keep a traceable history of corrections and decisions.</p>';
        echo '<div class="assurance"><span>✓</span> Work remains attributable to its tasker</div>';
        echo '<div class="assurance"><span>✓</span> Revisions and review decisions are retained</div>';
        echo '<div class="assurance"><span>✓</span> Source annotations are never silently changed</div></div>';
        echo '<div class="auth-aside-footer">ROADQA AI · PRIVATE TEAM PORTAL</div></aside>';
    }
    echo '<main class="' . ($user ? 'main' : 'auth-main') . '">';
    if ($user) {
        echo '<header class="topbar"><div><span class="crumb">Workspace</span><span class="crumb-sep">/</span>';
        echo '<strong>' . roadqa_h($title) . '</strong></div><div class="user-menu">';
        echo '<span class="role-chip">' . roadqa_h(ucfirst((string)$user['role'])) . '</span>';
        echo '<span class="user-name">' . roadqa_h($name) . '</span>';
        echo '<form method="post" action="index.php">' . roadqa_csrf_field();
        echo '<input type="hidden" name="action" value="logout"><button class="link-button" type="submit">Sign out</button></form></div></header>';
    }
}

function roadqa_page_end(): void
{
    echo '<footer class="footer"><span>© 2026 RoadQA. All rights reserved. Powered by Daylight.</span>';
    echo '<nav class="footer-links" aria-label="Legal and help">';
    echo '<a href="index.php?page=how-to-use">How to use</a>';
    echo '<a href="index.php?page=terms">Terms and conditions</a>';
    echo '<a href="index.php?page=privacy">Privacy policy</a>';
    echo '</nav>';
    echo '<span>Review actions are recorded · Source labels are not modified</span></footer>';
    echo '<script src="frontend/public/assets/portal.js?v=6" defer></script></main></div></body></html>';
}

function roadqa_render_flash(?array $flash, ?string $error): void
{
    if ($error !== null && $error !== '') {
        echo '<div class="alert alert-error" role="alert">' . roadqa_h($error) . '</div>';
    }
    if ($flash && isset($flash['message'])) {
        $type = ($flash['type'] ?? '') === 'success' ? 'success' : 'error';
        echo '<div class="alert alert-' . $type . '" role="status">' . roadqa_h((string)$flash['message']) . '</div>';
    }
}

function roadqa_render_auth(PDO $db, string $page, ?array $flash, ?string $error): void
{
    $titles = [
        'setup' => 'Administrator setup',
        'forgot-password' => 'Forgot password',
        'reset-password' => 'Reset password',
    ];
    roadqa_page_start($titles[$page] ?? 'Sign in', '', null);
    echo '<section class="auth-card">';
    roadqa_render_flash($flash, $error);
    if ($page === 'setup' && !roadqa_has_admin($db)) {
        echo '<span class="eyebrow">SECURE INITIALIZATION</span><h2>Create your administrator account</h2>';
        echo '<p class="auth-intro">No email verification is required. Protect this setup page until the first administrator is created.</p>';
        echo '<form method="post" action="index.php?page=setup" class="form-stack">';
        echo roadqa_csrf_field() . '<input type="hidden" name="action" value="setup_admin">';
        echo roadqa_form_field('Administrator name', 'display_name', 'text', '', 'Full name', 'required maxlength="100" autocomplete="name"');
        echo roadqa_form_field('Administrator email', 'email', 'email', '', 'you@example.com', 'required maxlength="254" autocomplete="email"');
        echo roadqa_form_field('Password', 'password', 'password', '', 'At least 6 characters', 'required minlength="6" autocomplete="new-password"');
        echo roadqa_form_field('Confirm password', 'password_confirmation', 'password', '', 'Repeat password', 'required minlength="6" autocomplete="new-password"');
        echo '<button class="button button-primary button-block" type="submit">Create administrator</button></form>';
        echo '<p class="auth-switch"><a href="index.php?page=login">Return to sign in</a></p>';
    } elseif ($page === 'forgot-password') {
        echo '<span class="eyebrow">ACCOUNT RECOVERY</span><h2>Forgot your password?</h2>';
        echo '<p class="auth-intro">Enter your account email. If it exists and SMTP is configured, a one-hour reset link will be sent.</p>';
        echo '<form method="post" action="index.php?page=forgot-password" class="form-stack">';
        echo roadqa_csrf_field() . '<input type="hidden" name="action" value="forgot_password">';
        echo roadqa_form_field('Email address', 'email', 'email', '', 'you@company.com', 'required maxlength="254" autocomplete="email"');
        echo '<button class="button button-primary button-block" type="submit">Send reset link</button></form>';
        echo '<p class="auth-switch"><a href="index.php?page=login">Return to sign in</a></p>';
    } elseif ($page === 'reset-password') {
        $token = trim((string)($_GET['token'] ?? ''));
        echo '<span class="eyebrow">ACCOUNT RECOVERY</span><h2>Choose a new password</h2>';
        if ($token === '') {
            echo '<div class="alert alert-error">The reset link is missing its token.</div>';
        } else {
            echo '<form method="post" action="index.php?page=reset-password" class="form-stack">';
            echo roadqa_csrf_field() . '<input type="hidden" name="action" value="reset_password">';
            echo '<input type="hidden" name="token" value="' . roadqa_h($token) . '">';
            echo roadqa_form_field('New password', 'password', 'password', '', 'At least 6 characters', 'required minlength="6" autocomplete="new-password"');
            echo roadqa_form_field('Confirm password', 'password_confirmation', 'password', '', 'Repeat password', 'required minlength="6" autocomplete="new-password"');
            echo '<button class="button button-primary button-block" type="submit">Update password</button></form>';
        }
        echo '<p class="auth-switch"><a href="index.php?page=login">Return to sign in</a></p>';
    } else {
        echo '<span class="eyebrow">TEAM ACCESS</span><h2>Welcome back</h2>';
        echo '<p class="auth-intro">Sign in to review annotation work and team progress.</p>';
        echo '<form method="post" action="index.php?page=login" class="form-stack">';
        echo roadqa_csrf_field() . '<input type="hidden" name="action" value="login">';
        echo roadqa_form_field('Email address', 'email', 'email', '', 'you@company.com', 'required maxlength="254" autocomplete="username"');
        echo roadqa_form_field('Password', 'password', 'password', '', 'Enter your password', 'required autocomplete="current-password"');
        echo '<button class="button button-primary button-block" type="submit">Sign in</button></form>';
        echo '<p class="auth-switch"><a href="index.php?page=forgot-password">Forgot password?</a></p>';
        if (!roadqa_has_admin($db)) {
            echo '<p class="auth-switch">First time here? <a href="index.php?page=setup">Set up the first administrator</a></p>';
        } else {
            echo '<p class="auth-hint">Tasker accounts are provisioned by an administrator. Contact your team admin if you need access.</p>';
        }
    }
    echo '</section>';
    roadqa_page_end();
}

function roadqa_form_field(
    string $label,
    string $name,
    string $type,
    string $value,
    string $placeholder,
    string $attributes = ''
): string {
    return '<label class="field"><span>' . roadqa_h($label) . '</span><input type="' . roadqa_h($type)
        . '" name="' . roadqa_h($name) . '" value="' . roadqa_h($value) . '" placeholder="'
        . roadqa_h($placeholder) . '" ' . $attributes . '></label>';
}

function roadqa_count_items(PDO $db, string $where, array $parameters): int
{
    $statement = $db->prepare('SELECT COUNT(*) FROM work_items ' . $where);
    $statement->execute($parameters);
    return (int)$statement->fetchColumn();
}

function roadqa_list_items(PDO $db, array $user, int $limit = 100): array
{
    $sql = 'SELECT w.*, u.display_name AS tasker_name, u.email AS tasker_email,
                   creator.display_name AS creator_name,
                   submitter.display_name AS submitter_name,
                   reviewer.display_name AS reviewer_name
            FROM work_items w
            JOIN users u ON u.id = w.tasker_id
            JOIN users creator ON creator.id = w.created_by
            LEFT JOIN work_revisions wr ON wr.id = (
                SELECT wr2.id FROM work_revisions wr2
                WHERE wr2.work_item_id=w.id ORDER BY wr2.revision DESC,wr2.id DESC LIMIT 1
            )
            LEFT JOIN users submitter ON submitter.id = wr.submitted_by
            LEFT JOIN work_reviews rv ON rv.id = (
                SELECT rv2.id FROM work_reviews rv2
                WHERE rv2.work_item_id=w.id ORDER BY rv2.id DESC LIMIT 1
            )
            LEFT JOIN users reviewer ON reviewer.id = rv.reviewer_id';
    if ($user['role'] === 'tasker') {
        $sql .= ' WHERE w.tasker_id = :tasker_id';
    }
    $sql .= " ORDER BY CASE w.status
                WHEN 'corrections_needed' THEN 0 WHEN 'pending' THEN 1 WHEN 'reviewed' THEN 2
                WHEN 'rejected' THEN 3 ELSE 4 END, w.updated_at DESC LIMIT " . max(1, min(200, $limit));
    $statement = $db->prepare($sql);
    if ($user['role'] === 'tasker') {
        $statement->execute([':tasker_id' => $user['id']]);
    } else {
        $statement->execute();
    }
    return $statement->fetchAll();
}

function roadqa_internal_review_state(array $item, string $reviewLabel): array
{
    if ((int)$item['revision'] === 0) {
        return ['Not submitted', 'optional'];
    }
    return match ((string)$item['status']) {
        'reviewed' => ['Reviewed', 'reviewed'],
        'good' => ['Approved', 'good'],
        'corrections_needed' => ['Changes requested', 'warning'],
        'rejected' => ['Rejected', 'failed'],
        default => ['Awaiting ' . $reviewLabel, 'pending'],
    };
}

function roadqa_client_review_state(string $status): array
{
    return match ($status) {
        'verified' => ['Verified', 'good'],
        'changes_requested' => ['Changes requested', 'warning'],
        default => ['Pending', 'pending'],
    };
}

function roadqa_render_work_table(
    array $items,
    bool $isAdmin,
    string $internalReviewLabel = 'Execo',
    string $clientReviewLabel = 'Rivian'
): void
{
    if (!$items) {
        echo '<div class="empty-state"><span class="empty-icon">▤</span><h3>No work items yet</h3>';
        echo '<p>New assignments and submissions will appear here.</p></div>';
        return;
    }
    echo '<div class="table-wrap"><table><thead><tr><th>Work item</th><th>Batch / started</th>';
    if ($isAdmin) {
        echo '<th>Tasker</th>';
    }
    echo '<th>Checklist</th><th>' . roadqa_h($internalReviewLabel) . '</th><th>' . roadqa_h($clientReviewLabel);
    echo '</th><th>Completed</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($items as $item) {
        $id = (int)$item['id'];
        $pendingHint = $item['status'] === 'pending'
            ? ((int)$item['revision'] === 0 ? ' · Not submitted' : ' · Awaiting review')
            : '';
        echo '<tr><td><a class="table-title" href="index.php?page=task&id=' . $id . '">' . roadqa_h($item['title']) . '</a>';
        if (!empty($item['segments_url'])) {
            echo '<small><a class="external-task-link" href="' . roadqa_h($item['segments_url'])
                . '" target="_blank" rel="noopener noreferrer">Open Segments.ai task</a></small>';
        } else {
            echo '<small>' . roadqa_h($item['external_ref'] ?: 'No external reference') . '</small>';
        }
        echo '</td><td>' . roadqa_h($item['batch_code'] ?: '—') . '<small>' . roadqa_h($item['start_date'] ?: 'No start date') . '</small></td>';
        if ($isAdmin) {
            echo '<td>' . roadqa_h($item['tasker_name']) . '<small>' . roadqa_h($item['tasker_email']) . '</small></td>';
        }
        $components = [];
        foreach ([
            ['labeling_required', 'labeling_done', 'L'],
            ['attributes_required', 'attributes_done', 'A'],
            ['linking_required', 'linking_done', 'K'],
        ] as [$required, $done, $shortName]) {
            $components[] = '<span class="task-check-status '
                . ((int)$item[$required] === 0 ? 'not-required' : ((int)$item[$done] === 1 ? 'complete' : 'incomplete'))
                . '" title="' . ($shortName === 'L' ? 'Labeling' : ($shortName === 'A' ? 'Attributes' : 'Linking')) . '">'
                . $shortName . '</span>';
        }
        echo '<td><div class="task-check-statuses">' . implode('', $components) . '</div></td>';
        [$internalText, $internalClass] = roadqa_internal_review_state($item, $internalReviewLabel);
        [$clientText, $clientClass] = roadqa_client_review_state((string)$item['client_review_status']);
        echo '<td><span class="status status-' . roadqa_h($internalClass) . '">' . roadqa_h($internalText) . '</span></td>';
        echo '<td><span class="status status-' . roadqa_h($clientClass) . '">' . roadqa_h($clientText) . '</span></td>';
        echo '<td>' . roadqa_h($item['task_completion_date'] ?: '—') . '</td>';
        echo '<td>' . roadqa_status_badge((string)$item['status']) . '<small>' . roadqa_h(trim($pendingHint, ' ·')) . '</small></td>';
        echo '<td><a class="row-action" href="index.php?page=task&id=' . $id . '">Open →</a></td></tr>';
    }
    echo '</tbody></table></div>';
}

function roadqa_render_dashboard(PDO $db, array $user): void
{
    $isAdmin = in_array($user['role'], ['admin', 'manager'], true);
    $where = $isAdmin ? '' : ' WHERE tasker_id = :tasker_id';
    $params = $isAdmin ? [] : [':tasker_id' => $user['id']];
    $stats = [];
    foreach ([
        'pending' => 'Pending',
        'reviewed' => 'Reviewed',
        'corrections_needed' => 'Corrections needed',
        'good' => 'Good',
        'rejected' => 'Rejected',
    ] as $status => $label) {
        $stats[$status] = roadqa_count_items($db, $where . ($where === '' ? ' WHERE status = :status' : ' AND status = :status'),
            $params + [':status' => $status]);
    }
    $items = roadqa_list_items($db, $user, 8);
    echo '<div class="page-heading"><div><span class="eyebrow">TEAM OVERVIEW</span>';
    echo '<h1>' . ($isAdmin ? 'Review operations' : 'Your annotation work') . '</h1>';
    echo '<p>' . ($isAdmin ? 'Track submissions, reviews, corrections, and team activity.' : 'See your assigned items, review decisions, and requested corrections.') . '</p></div>';
    if ($isAdmin) {
        echo '<a class="button button-primary" href="index.php?page=tasks#new-task">＋ Assign work</a>';
    }
    echo '</div><div class="metric-grid">';
    foreach ($stats as $status => $count) {
        echo '<article class="metric-card"><span class="metric-label">' . roadqa_h(roadqa_status_text($status)) . '</span>';
        echo '<strong>' . $count . '</strong><small>' . ($status === 'pending' ? 'Assigned or awaiting review' : 'Work items') . '</small></article>';
    }
    echo '</div><section class="panel"><div class="panel-heading"><div><h2>Recent work</h2>';
    echo '<p>' . ($isAdmin ? 'Latest team items and their review state.' : 'Your latest assignments and submissions.') . '</p></div>';
    echo '<a class="text-link" href="index.php?page=tasks">View work queue →</a></div>';
    roadqa_render_work_table(
        $items,
        $isAdmin,
        roadqa_site_setting($db, 'internal_review_label', 'Execo'),
        roadqa_site_setting($db, 'client_review_label', 'Rivian')
    );
    echo '</section>';
    if ($isAdmin) {
        $taskers = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'tasker' AND is_active = 1")->fetchColumn();
        echo '<div class="info-strip"><div><b>' . $taskers . ' active tasker' . ($taskers === 1 ? '' : 's') . '</b>';
        echo '<span>Manage accounts, temporary passwords, and task assignment.</span></div>';
        echo '<a class="text-link" href="index.php?page=team">Manage team →</a></div>';
    }
}

function roadqa_render_tasks(PDO $db, array $user): void
{
    $isAdmin = in_array($user['role'], ['admin', 'manager'], true);
    echo '<div class="page-heading"><div><span class="eyebrow">WORK QUEUE</span><h1>' . ($isAdmin ? 'Team work items' : 'Assigned to you') . '</h1>';
    echo '<p>' . ($isAdmin ? 'Review submitted annotations and track all tasker statuses.' : 'Submit annotation JSON and follow reviewer feedback.') . '</p></div></div>';
    if ($isAdmin) {
        $taskers = $db->query("SELECT id, display_name, email FROM users WHERE role = 'tasker' AND is_active = 1 ORDER BY display_name")->fetchAll();
        $defaults = roadqa_site_setting_defaults();
        $batchPrefix = roadqa_site_setting($db, 'batch_prefix', $defaults['batch_prefix']);
        echo '<section class="panel form-panel" id="new-task"><div class="panel-heading"><div><h2>Assign a work item</h2>';
        echo '<p>Capture the batch, Segments.ai task link, and work checklist so assignments match the production tracker.</p></div></div>';
        if (!$taskers) {
            echo '<div class="alert alert-info">Add a tasker account before assigning work. <a href="index.php?page=team">Manage team →</a></div>';
        } else {
            echo '<form method="post" action="index.php?page=tasks#new-task" class="task-create-form">';
            echo roadqa_csrf_field() . '<input type="hidden" name="action" value="create_work_item">';
            echo '<label class="field"><span>Task title</span><input name="title" maxlength="160" required placeholder="Example: LTD road annotation review"></label>';
            echo '<label class="field"><span>Batch code</span><input name="batch_code" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9_-]{0,31}" placeholder="' . roadqa_h($batchPrefix) . '-001"></label>';
            echo '<label class="field"><span>Assign to</span><select name="tasker_id" required><option value="">Choose tasker</option>';
            foreach ($taskers as $tasker) {
                echo '<option value="' . (int)$tasker['id'] . '">' . roadqa_h($tasker['display_name']) . ' · ' . roadqa_h($tasker['email']) . '</option>';
            }
            echo '</select></label>';
            echo '<label class="field"><span>Start date</span><input name="start_date" type="date" required value="' . roadqa_h(date('Y-m-d')) . '"></label>';
            echo '<label class="field field-wide"><span>Segments.ai task link</span><input name="segments_url" type="url" maxlength="1000" placeholder="https://segments.ai/..."></label>';
            echo '<label class="field"><span>Sample / external reference</span><input name="external_ref" maxlength="160" placeholder="Sample UUID, dataset item, or project reference"></label>';
            echo '<fieldset class="task-requirements field-wide"><legend>Required work checklist</legend><div class="task-requirements-options">';
            foreach ([
                'task_default_labeling' => ['labeling_required', 'Labeling'],
                'task_default_attributes' => ['attributes_required', 'Attributes'],
                'task_default_linking' => ['linking_required', 'Linking'],
            ] as $settingKey => [$fieldName, $label]) {
                $checked = roadqa_site_setting($db, $settingKey, $defaults[$settingKey]) === '1' ? ' checked' : '';
                echo '<label class="task-requirement"><input type="checkbox" name="' . roadqa_h($fieldName) . '" value="1"' . $checked . '>';
                echo '<span>' . roadqa_h($label) . '</span></label>';
            }
            echo '</div><small>These defaults can be changed in Settings for future assignments.</small></fieldset>';
            echo '<label class="field field-wide"><span>Instructions</span><textarea name="instructions" maxlength="5000" rows="3" placeholder="Describe the scope and expected annotation deliverable"></textarea></label>';
            echo '<div class="field-wide"><button class="button button-primary" type="submit">Assign work item</button></div></form>';
        }
        echo '</section>';
    }
    $items = roadqa_list_items($db, $user, 200);
    echo '<section class="panel"><div class="panel-heading"><div><h2>' . ($isAdmin ? 'All assignments' : 'Your assignments') . '</h2>';
    echo '<p>' . count($items) . ' work item' . (count($items) === 1 ? '' : 's') . ' · Latest revision and status shown.</p></div></div>';
    roadqa_render_work_table(
        $items,
        $isAdmin,
        roadqa_site_setting($db, 'internal_review_label', 'Execo'),
        roadqa_site_setting($db, 'client_review_label', 'Rivian')
    );
    echo '</section>';
}

function roadqa_get_work_item(PDO $db, int $id, array $user): ?array
{
    $sql = 'SELECT w.*, t.display_name AS tasker_name, t.email AS tasker_email,
                   c.display_name AS creator_name,
                   submitter.display_name AS submitter_name,
                   reviewer.display_name AS reviewer_name
            FROM work_items w JOIN users t ON t.id = w.tasker_id
            JOIN users c ON c.id = w.created_by
            LEFT JOIN work_revisions wr ON wr.id=(SELECT wr2.id FROM work_revisions wr2 WHERE wr2.work_item_id=w.id ORDER BY wr2.revision DESC,wr2.id DESC LIMIT 1)
            LEFT JOIN users submitter ON submitter.id=wr.submitted_by
            LEFT JOIN work_reviews rv ON rv.id=(SELECT rv2.id FROM work_reviews rv2 WHERE rv2.work_item_id=w.id ORDER BY rv2.id DESC LIMIT 1)
            LEFT JOIN users reviewer ON reviewer.id=rv.reviewer_id
            WHERE w.id = :id';
    $parameters = [':id' => $id];
    if ($user['role'] === 'tasker') {
        $sql .= ' AND w.tasker_id = :tasker_id';
        $parameters[':tasker_id'] = $user['id'];
    }
    $statement = $db->prepare($sql);
    $statement->execute($parameters);
    $item = $statement->fetch();
    return $item ?: null;
}

function roadqa_render_task(PDO $db, array $user, int $id): void
{
    $item = roadqa_get_work_item($db, $id, $user);
    if (!$item) {
        http_response_code(404);
        echo '<div class="alert alert-error">Work item not found.</div>';
        return;
    }
    $isAdmin = in_array($user['role'], ['admin', 'manager'], true);
    $internalReviewLabel = roadqa_site_setting($db, 'internal_review_label', 'Execo');
    $clientReviewLabel = roadqa_site_setting($db, 'client_review_label', 'Rivian');
    echo '<div class="page-heading"><div><span class="eyebrow"><a href="index.php?page=tasks">WORK QUEUE</a> / ITEM ' . (int)$item['id'] . '</span>';
    echo '<h1>' . roadqa_h($item['title']) . '</h1><p>' . roadqa_h($item['external_ref'] ?: 'No external reference') . '</p></div>';
    echo roadqa_status_badge((string)$item['status']) . '</div>';
    echo '<div class="detail-grid"><div class="detail-main">';
    echo '<section class="panel"><div class="panel-heading"><div><h2>Assignment details</h2><p>Created by ' . roadqa_h($item['creator_name']) . ' · Updated ' . roadqa_h($item['updated_at']) . '</p></div></div>';
    echo '<div class="detail-content"><p class="detail-label">Instructions</p><div class="instruction-box">' . nl2br(roadqa_h($item['instructions'] ?: 'No additional instructions.')) . '</div>';
    echo '<p class="detail-label">Ownership and attribution</p>';
    echo '<p>Assigned by <b>' . roadqa_h($item['creator_name']) . '</b> to <b>' . roadqa_h($item['tasker_name']) . '</b>.</p>';
    echo '<p>Submitted by <b>' . roadqa_h((string)($item['submitter_name'] ?: 'Not yet submitted')) . '</b>.';
    echo ' Last reviewer: <b>' . roadqa_h((string)($item['reviewer_name'] ?: 'Not yet reviewed')) . '</b>.</p>';
    if ($isAdmin) {
        echo '<p class="detail-label">Assigned tasker</p><p>' . roadqa_h($item['tasker_name']) . ' <span class="muted">(' . roadqa_h($item['tasker_email']) . ')</span></p>';
    }
    echo '<p class="detail-label">Submission</p>';
    if ($item['annotation_json']) {
        echo '<pre class="json-view">' . roadqa_h($item['annotation_json']) . '</pre>';
        echo '<p class="muted">Revision ' . (int)$item['revision'] . ' · Submitted ' . roadqa_h((string)$item['submitted_at']) . '</p>';
    } else {
        echo '<div class="empty-inline">No annotation has been submitted yet.</div>';
    }
    echo '</div></section>';

    [$internalReviewText, $internalReviewClass] = roadqa_internal_review_state($item, $internalReviewLabel);
    [$clientReviewText, $clientReviewClass] = roadqa_client_review_state((string)$item['client_review_status']);
    echo '<section class="panel task-tracker-panel"><div class="panel-heading"><div><h2>Production task tracker</h2>';
    echo '<p>Checklist progress, completion details, and review stages.</p></div></div><div class="task-tracker-grid">';
    echo '<div><small>Batch / start date</small><strong>' . roadqa_h($item['batch_code'] ?: 'Not set') . '</strong>';
    echo '<span>' . roadqa_h($item['start_date'] ?: 'No start date') . '</span></div>';
    echo '<div><small>Labeling</small><strong>' . ((int)$item['labeling_required'] === 0 ? 'Not required' : ((int)$item['labeling_done'] === 1 ? 'Complete' : 'To do')) . '</strong></div>';
    echo '<div><small>Attributes</small><strong>' . ((int)$item['attributes_required'] === 0 ? 'Not required' : ((int)$item['attributes_done'] === 1 ? 'Complete' : 'To do')) . '</strong></div>';
    echo '<div><small>Linking</small><strong>' . ((int)$item['linking_required'] === 0 ? 'Not required' : ((int)$item['linking_done'] === 1 ? 'Complete' : 'To do')) . '</strong></div>';
    echo '<div><small>Objects / TPT</small><strong>' . ($item['object_count'] === null ? '—' : (int)$item['object_count']) . '</strong>';
    echo '<span>' . ($item['tpt_minutes'] === null ? 'Time not entered' : (int)$item['tpt_minutes'] . ' min') . '</span></div>';
    echo '<div><small>Task completed</small><strong>' . roadqa_h($item['task_completion_date'] ?: 'Not completed') . '</strong></div>';
    echo '<div><small>' . roadqa_h($internalReviewLabel) . '</small><strong><span class="status status-' . roadqa_h($internalReviewClass) . '">' . roadqa_h($internalReviewText) . '</span></strong></div>';
    echo '<div><small>' . roadqa_h($clientReviewLabel) . '</small><strong><span class="status status-' . roadqa_h($clientReviewClass) . '">' . roadqa_h($clientReviewText) . '</span></strong></div>';
    echo '</div>';
    if ($item['segments_url'] !== '') {
        echo '<p class="task-link-actions"><a class="button button-secondary" href="' . roadqa_h($item['segments_url'])
            . '" target="_blank" rel="noopener noreferrer">Open task in Segments.ai</a></p>';
    }
    echo '</section>';

    $reviewsQuery = $db->prepare(
        'SELECT r.*, u.display_name AS reviewer_name FROM work_reviews r
         JOIN users u ON u.id = r.reviewer_id WHERE r.work_item_id = :id ORDER BY r.id DESC'
    );
    $reviewsQuery->execute([':id' => $id]);
    $reviews = $reviewsQuery->fetchAll();
    echo '<section class="panel"><div class="panel-heading"><div><h2>Review history</h2><p>Every review outcome and feedback note is retained.</p></div></div>';
    if (!$reviews) {
        echo '<div class="empty-inline">No review decision has been recorded yet.</div>';
    } else {
        echo '<div class="timeline">';
        foreach ($reviews as $review) {
            echo '<article class="timeline-entry"><div class="timeline-dot"></div><div><div class="timeline-head">';
            echo roadqa_status_badge((string)$review['status']) . '<span>' . roadqa_h($review['reviewer_name']) . ' · ' . roadqa_h($review['created_at']) . '</span></div>';
            echo '<p>' . roadqa_h($review['feedback'] ?: 'No additional feedback.') . '</p></div></article>';
        }
        echo '</div>';
    }
    echo '</section>';

    $revisionsQuery = $db->prepare(
        'SELECT revision, annotation_json, created_at FROM work_revisions
         WHERE work_item_id = :id ORDER BY revision DESC'
    );
    $revisionsQuery->execute([':id' => $id]);
    $revisions = $revisionsQuery->fetchAll();
    echo '<details class="panel history-panel"><summary>Submission versions (' . count($revisions) . ')</summary>';
    if (!$revisions) {
        echo '<p class="muted">No versions yet.</p>';
    }
    foreach ($revisions as $revision) {
        echo '<div class="revision-card"><b>Revision ' . (int)$revision['revision'] . '</b><small>' . roadqa_h($revision['created_at']) . '</small>';
        echo '<pre class="json-view">' . roadqa_h($revision['annotation_json']) . '</pre></div>';
    }
    echo '</details>';

    $reportsQuery = $db->prepare(
        'SELECT id, verdict, created_at FROM qa_reports WHERE work_item_id = :id ORDER BY id DESC'
    );
    $reportsQuery->execute([':id' => $id]);
    $reports = $reportsQuery->fetchAll();
    if ($reports) {
        echo '<section class="panel"><div class="panel-heading"><div><h2>RoadQA inspections</h2><p>Saved reports from the private validation engine.</p></div></div><div class="report-list">';
        foreach ($reports as $report) {
            echo '<a href="index.php?page=report&id=' . (int)$report['id'] . '"><span>Report #' . (int)$report['id'] . '</span>';
            echo '<b>' . roadqa_h((string)$report['verdict']) . '</b><small>' . roadqa_h($report['created_at']) . '</small></a>';
        }
        echo '</div></section>';
    }
    echo '</div><aside class="detail-side">';
    if (!$isAdmin && in_array($item['status'], ['pending', 'corrections_needed'], true)) {
        echo '<section class="panel"><div class="panel-heading"><div><h2>Submit annotation</h2>';
        echo '<p>Submitting creates a new revision and sends the work back for review.</p></div></div>';
        echo '<form method="post" action="index.php?page=task&id=' . $id . '" class="form-stack">';
        echo roadqa_csrf_field() . '<input type="hidden" name="action" value="submit_work">';
        echo '<input type="hidden" name="work_item_id" value="' . $id . '">';
        $taskChecklist = [
            'labeling_required' => ['labeling_done', 'Labeling', 'labeling'],
            'attributes_required' => ['attributes_done', 'Object attributes', 'attributes'],
            'linking_required' => ['linking_done', 'Object linking', 'linking'],
        ];
        $hasRequiredChecklist = false;
        foreach ($taskChecklist as $requiredField => [$doneField, $label, $activity]) {
            if ((int)$item[$requiredField] !== 1) {
                continue;
            }
            $hasRequiredChecklist = true;
            $checked = (int)$item[$doneField] === 1 ? ' checked' : '';
            echo '<label class="task-completion-check"><input type="checkbox" name="' . roadqa_h($doneField) . '" value="1" required' . $checked . '>';
            echo '<span><strong>' . roadqa_h($label) . ' complete</strong><small>Confirm the ' . roadqa_h($activity) . ' work is finished.</small></span></label>';
        }
        if ($hasRequiredChecklist) {
            echo '<p class="form-help">Complete every required checklist item before submitting your revision.</p>';
        }
        echo roadqa_form_field('Object count', 'object_count', 'number', $item['object_count'] === null ? '' : (string)$item['object_count'], 'Optional', 'min="0" max="10000000"');
        echo roadqa_form_field('Time spent (minutes)', 'tpt_minutes', 'number', $item['tpt_minutes'] === null ? '' : (string)$item['tpt_minutes'], 'Optional', 'min="0" max="10080"');
        echo '<label class="field"><span>Annotation JSON</span><textarea name="annotation_json" rows="13" maxlength="2000000" required placeholder=\'{"annotations": []}\'>' . roadqa_h((string)($item['annotation_json'] ?? '')) . '</textarea></label>';
        echo '<p class="form-help">Valid JSON up to 2 MB. The submitted version is preserved in history.</p>';
        echo '<button class="button button-primary button-block" type="submit">Submit for review</button></form></section>';
    }
    if ($isAdmin && $item['annotation_json']) {
        if (in_array($item['status'], ['pending', 'reviewed'], true)) {
            echo '<section class="panel"><div class="panel-heading"><div><h2>Record review</h2><p>Choose an outcome. Corrections and rejection require feedback.</p></div></div>';
            echo '<form method="post" action="index.php?page=task&id=' . $id . '" class="form-stack">';
            echo roadqa_csrf_field() . '<input type="hidden" name="action" value="review_work">';
            echo '<input type="hidden" name="work_item_id" value="' . $id . '">';
            echo '<label class="field"><span>Decision</span><select name="status" required>';
            if ($item['status'] === 'pending') {
                echo '<option value="reviewed">Reviewed · continue review</option>';
            } else {
                echo '<option value="good">Good · approved</option><option value="corrections_needed">Corrections needed</option><option value="rejected">Rejected</option>';
            }
            echo '</select></label>';
            echo '<label class="field"><span>Feedback to tasker</span><textarea name="feedback" rows="5" maxlength="5000" placeholder="Required for corrections or rejection"></textarea></label>';
            echo '<label class="field"><span>Return or reassign to <small>(optional, for corrections/rejection)</small></span><select name="reassign_to"><option value="">Keep current tasker</option>';
            $activeTaskers = $db->query("SELECT id,display_name FROM users WHERE role='tasker' AND is_active=1 ORDER BY display_name")->fetchAll();
            foreach ($activeTaskers as $activeTasker) {
                echo '<option value="' . (int)$activeTasker['id'] . '">' . roadqa_h($activeTasker['display_name']) . '</option>';
            }
            echo '</select></label>';
            echo '<button class="button button-primary button-block" type="submit">Save review decision</button></form></section>';
        }
        echo '<section class="panel"><div class="panel-heading"><div><h2>Run QA checks</h2><p>Use normalized request JSON with an <code>annotations</code> array.</p></div></div>';
        echo '<form method="post" action="index.php?page=task&id=' . $id . '">';
        echo roadqa_csrf_field() . '<input type="hidden" name="action" value="run_qa"><input type="hidden" name="work_item_id" value="' . $id . '">';
        echo '<button class="button button-secondary button-block" type="submit">Validate current submission</button></form>';
        echo '<p class="form-help">The Python QA engine is called server-to-server. Keep its port private on web deployments.</p></section>';
    }
    if ($isAdmin && $item['status'] === 'good') {
        echo '<section class="panel"><div class="panel-heading"><div><h2>' . roadqa_h($clientReviewLabel) . ' review</h2>';
        echo '<p>Record the client’s verification or return feedback to the assigned tasker.</p></div></div>';
        echo '<form method="post" action="index.php?page=task&id=' . $id . '" class="form-stack">';
        echo roadqa_csrf_field() . '<input type="hidden" name="action" value="update_client_review">';
        echo '<input type="hidden" name="work_item_id" value="' . $id . '">';
        echo '<label class="field"><span>Review outcome</span><select name="client_review_status" required>';
        foreach ([
            'pending' => 'Pending client review',
            'verified' => 'Verified',
            'changes_requested' => 'Changes requested',
        ] as $status => $label) {
            $selected = $item['client_review_status'] === $status ? ' selected' : '';
            echo '<option value="' . roadqa_h($status) . '"' . $selected . '>' . roadqa_h($label) . '</option>';
        }
        echo '</select></label><label class="field"><span>Client feedback</span><textarea name="feedback" rows="4" maxlength="5000" placeholder="Required when requesting changes"></textarea></label>';
        echo '<button class="button button-primary button-block" type="submit">Save client review</button></form></section>';
    }
    if (!$isAdmin && in_array($item['status'], ['good', 'rejected'], true)) {
        echo '<section class="panel success-panel"><h2>Review complete</h2><p>This item is ' . roadqa_h(strtolower(roadqa_status_text((string)$item['status']))) . '.</p></section>';
    }
    echo '</aside></div>';
}

function roadqa_render_team(PDO $db, array $user): void
{
    $credentials = $_SESSION['new_team_credentials'] ?? null;
    unset($_SESSION['new_team_credentials']);
    echo '<div class="page-heading"><div><span class="eyebrow">TEAM ACCESS</span><h1>Team directory</h1>';
    echo '<p>Create administrator or tasker accounts and provide temporary passwords through a secure channel.</p></div></div>';
    if (is_array($credentials)) {
        echo '<div class="credential-reveal"><strong>Copy this temporary password now</strong>';
        echo '<p>It is shown once. The new ' . roadqa_h((string)$credentials['role']) . ' must change it at first sign-in.</p>';
        echo '<div><code>' . roadqa_h((string)$credentials['email']) . '</code><code>' . roadqa_h((string)$credentials['password']) . '</code></div></div>';
    }
    echo '<div class="team-grid"><section class="panel"><div class="panel-heading"><div><h2>Add a team member</h2>';
    echo '<p>Invite a teammate. New accounts require a password change on first use.</p></div></div>';
    echo '<form method="post" action="index.php?page=team" class="form-stack">';
    echo roadqa_csrf_field() . '<input type="hidden" name="action" value="create_team_member">';
    echo roadqa_form_field('Full name', 'display_name', 'text', '', 'Tasker name', 'required maxlength="100" autocomplete="name"');
    echo roadqa_form_field('Email address', 'email', 'email', '', 'tasker@company.com', 'required maxlength="254" autocomplete="email"');
    echo '<label class="field"><span>Role</span><select name="role"><option value="tasker">Tasker</option><option value="manager">Manager</option>';
    if ($user['role'] === 'admin') {
        echo '<option value="admin">Administrator</option>';
    }
    echo '</select></label>';
    echo '<button class="button button-primary button-block" type="submit">Create team account</button></form></section>';
    $taskers = $db->query(
        "SELECT u.id, u.display_name, u.email, u.is_active, u.created_at,
                u.role,
                COUNT(w.id) AS work_count,
                SUM(CASE WHEN w.status = 'corrections_needed' THEN 1 ELSE 0 END) AS correction_count,
                SUM(CASE WHEN w.status = 'good' THEN 1 ELSE 0 END) AS good_count
         FROM users u LEFT JOIN work_items w ON w.tasker_id = u.id
         GROUP BY u.id ORDER BY u.role, u.display_name"
    )->fetchAll();
    echo '<section class="panel"><div class="panel-heading"><div><h2>Team roster</h2><p>' . count($taskers) . ' team account' . (count($taskers) === 1 ? '' : 's') . '</p></div></div>';
    if (!$taskers) {
        echo '<div class="empty-inline">No taskers have been added.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>Team member</th><th>Role</th><th>Work items</th><th>Good</th><th>Corrections</th><th>Access</th><th>Actions</th></tr></thead><tbody>';
        foreach ($taskers as $tasker) {
            echo '<tr><td><b>' . roadqa_h($tasker['display_name']) . '</b><small>' . roadqa_h($tasker['email']) . '</small></td>';
            echo '<td>' . roadqa_h(ucfirst($tasker['role'])) . '</td>';
            echo '<td>' . (int)$tasker['work_count'] . '</td><td>' . (int)$tasker['good_count'] . '</td>';
            echo '<td>' . (int)$tasker['correction_count'] . '</td><td>' . ((int)$tasker['is_active'] === 1 ? 'Active' : 'Disabled') . '</td>';
            echo '<td><details><summary class="row-action">Manage</summary>';
            echo '<form method="post" action="index.php?page=team" class="form-stack" style="min-width:260px;margin-top:8px">';
            echo roadqa_csrf_field() . '<input type="hidden" name="action" value="edit_team_member"><input type="hidden" name="user_id" value="' . (int)$tasker['id'] . '">';
            echo '<label class="field"><span>Full name</span><input name="display_name" maxlength="100" required value="' . roadqa_h($tasker['display_name']) . '"></label>';
            echo '<label class="field"><span>Email</span><input name="email" type="email" maxlength="254" required value="' . roadqa_h($tasker['email']) . '"></label>';
            echo '<label class="field"><span>Role</span><select name="role">';
            foreach (['tasker', 'manager', 'admin'] as $role) {
                if ($role === 'admin' && $user['role'] !== 'admin') continue;
                echo '<option value="' . $role . '"' . ($tasker['role'] === $role ? ' selected' : '') . '>' . ucfirst($role) . '</option>';
            }
            echo '</select></label><label class="field"><span>Access</span><select name="is_active">';
            echo '<option value="1"' . ((int)$tasker['is_active'] === 1 ? ' selected' : '') . '>Active</option>';
            echo '<option value="0"' . ((int)$tasker['is_active'] !== 1 ? ' selected' : '') . '>Disabled</option>';
            echo '</select></label><button class="button button-secondary" type="submit">Save changes</button></form>';
            if ((int)$tasker['id'] !== (int)$user['id']) {
                echo '<form method="post" action="index.php?page=team" onsubmit="return confirm(\'Delete or deactivate this team member?\')">';
                echo roadqa_csrf_field() . '<input type="hidden" name="action" value="delete_team_member"><input type="hidden" name="user_id" value="' . (int)$tasker['id'] . '">';
                echo '<button class="button button-secondary" type="submit" style="width:100%;margin-top:7px;color:#b42318">Delete / deactivate</button></form>';
            }
            echo '</details></td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section></div>';
}

function roadqa_render_qa(PDO $db): void
{
    echo '<div class="page-heading"><div><span class="eyebrow">VALIDATION</span><h1>QA validation</h1>';
    echo '<p>Review a Segments.ai sample and assign it to a tasker in one guided flow. Other tools are under Advanced QA tools.</p></div>';
    echo '<a class="text-link" href="index.php?page=settings">Check service status →</a></div>';
    $segmentsResult = $_SESSION['segments_result'] ?? null;
    unset($_SESSION['segments_result']);
    if (is_array($segmentsResult) && isset($segmentsResult['result'])) {
        $result = $segmentsResult['result'];
        echo '<section class="panel"><div class="panel-heading"><div><h2>Segments.ai ';
        echo ($segmentsResult['type'] ?? '') === 'schema' ? 'dataset schema' : 'samples';
        echo '</h2><p>Returned by the private Python backend.</p></div></div>';
        if (($segmentsResult['type'] ?? '') === 'schema') {
            echo '<p class="muted">' . (int)($result['category_count'] ?? 0) . ' categories</p><div class="category-grid">';
            foreach (($result['categories'] ?? []) as $category) {
                echo '<div><b>' . roadqa_h((string)($category['name'] ?? '')) . '</b><code>ID ' . roadqa_h((string)($category['id'] ?? '')) . '</code></div>';
            }
            echo '</div>';
        } elseif (($segmentsResult['type'] ?? '') === 'ml') {
            echo '<div class="metric-grid report-metrics">';
            echo '<article class="metric-card"><span class="metric-label">Training rows</span><strong>' . (int)($result['training_rows'] ?? 0) . '</strong></article>';
            $classCounts = $result['class_counts'] ?? [];
            echo '<article class="metric-card"><span class="metric-label">Labels</span><strong>' . (int)($classCounts['clean'] ?? 0) . ' / ' . (int)($classCounts['correction_required'] ?? 0) . '</strong><small>Clean / correction required</small></article>';
            echo '<article class="metric-card"><span class="metric-label">Validation</span><strong>Not estimated</strong><small>' . roadqa_h((string)($result['validation_status'] ?? 'No independent validation set')) . '</small></article>';
            echo '<article class="metric-card"><span class="metric-label">Mode</span><strong>Advisory</strong><small>' . roadqa_h((string)($result['status'] ?? '')) . '</small></article>';
            echo '</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Sample</th><th>UUID</th><th></th></tr></thead><tbody>';
            foreach (($result['samples'] ?? []) as $sample) {
                echo '<tr><td>' . roadqa_h((string)($sample['name'] ?? 'Unnamed sample')) . '</td>';
                echo '<td><code>' . roadqa_h((string)($sample['uuid'] ?? '')) . '</code></td>';
                echo '<td><div class="button-row"><button class="copy-uuid" type="button" data-uuid="' . roadqa_h((string)($sample['uuid'] ?? '')) . '">Use for validation</button>';
                echo '<button class="button button-secondary assign-segments-sample" type="button" data-uuid="'
                    . roadqa_h((string)($sample['uuid'] ?? '')) . '" data-dataset="'
                    . roadqa_h((string)($segmentsResult['dataset'] ?? '')) . '">Use for task</button></div></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section>';
    }

    $taskers = $db->query("SELECT id,display_name,email FROM users WHERE role='tasker' AND is_active=1 ORDER BY display_name")->fetchAll();
    echo '<section class="panel qa-quick-start"><div class="panel-heading"><div><h2>Review and assign a sample</h2>';
    echo '<p>List samples, select one, choose a tasker, then RoadQA reviews it before creating the assignment.</p></div></div>';
    echo '<div class="qa-workflow-grid">';
    echo '<div class="qa-workflow-step"><div class="qa-workflow-step-heading"><span>1</span><div><h3>Find a sample</h3><p>Paste owner/dataset or copy the actual Segments.ai link target from your tracker, not just its displayed label.</p></div></div>';
    echo '<form method="post" action="index.php?page=qa" class="segments-lookup">';
    echo roadqa_csrf_field() . '<label class="field"><span>Dataset identifier or link</span><input name="dataset" placeholder="owner/dataset or segments.ai/..." required></label>';
    echo '<button class="button button-secondary" name="action" value="load_segments_samples" type="submit">List samples</button></form></div>';
    echo '<div class="qa-workflow-step"><div class="qa-workflow-step-heading"><span>2</span><div><h3>Assign and review</h3>';
    echo '<p>Use a sample above to fill the dataset and UUID, or enter them manually.</p></div></div>';
    echo '<form id="segments-task-form" method="post" action="index.php?page=qa" class="task-create-form">';
    echo roadqa_csrf_field() . '<input type="hidden" name="action" value="assign_segments_task">';
    echo '<label class="field"><span>Dataset identifier or link</span><input name="dataset" required placeholder="owner/dataset or segments.ai/..."></label>';
    echo '<label class="field"><span>Sample UUID</span><input name="sample_uuid" maxlength="128" required placeholder="Select a sample above"></label>';
    if ($taskers) {
        echo '<label class="field"><span>Assign to tasker</span><select name="tasker_id" required><option value="">Choose tasker</option>';
        foreach ($taskers as $tasker) {
            echo '<option value="' . (int)$tasker['id'] . '">' . roadqa_h($tasker['display_name']) . ' · ' . roadqa_h($tasker['email']) . '</option>';
        }
        echo '</select></label>';
    } else {
        echo '<div class="notice notice-warning field-wide">Add an active tasker before assigning a sample. <a href="index.php?page=team">Manage team</a></div>';
    }
    echo '<label class="field"><span>Batch number</span><input name="batch" type="number" min="0" required></label>';
    echo '<label class="field"><span>Instruction version</span><input name="instruction_version" maxlength="100" required placeholder="For example, 2025-09-10"></label>';
    echo '<details class="field-wide qa-more-options"><summary>Optional task settings</summary>';
    echo '<label class="field"><span>Label set</span><input name="labelset" value="ground-truth" required></label>';
    echo '<label class="field"><span>Segments.ai task URL</span><input name="segments_url" type="url" maxlength="1000" placeholder="https://segments.ai/..."></label></details>';
    echo '<div class="field-wide"><button class="button button-primary" type="submit"' . ($taskers ? '' : ' disabled') . '>Review sample and assign task</button></div></form></div>';
    echo '</div></section>';

    echo '<details class="panel qa-advanced-tools"><summary><span><strong>Advanced QA tools</strong>';
    echo '<small>Manual validation, dataset-wide review, model training, reports, and correction audit.</small></span>';
    echo '<span class="settings-details-action">Show tools</span></summary><div class="qa-advanced-content">';
    echo '<div class="qa-grid">';
    echo '<section class="panel"><div class="panel-heading"><div><h2>Validate an exported label</h2>';
    echo '<p>The backend resolves category IDs from the optional live dataset schema.</p></div></div>';
    echo '<form method="post" action="index.php?page=qa" enctype="multipart/form-data" class="form-stack">';
    echo roadqa_csrf_field() . '<input type="hidden" name="action" value="upload_label">';
    echo '<label class="field"><span>Label JSON file</span><input type="file" name="label_file" accept=".json,application/json" required></label>';
    echo '<label class="field"><span>Sample context JSON <small>(optional)</small></span><input type="file" name="sample_file" accept=".json,application/json"></label>';
    echo '<label class="field"><span>Dataset identifier or link <small>(optional)</small></span><input name="dataset" placeholder="owner/dataset or segments.ai/..."></label>';
    echo '<label class="field"><span>Batch</span><input name="batch" type="number" min="0" required></label>';
    echo '<label class="field"><span>Latest instruction version</span><input name="instruction_version" type="text" maxlength="100" required placeholder="Example: 2025-09-10"></label>';
    echo '<p class="form-help">Maximum file size is 160 MB each. The PHP host must allow large uploads. Source files are not retained by the portal.</p>';
    echo '<button class="button button-primary" type="submit">Upload and validate</button></form></section>';

    echo '<section class="panel"><div class="panel-heading"><div><h2>Segments.ai inspection</h2>';
    echo '<p>Load a schema or validate a sample without creating a task.</p></div><span class="role-chip">ADVANCED</span></div>';
    echo '<form method="post" action="index.php?page=qa" class="segments-lookup">';
    echo roadqa_csrf_field() . '<label class="field"><span>Dataset identifier or link</span><input name="dataset" placeholder="owner/dataset or segments.ai/..." required></label>';
    echo '<button class="button button-secondary" name="action" value="load_segments_schema" type="submit">Load dataset schema</button></form>';
    echo '<form method="post" action="index.php?page=qa" class="form-stack segments-validate">';
    echo roadqa_csrf_field() . '<input type="hidden" name="action" value="validate_segments_sample">';
    echo roadqa_form_field('Dataset identifier or link', 'dataset', 'text', '', 'owner/dataset or segments.ai/...', 'required');
    echo roadqa_form_field('Sample UUID', 'sample_uuid', 'text', '', 'Paste a sample UUID', 'required');
    echo roadqa_form_field('Label set', 'labelset', 'text', 'ground-truth', 'ground-truth', 'required');
    echo roadqa_form_field('Batch', 'batch', 'number', '', 'Required', 'min="0" required');
    echo roadqa_form_field('Latest instruction version', 'instruction_version', 'text', '', 'Example: 2025-09-10', 'required maxlength="100"');
    echo '<button class="button button-primary" type="submit">Fetch and validate sample</button></form>';
    echo '<p class="form-help">Segments.ai credentials stay in the private Python backend environment.</p></section>';

    echo '<section class="panel"><div class="panel-heading"><div><h2>Automatic dataset review</h2>';
    echo '<p>Fetch Segments.ai samples and run the complete available RoadQA outcome for each sample.</p></div></div>';
    echo '<form method="post" action="index.php?page=qa" class="task-create-form">';
    echo roadqa_csrf_field() . '<input type="hidden" name="action" value="review_segments_dataset">';
    echo '<label class="field"><span>Dataset identifier or link</span><input name="dataset" required placeholder="owner/dataset or segments.ai/..."></label>';
    echo '<label class="field"><span>Label set</span><input name="labelset" value="ground-truth" required></label>';
    echo '<label class="field"><span>Batch</span><input name="batch" type="number" min="0" required></label>';
    echo '<label class="field"><span>Instruction version</span><input name="instruction_version" maxlength="100" required placeholder="2025-09-10"></label>';
    echo '<label class="field"><span>Page</span><input name="page" type="number" min="1" value="1" required></label>';
    echo '<label class="field"><span>Samples per page</span><input name="per_page" type="number" min="1" max="100" value="100" required></label>';
    echo '<div class="field-wide"><button class="button button-primary" type="submit">Run automatic dataset review</button></div></form></section>';

    echo '<section class="panel"><div class="panel-heading"><div><h2>Train machine learning model</h2>';
    echo '<p>Provide four or more reviewed examples with both labels and <code>{"annotation": {...}, "label": 0|1}</code>. Results stay advisory with this small dataset.</p></div></div>';
    echo '<form method="post" action="index.php?page=qa" class="form-stack">';
    echo roadqa_csrf_field() . '<input type="hidden" name="action" value="train_ml">';
    echo '<p class="form-help">Use label 0 for human-verified clean and 1 for human-verified correction required. The manual guides validation rules; do not treat its prose or synthetic examples as real-world training labels.</p>';
    echo '<label class="field"><span>Training examples JSON array</span><textarea name="training_examples" rows="12" maxlength="5000000" required spellcheck="false"></textarea></label>';
    echo '<button class="button button-primary" type="submit">Train model</button></form></section>';

    echo '<section class="panel qa-panel"><div class="panel-heading"><div><h2>Validate normalized JSON</h2>';
    echo '<p>Request format: <code>{"annotations": [...]}</code>. Report is persisted for admins.</p></div></div>';
    echo '<form method="post" action="index.php?page=qa" class="form-stack">';
    echo roadqa_csrf_field() . '<input type="hidden" name="action" value="run_manual_qa">';
    echo '<label class="field"><span>Batch</span><input name="batch" type="number" min="0" required></label>';
    echo '<label class="field"><span>Latest instruction version</span><input name="instruction_version" type="text" maxlength="100" required placeholder="Example: 2025-09-10"></label>';
    echo '<label class="field"><span>Normalized annotation request JSON</span><textarea name="annotations" rows="18" maxlength="2000000" required spellcheck="false">{"annotations":[]}</textarea></label>';
    echo '<p class="form-help">Maximum input size: 2 MB. Results include incomplete checks and will never report a complete PASS while required modules are missing.</p>';
    echo '<button class="button button-primary" type="submit">Run validation</button></form></section>';
    echo '</div>';

    echo '<section class="panel"><div class="panel-heading"><div><h2>Import an existing report</h2>';
    echo '<p>Imported results are labelled as historical and are not recalculated.</p></div></div>';
    echo '<form method="post" action="index.php?page=qa" enctype="multipart/form-data" class="inline-upload-form">';
    echo roadqa_csrf_field() . '<input type="hidden" name="action" value="import_report">';
    echo '<input type="file" name="report_file" accept=".json,application/json" required>';
    echo '<button class="button button-secondary" type="submit">Import report JSON</button></form></section>';

    echo '<section class="panel"><div class="panel-heading"><div><h2>Correction audit</h2>';
    echo '<p>Record a proposed change and its reason. Approval records a decision only; no source annotation is modified.</p></div></div>';
    echo '<p><a class="button button-secondary" href="index.php?page=export-corrections">Export approved proposals (JSON)</a></p>';
    echo '<div class="notice notice-warning">Copy the exact original object and enter the proposed object as JSON. Both versions and the acting admin are retained in the audit history.</div>';
    echo '<form method="post" action="index.php?page=qa" class="task-create-form">';
    echo roadqa_csrf_field() . '<input type="hidden" name="action" value="propose_correction">';
    echo '<label class="field"><span>Original JSON object</span><textarea name="original_json" rows="8" maxlength="1000000" required spellcheck="false" placeholder=\'{"field":"current value"}\'></textarea></label>';
    echo '<label class="field"><span>Proposed JSON object</span><textarea name="proposed_json" rows="8" maxlength="1000000" required spellcheck="false" placeholder=\'{"field":"proposed value"}\'></textarea></label>';
    echo '<label class="field"><span>Related work item ID <small>(optional)</small></span><input name="work_item_id" type="number" min="1"></label>';
    echo '<label class="field"><span>Related QA report ID <small>(optional)</small></span><input name="qa_report_id" type="number" min="1"></label>';
    echo '<label class="field field-wide"><span>Reason for correction</span><textarea name="reason" rows="3" maxlength="5000" required></textarea></label>';
    echo '<div class="field-wide"><button class="button button-primary" type="submit">Save audit-only proposal</button></div></form>';
    $correctionQuery = $db->query(
        'SELECT id, work_item_id, qa_report_id, original_json, proposed_json, reason, status,
                created_by_label, reviewed_by_label, decision_feedback, created_at, reviewed_at
         FROM correction_proposals ORDER BY id DESC LIMIT 50'
    );
    $proposals = $correctionQuery->fetchAll();
    if (!$proposals) {
        echo '<div class="empty-inline">No correction proposals have been recorded.</div>';
    } else {
        echo '<div class="report-list">';
        foreach ($proposals as $proposal) {
            $proposalId = (int)$proposal['id'];
            $status = (string)$proposal['status'];
            echo '<details class="revision-card"><summary><b>Proposal #' . $proposalId . '</b> · ';
            echo roadqa_h(ucfirst($status)) . '</summary><p>' . roadqa_h($proposal['reason']) . '</p>';
            echo '<p class="muted">Created ' . roadqa_h($proposal['created_at']) . ' · Proposed by ';
            echo roadqa_h($proposal['created_by_label']) . '</p>';
            if ($proposal['work_item_id'] !== null) {
                echo '<p><a class="text-link" href="index.php?page=task&id=' . (int)$proposal['work_item_id'] . '">Related work item #' . (int)$proposal['work_item_id'] . '</a></p>';
            }
            if ($proposal['qa_report_id'] !== null) {
                echo '<p><a class="text-link" href="index.php?page=report&id=' . (int)$proposal['qa_report_id'] . '">Related QA report #' . (int)$proposal['qa_report_id'] . '</a></p>';
            }
            if ($proposal['reviewed_by_label'] !== null) {
                echo '<p class="muted">Decision by ' . roadqa_h($proposal['reviewed_by_label']) . ' · ';
                echo roadqa_h((string)$proposal['reviewed_at']) . '</p>';
            }
            if ($proposal['decision_feedback'] !== '') {
                echo '<p>Decision note: ' . roadqa_h($proposal['decision_feedback']) . '</p>';
            }
            echo '<div class="task-create-form"><div><p class="detail-label">Original (unchanged)</p><pre class="json-view">';
            echo roadqa_h($proposal['original_json']);
            echo '</pre></div><div><p class="detail-label">Proposed</p><pre class="json-view">';
            echo roadqa_h($proposal['proposed_json']);
            echo '</pre></div></div>';
            if ($status === 'pending') {
                echo '<div class="button-row"><form method="post" action="index.php?page=qa">';
                echo roadqa_csrf_field() . '<input type="hidden" name="action" value="approve_correction">';
                echo '<input type="hidden" name="proposal_id" value="' . $proposalId . '">';
                echo '<button class="button button-secondary" type="submit">Approve (audit only)</button></form>';
                echo '<form method="post" action="index.php?page=qa" class="form-stack">';
                echo roadqa_csrf_field() . '<input type="hidden" name="action" value="reject_correction">';
                echo '<input type="hidden" name="proposal_id" value="' . $proposalId . '">';
                echo '<label class="field"><span>Rejection reason</span><input name="decision_feedback" maxlength="5000" required></label>';
                echo '<button class="button button-secondary" type="submit">Reject proposal</button></form></div>';
            }
            echo '</details>';
        }
        echo '</div>';
    }
    echo '</section>';

    $rows = $db->query(
        'SELECT id, verdict, source_type, source_label, created_at FROM qa_reports ORDER BY id DESC LIMIT 20'
    )->fetchAll();
    echo '<section class="panel"><div class="panel-heading"><div><h2>Recent reports</h2><p>QA results retained in the portal database.</p></div></div>';
    if (!$rows) {
        echo '<div class="empty-inline">No reports yet.</div>';
    } else {
        echo '<div class="report-list">';
        foreach ($rows as $row) {
            echo '<a href="index.php?page=report&id=' . (int)$row['id'] . '"><span>Report #' . (int)$row['id'] . '</span>';
            echo '<b>' . roadqa_h($row['verdict']) . '</b><small>' . roadqa_h($row['source_type'] . ' · ' . $row['source_label'] . ' · ' . $row['created_at']) . '</small></a>';
        }
        echo '</div>';
    }
    echo '</section>';
    echo '</div></details>';
}

function roadqa_render_report(PDO $db, int $id): void
{
    $report = roadqa_get_report($db, $id);
    if (!$report) {
        http_response_code(404);
        echo '<div class="alert alert-error">QA report not found.</div>';
        return;
    }
    $payload = $report['report'];
    $verdict = strtoupper((string)$report['verdict']) === 'FAILED' ? 'FAIL' : (string)$report['verdict'];
    echo '<div class="page-heading"><div><span class="eyebrow">SAVED QA REPORT · #' . (int)$report['id'] . '</span>';
    echo '<h1>' . roadqa_h($verdict) . '</h1>';
    echo '<p>Created by ' . roadqa_h($report['created_by_name']) . ' · ' . roadqa_h($report['created_at']) . ' · ';
    echo roadqa_h($report['source_type'] . ' · ' . $report['source_label']) . '</p></div>';
    echo '<div class="button-row"><a class="button button-secondary" href="index.php?page=export-report&id=' . (int)$report['id'] . '">Export JSON</a>';
    echo '<a class="button button-secondary" href="index.php?page=export-report&id=' . (int)$report['id'] . '&format=csv">Export CSV</a>';
    echo '<a class="button button-secondary" href="index.php?page=qa">Back to QA</a></div></div>';
    if ($report['source_type'] === 'imported_legacy') {
        echo '<div class="notice notice-warning"><b>Imported historical report.</b> This report is displayed as recorded and was not recalculated. Treat its schema and rule assumptions as unverified unless independently confirmed.</div>';
    }
    echo '<div class="metric-grid report-metrics"><article class="metric-card"><span class="metric-label">ANNOTATIONS</span><strong>' . (int)($payload['annotations_checked'] ?? 0) . '</strong></article>';
    $counts = $payload['counts_by_status'] ?? [];
    $reviewCount = (int)($counts['needs_review'] ?? 0) + (int)($counts['unverified'] ?? 0);
    echo '<article class="metric-card"><span class="metric-label">FAILED</span><strong>' . (int)($counts['failed'] ?? 0) . '</strong></article>';
    echo '<article class="metric-card"><span class="metric-label">NEEDS REVIEW</span><strong>' . $reviewCount . '</strong></article>';
    echo '<article class="metric-card"><span class="metric-label">NOT IMPLEMENTED</span><strong>' . count($payload['checks_not_implemented'] ?? []) . '</strong></article></div>';
    if (!empty($payload['checks_not_implemented'])) {
        echo '<section class="panel"><div class="panel-heading"><div><h2>Incomplete checks</h2><p>These modules were not performed; the report is not a full pass.</p></div></div><ul class="incomplete-list">';
        foreach ($payload['checks_not_implemented'] as $module) {
            echo '<li>' . roadqa_h((string)$module) . '</li>';
        }
        echo '</ul></section>';
    }
    if (!empty($payload['dataset_review'])) {
        $datasetReview = $payload['dataset_review'];
        echo '<section class="panel"><div class="panel-heading"><div><h2>Automatic Segments.ai outcomes</h2>';
        echo '<p>' . (int)($datasetReview['sample_count'] ?? 0) . ' samples reviewed · Batch ' . (int)($payload['batch'] ?? 0) . '</p></div></div>';
        echo '<div class="metric-grid report-metrics">';
        foreach (($datasetReview['verdict_counts'] ?? []) as $label => $count) {
            echo '<article class="metric-card"><span class="metric-label">' . roadqa_h((string)$label) . '</span><strong>' . (int)$count . '</strong></article>';
        }
        echo '</div><div class="report-list">';
        foreach (($datasetReview['reports'] ?? []) as $sampleReport) {
            $sample = $sampleReport['sample'] ?? [];
            echo '<a href="https://segments.ai/' . roadqa_h((string)$datasetReview['dataset']) . '/samples/' . roadqa_h((string)$sample['uuid']) . '" target="_blank" rel="noopener noreferrer">';
            echo '<span>' . roadqa_h((string)($sample['name'] ?: $sample['uuid'])) . '</span>';
            echo '<b>' . roadqa_h((string)$sampleReport['verdict']) . '</b>';
            echo '<small>' . (int)$sampleReport['annotations_checked'] . ' annotations · ' . count($sampleReport['findings'] ?? []) . ' findings</small></a>';
        }
        echo '</div></section>';
    }
    echo '<section class="panel"><div class="panel-heading"><div><h2>Findings</h2><p>' . count($payload['findings'] ?? []) . ' results · Schema: ' . roadqa_h((string)($payload['dataset_schema_status'] ?? 'not recorded')) . '</p></div></div>';
    $findings = $payload['findings'] ?? [];
    if (!$findings) {
        echo '<div class="empty-inline">No findings were returned. Incomplete checks are listed above.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>Status</th><th>Rule</th><th>Annotation</th><th>Category</th><th>Finding</th></tr></thead><tbody>';
        foreach ($findings as $finding) {
            $status = (string)($finding['status'] ?? '');
            echo '<tr><td><span class="status status-' . roadqa_h($status) . '">' . roadqa_h(strtoupper(str_replace('_', ' ', $status))) . '</span></td>';
            echo '<td>' . roadqa_h((string)($finding['rule_id'] ?? '')) . '</td>';
            echo '<td>' . roadqa_h((string)($finding['annotation_id'] ?? '')) . '</td>';
            echo '<td>' . roadqa_h((string)($finding['category'] ?? '')) . '</td>';
            echo '<td>' . roadqa_h((string)($finding['message'] ?? '')) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
}

function roadqa_render_change_password(): void
{
    echo '<div class="page-heading"><div><span class="eyebrow">ACCOUNT SECURITY</span><h1>Change your password</h1>';
    echo '<p>Choose a new password before continuing to the workspace.</p></div></div>';
    echo '<section class="panel narrow-panel"><form method="post" action="index.php?page=change-password" class="form-stack">';
    echo roadqa_csrf_field() . '<input type="hidden" name="action" value="change_password">';
    echo roadqa_form_field('Current password', 'current_password', 'password', '', 'Temporary or current password', 'required autocomplete="current-password"');
    echo roadqa_form_field('New password', 'password', 'password', '', 'At least 6 characters', 'required minlength="6" autocomplete="new-password"');
    echo roadqa_form_field('Confirm new password', 'password_confirmation', 'password', '', 'Repeat new password', 'required minlength="6" autocomplete="new-password"');
    echo '<button class="button button-primary" type="submit">Update password</button></form></section>';
}

function roadqa_setting_row(string $name, string $scope, string $status, string $purpose): void
{
    echo '<tr><td><code>' . roadqa_h($name) . '</code></td>';
    echo '<td>' . roadqa_h($scope) . '</td>';
    echo '<td><span class="setting-state ' . (str_starts_with($status, 'Ready') ? 'ready' : (str_starts_with($status, 'Optional') ? 'optional' : 'missing')) . '">'
        . roadqa_h($status) . '</span></td><td>' . roadqa_h($purpose) . '</td></tr>';
}

function roadqa_setting_summary(string $label, string $status, string $description, bool $ready): void
{
    echo '<article class="settings-summary-card"><div class="settings-summary-heading"><span class="settings-summary-dot '
        . ($ready ? 'is-ready' : 'is-attention') . '"></span><span>' . roadqa_h($status) . '</span></div>';
    echo '<h3>' . roadqa_h($label) . '</h3><p>' . roadqa_h($description) . '</p></article>';
}

function roadqa_render_settings(PDO $db): void
{
    $defaults = roadqa_site_setting_defaults();
    $batchPrefix = roadqa_site_setting($db, 'batch_prefix', $defaults['batch_prefix']);
    $internalReviewLabel = roadqa_site_setting($db, 'internal_review_label', $defaults['internal_review_label']);
    $clientReviewLabel = roadqa_site_setting($db, 'client_review_label', $defaults['client_review_label']);
    $driver = strtolower(trim(roadqa_env('ROADQA_DB_DRIVER', 'sqlite') ?? 'sqlite'));
    $databaseExtension = $driver === 'mysql' ? 'pdo_mysql' : 'pdo_sqlite';
    $databaseReady = in_array($driver, ['mysql', 'sqlite'], true) && extension_loaded($databaseExtension);
    if ($driver === 'mysql') {
        foreach (['ROADQA_DB_HOST', 'ROADQA_DB_NAME', 'ROADQA_DB_USER', 'ROADQA_DB_PASSWORD'] as $setting) {
            $databaseReady = $databaseReady && roadqa_env($setting, '') !== '';
        }
    }
    $appSecretReady = strlen(roadqa_env('ROADQA_APP_SECRET', '') ?? '') >= 32;
    $engineUrlReady = false;
    try {
        roadqa_engine_base();
        $engineUrlReady = true;
    } catch (RuntimeException) {
        $engineUrlReady = false;
    }
    $engineTokenReady = preg_match('/\A[A-Za-z0-9._~-]{32,}\z/', roadqa_env('ROADQA_ENGINE_TOKEN', '') ?? '') === 1;
    $mailReady = roadqa_setup_mail_problems() === [];
    $backend = null;
    $backendError = null;
    if ($engineUrlReady && $engineTokenReady) {
        try {
            $backend = roadqa_engine_json_request('GET', '/api/config/status');
        } catch (RuntimeException $error) {
            $backendError = $error->getMessage();
        }
    }

    $segmentsReady = $backend !== null && !empty($backend['segments_api_key_configured']);
    $mlReady = $backend !== null && !empty($backend['ml_dependencies_available']);
    $portalReady = $databaseReady && $appSecretReady;
    $backendReady = $backend !== null;

    echo '<div class="page-heading"><div><span class="eyebrow">SITE PREFERENCES</span><h1>Settings</h1>';
    echo '<p>Personalize your workspace and check the services that keep RoadQA running.</p></div></div>';

    echo '<section class="panel settings-appearance"><div class="panel-heading"><div><h2>Appearance</h2>';
    echo '<p>Choose the display that feels comfortable. Your preference is saved in this browser.</p></div></div>';
    echo '<div class="appearance-control"><div><strong>Workspace theme</strong><span>Set the appearance for this browser. Your choice follows you across RoadQA.</span></div>';
    echo '<button id="theme-toggle" class="theme-switch" type="button" role="switch" aria-checked="false" aria-label="Dark mode">';
    echo '<span class="theme-switch-label">Light mode</span><span class="theme-switch-track" aria-hidden="true"><span></span></span></button></div></section>';

    echo '<section class="panel settings-workflow"><div class="panel-heading"><div><h2>Task workflow defaults</h2>';
    echo '<p>Set the usual task checklist, batch prefix, and review-stage names for your team.</p></div></div>';
    echo '<form method="post" action="index.php?page=settings" class="settings-form">';
    echo roadqa_csrf_field() . '<input type="hidden" name="action" value="save_site_settings">';
    echo '<div class="settings-form-grid">';
    echo roadqa_form_field('Batch prefix', 'batch_prefix', 'text', $batchPrefix, 'BN', 'required maxlength="8" pattern="[A-Za-z][A-Za-z0-9]{0,7}"');
    echo roadqa_form_field('Internal review label', 'internal_review_label', 'text', $internalReviewLabel, 'Execo', 'required maxlength="40"');
    echo roadqa_form_field('Client review label', 'client_review_label', 'text', $clientReviewLabel, 'Rivian', 'required maxlength="40"');
    echo '</div><fieldset class="settings-checklist"><legend>Default required checklist</legend><div class="settings-checklist-options">';
    foreach ([
        'task_default_labeling' => ['Labeling', 'Include labeling in new task checklists.'],
        'task_default_attributes' => ['Attributes', 'Include object attributes in new task checklists.'],
        'task_default_linking' => ['Linking', 'Include object linking in new task checklists.'],
    ] as $key => [$label, $description]) {
        $checked = roadqa_site_setting($db, $key, $defaults[$key]) === '1' ? ' checked' : '';
        echo '<label class="settings-check"><input type="checkbox" name="' . roadqa_h($key) . '" value="1"' . $checked . '>';
        echo '<span><strong>' . roadqa_h($label) . '</strong><small>' . roadqa_h($description) . '</small></span></label>';
    }
    echo '</div></fieldset><button class="button button-primary" type="submit">Save workflow settings</button></form></section>';

    echo '<section class="settings-summary" aria-label="Service status">';
    roadqa_setting_summary('Portal and database', $portalReady ? 'Ready' : 'Needs attention', 'Sign-in, storage, and application security.', $portalReady);
    roadqa_setting_summary('QA engine', $backendReady ? 'Connected' : 'Not connected', 'Automated annotation checks and review services.', $backendReady);
    roadqa_setting_summary('Segments.ai', $segmentsReady ? 'Connected' : ($backendReady ? 'Not configured' : 'Status unavailable'), 'Dataset and sample access for your team.', $segmentsReady);
    roadqa_setting_summary('ML assistance', $mlReady ? 'Available' : ($backendReady ? 'Needs setup' : 'Status unavailable'), 'Advisory predictions based on reviewed examples.', $mlReady);
    roadqa_setting_summary('Email recovery', $mailReady ? 'Ready' : 'Optional', 'Password recovery emails; SMTP is optional.', $mailReady);
    echo '</section>';

    echo '<details class="panel settings-details"><summary><span><strong>Advanced configuration</strong>';
    echo '<small>Review server-managed settings and integration readiness.</small></span><span class="settings-details-action">View details</span></summary>';
    echo '<div class="notice notice-warning"><b>Security note</b> Secrets are never shown or edited here. Configure them in private server settings, not in this browser.</div>';
    echo '<section class="settings-detail-group"><div class="panel-heading"><div><h2>Portal and storage</h2><p>PHP runtime configuration. Values are intentionally hidden.</p></div></div>';
    echo '<div class="table-wrap"><table><thead><tr><th>Setting</th><th>Configured in</th><th>Status</th><th>Purpose</th></tr></thead><tbody>';
    roadqa_setting_row('ROADQA_DB_DRIVER', 'PHP app config', in_array($driver, ['mysql', 'sqlite'], true) ? 'Ready · ' . $driver : 'Not configured', 'Select SQLite for local use or MySQL for hosted deployments.');
    roadqa_setting_row($databaseExtension, 'PHP extensions', $databaseReady ? 'Ready' : 'Not configured', 'Database driver extension and connection details.');
    if ($driver === 'mysql') {
        $mysqlReady = true;
        foreach (['ROADQA_DB_HOST', 'ROADQA_DB_NAME', 'ROADQA_DB_USER', 'ROADQA_DB_PASSWORD'] as $setting) {
            $mysqlReady = $mysqlReady && (roadqa_env($setting, '') ?? '') !== '';
        }
        $mysqlPort = filter_var(roadqa_env('ROADQA_DB_PORT', '3306'), FILTER_VALIDATE_INT);
        $mysqlReady = $mysqlReady && $mysqlPort !== false && $mysqlPort >= 1 && $mysqlPort <= 65535;
        roadqa_setting_row('ROADQA_DB_HOST / NAME / USER / PASSWORD', 'PHP app config', $mysqlReady ? 'Ready' : 'Not configured', 'Required MySQL connection values. Password is hidden.');
        roadqa_setting_row('ROADQA_DB_PORT', 'PHP app config', $mysqlPort !== false && $mysqlPort >= 1 && $mysqlPort <= 65535 ? 'Ready' : 'Not configured', 'MySQL port; defaults to 3306.');
    }
    roadqa_setting_row('ROADQA_APP_SECRET', 'PHP app config', $appSecretReady ? 'Ready' : 'Not configured', 'Random secret of at least 32 characters for sessions and security tokens.');
    roadqa_setting_row('ROADQA_STORAGE_DIR', 'PHP app config', (roadqa_env('ROADQA_STORAGE_DIR', '') ?? '') !== '' ? 'Ready' : 'Optional · default path', 'Private directory for SQLite files; keep it outside the public web root.');
    roadqa_setting_row('ROADQA_PORTAL_DB', 'PHP app config', (roadqa_env('ROADQA_PORTAL_DB', '') ?? '') !== '' ? 'Ready' : 'Optional · derived path', 'Explicit SQLite database file path; overrides the default file inside ROADQA_STORAGE_DIR.');
    roadqa_setting_row('ROADQA_PUBLIC_URL', 'PHP app config', (roadqa_env('ROADQA_PUBLIC_URL', '') ?? '') !== '' ? 'Ready' : 'Optional · not set', 'Public HTTPS URL used to construct password recovery links.');
    roadqa_setting_row('ROADQA_FORCE_HTTPS', 'Web server / PHP env', roadqa_env('ROADQA_FORCE_HTTPS', '') === '1' ? 'Ready' : 'Recommended · not enabled', 'Force secure cookies and HTTPS behavior when TLS terminates upstream.');
    roadqa_setting_row('ROADQA_ADMIN_EMAIL', 'PHP app config', (roadqa_env('ROADQA_ADMIN_EMAIL', '') ?? '') !== '' ? 'Ready' : 'Optional · not set', 'Optional preconfigured administrator contact/default address.');
    echo '</tbody></table></div></section>';

    echo '<section class="settings-detail-group"><div class="panel-heading"><div><h2>QA engine and integrations</h2><p>Status comes from the authenticated backend; secret values are never returned.</p></div></div>';
    echo '<div class="table-wrap"><table><thead><tr><th>Setting</th><th>Configured in</th><th>Status</th><th>Purpose</th></tr></thead><tbody>';
    roadqa_setting_row('ROADQA_ENGINE_URL', 'PHP app config', $engineUrlReady ? 'Ready' : 'Not configured', 'Private FastAPI endpoint. Use HTTPS except for localhost development.');
    roadqa_setting_row('ROADQA_ENGINE_TOKEN', 'PHP + Python env', $engineTokenReady ? 'Ready' : 'Not configured', 'Matching random bearer token, at least 32 URL-safe characters.');
    roadqa_setting_row('ROADQA_DB_PATH', 'Python service env', 'Optional · default path', 'Private backend inspection database location when using backend inspection storage.');
    roadqa_setting_row('ROADQA_ML_MODEL', 'Python service env', (roadqa_env('ROADQA_ML_MODEL', '') ?? '') !== '' ? 'Ready' : 'Optional · default path', 'Private model artifact path. Training data is reviewed and predictions remain advisory.');
    roadqa_setting_row('Backend connectivity', 'Python service', $backend ? 'Ready' : 'Not connected', $backend ? 'Authenticated engine configuration check succeeded.' : ($backendError ?: 'Configure URL and matching token, then start the backend.'));
    roadqa_setting_row('SEGMENTS_API_KEY', 'Python service env', $backend === null ? 'Unknown · backend unavailable' : (!empty($backend['segments_api_key_configured']) ? 'Ready' : 'Not configured'), 'Segments.ai API key. Keep it only in the private Python service environment.');
    roadqa_setting_row('ML model dependencies', 'Python environment', $backend === null ? 'Unknown · backend unavailable' : (!empty($backend['ml_dependencies_available']) ? 'Ready' : 'Not installed'), 'Joblib runtime needed to train and load the advisory model.');
    roadqa_setting_row('Trained model artifact', 'Python service', $backend === null ? 'Unknown · backend unavailable' : (!empty($backend['ml_model_trained']) ? 'Ready · trained model found' : 'Optional · not trained'), 'Train with human-reviewed examples in QA validation; output is advisory.');
    roadqa_setting_row('PHP cURL', 'PHP extensions', extension_loaded('curl') ? 'Ready' : 'Optional · not installed', 'Needed only for label-file upload validation; other engine calls use PHP streams.');
    echo '</tbody></table></div></section>';

    echo '<section class="settings-detail-group"><div class="panel-heading"><div><h2>Email and account recovery</h2><p>SMTP is optional; configure it to enable password reset emails.</p></div></div>';
    echo '<div class="table-wrap"><table><thead><tr><th>Setting</th><th>Configured in</th><th>Status</th><th>Purpose</th></tr></thead><tbody>';
    roadqa_setting_row('ROADQA_MAIL_HOST / PORT', 'PHP app config', (roadqa_env('ROADQA_MAIL_HOST', '') ?? '') !== '' && filter_var(roadqa_env('ROADQA_MAIL_PORT', '587'), FILTER_VALIDATE_INT) !== false ? 'Ready' : 'Optional · incomplete', 'SMTP server and port (Gmail typically uses smtp.gmail.com:587).');
    roadqa_setting_row('ROADQA_MAIL_USERNAME / PASSWORD', 'PHP app config', (roadqa_env('ROADQA_MAIL_USERNAME', '') ?? '') !== '' && (roadqa_env('ROADQA_MAIL_PASSWORD', '') ?? '') !== '' ? 'Ready' : 'Optional · incomplete', 'SMTP sender account and app password; never use the account login password.');
    roadqa_setting_row('Composer mail dependency', 'frontend/app/vendor', is_file(__DIR__ . '/vendor/autoload.php') ? 'Ready' : 'Optional · not installed', 'Required for SMTP password recovery.');
    roadqa_setting_row('SMTP overall readiness', 'PHP app config', $mailReady ? 'Ready' : 'Optional · incomplete', 'All SMTP fields and mail dependency are available.');
    echo '</tbody></table></div></section>';
    echo '<div class="settings-guidance"><span>Server-managed values stay private</span>';
    echo '<p>Ask your administrator to update server configuration. Read the <a class="text-link" href="index.php?page=how-to-use">system guide</a> for setup and workflow help.</p></div>';
    echo '</details>';
}

function roadqa_render_information_page(string $page): void
{
    $pages = [
        'terms' => ['Terms and conditions', 'TERMS OF USE'],
        'privacy' => ['Privacy policy', 'DATA AND PRIVACY'],
        'how-to-use' => ['How to use RoadQA', 'QUICK START GUIDE'],
    ];
    [$title, $eyebrow] = $pages[$page];
    echo '<div class="page-heading"><div><span class="eyebrow">' . roadqa_h($eyebrow) . '</span>';
    echo '<h1>' . roadqa_h($title) . '</h1></div></div>';
    if ($page === 'terms') {
        echo '<section class="panel legal-content"><div class="notice notice-warning"><b>Review notice</b> This is a practical product-use draft, not legal advice. The organization operating RoadQA should review and customize it before production use.</div>';
        echo '<h2>1. Authorized use</h2><p>Use RoadQA only with an authorized team account and for annotation quality assurance, assignment, review, and related work approved by your organization. Do not upload information you are not authorized to process.</p>';
        echo '<h2>2. Accounts and responsibilities</h2><p>Keep credentials confidential, use your own account, and promptly report suspected unauthorized access. Administrators are responsible for assigning appropriate roles and disabling accounts that no longer need access.</p>';
        echo '<h2>3. Annotation and review outcomes</h2><p>RoadQA findings and machine-learning suggestions support human review; they are not a guarantee of annotation correctness. Reviewers remain responsible for decisions and should follow the current project instructions.</p>';
        echo '<h2>4. External services and source data</h2><p>When configured, RoadQA communicates with Segments.ai through its API using organization-provided credentials. RoadQA does not silently alter source annotations. Follow your organization’s data permissions and the terms that apply to connected services.</p>';
        echo '<h2>5. Records and availability</h2><p>Assignments, submitted revisions, review decisions, audit events, and saved QA reports may be retained in the configured database. Availability, backup, retention, and deletion are controlled by the operating organization.</p>';
        echo '<h2>6. Acceptable use and changes</h2><p>Do not attempt to bypass access controls, interfere with service operation, or use RoadQA unlawfully. The organization may update these terms and restrict access as needed.</p>';
        echo '<h2>7. Contact</h2><p>For access, data, or policy questions, contact your RoadQA administrator.</p></section>';
    } elseif ($page === 'privacy') {
        echo '<section class="panel legal-content"><div class="notice notice-warning"><b>Review notice</b> This policy describes current RoadQA behavior as configured. The operating organization should confirm retention periods, lawful basis, jurisdictional requirements, and contact details before production use.</div>';
        echo '<h2>Information handled</h2><p>RoadQA stores account names, email addresses, roles, password hashes, work assignments, submitted annotation revisions, reviewer feedback, audit history, and saved validation reports. Authentication secrets are not displayed in the portal.</p>';
        echo '<h2>Connected data</h2><p>If Segments.ai is configured, dataset/sample labels and schemas may be retrieved for validation. Uploaded labels are processed by the backend and PHP upload temporary files are not intentionally saved as source files; resulting reports and task data may be retained in the RoadQA database.</p>';
        echo '<h2>Purpose and access</h2><p>Information is used to provide sign-in, assign and review annotation work, run quality checks, preserve accountability, and troubleshoot the service. Access is role-based; administrators and managers can access team and QA functions.</p>';
        echo '<h2>Service providers and storage</h2><p>Data is stored in the database and file locations configured by the operator. Segments.ai receives API requests when that integration is used. Hosting, email, and other providers may process data as part of operating the service.</p>';
        echo '<h2>Security and retention</h2><p>The application uses password hashing, access checks, CSRF defenses, and audit records. No system can guarantee perfect security. The operator controls retention, backups, deletion requests, and incident response.</p>';
        echo '<h2>Your questions</h2><p>Contact your organization’s RoadQA administrator to ask about access, correction, export, or deletion of personal data. This deployment does not provide a self-service data request workflow.</p></section>';
    } else {
        echo '<section class="panel legal-content"><h2>For administrators and managers</h2><ol>';
        echo '<li>Open <b>Team</b> to create team accounts and assign appropriate roles.</li>';
        echo '<li>In <b>QA validation</b>, list samples, choose <b>Use for task</b>, select a tasker, batch, and instruction version, then run the automatic review and assignment. Advanced tools are available below the guided workflow.</li>';
        echo '<li>For direct Segments.ai use, configure the API key in the private Python service environment; never put it in browser code.</li>';
        echo '<li>Open <b>Settings</b> to check database, engine, integration, ML, and email readiness. Configure secrets on the server and restart the service.</li>';
        echo '</ol><h2>For taskers</h2><ol><li>Open <b>Work queue</b> and select an assignment addressed to you.</li>';
        echo '<li>Read the assignment instructions, batch, and current annotation manual carefully.</li>';
        echo '<li>Submit the annotation JSON. Each submission is stored as a revision and attributed to your account.</li>';
        echo '<li>Review feedback and any QA report. If changes are requested, update the submission and send it back for review.</li></ol>';
        echo '<h2>For reviewers</h2><ol><li>Open each work item and verify its assigned tasker, latest submitter, and review history.</li>';
        echo '<li>Run QA checks or inspect the linked automatic Segments.ai report. Deterministic findings are not a substitute for expert judgment.</li>';
        echo '<li>Record a clear decision and actionable feedback. Corrections can be returned to the original tasker or reassigned.</li>';
        echo '<li>Use model predictions as review suggestions only; with a small training set they are not validated acceptance decisions.</li></ol>';
        echo '<p><a class="text-link" href="index.php?page=settings">Open system settings →</a></p></section>';
    }
}

function roadqa_render_page(PDO $db, string $page, ?array $user, ?array $flash, ?string $error): void
{
    if (!$user) {
        if (in_array($page, ['terms', 'privacy', 'how-to-use'], true)) {
            roadqa_page_start(
                ['terms' => 'Terms and conditions', 'privacy' => 'Privacy policy', 'how-to-use' => 'How to use RoadQA'][$page],
                '',
                null
            );
            roadqa_render_information_page($page);
            roadqa_page_end();
            return;
        }
        roadqa_render_auth(
            $db,
            in_array($page, ['setup', 'forgot-password', 'reset-password'], true) ? $page : 'login',
            $flash,
            $error
        );
        return;
    }
    $titles = [
        'dashboard' => 'Overview',
        'tasks' => 'Work queue',
        'task' => 'Work item',
        'team' => 'Team',
        'qa' => 'QA validation',
        'report' => 'Saved report',
        'change-password' => 'Change password',
        'settings' => 'System settings',
        'terms' => 'Terms and conditions',
        'privacy' => 'Privacy policy',
        'how-to-use' => 'How to use RoadQA',
    ];
    roadqa_page_start($titles[$page] ?? 'Overview', $page, $user);
    roadqa_render_flash($flash, $error);
    if ($page === 'change-password') {
        roadqa_render_change_password();
    } elseif ($user['must_change_password']) {
        echo '<div class="alert alert-info">Change your temporary password to continue.</div>';
        roadqa_render_change_password();
    } elseif ($page === 'dashboard') {
        roadqa_render_dashboard($db, $user);
    } elseif ($page === 'tasks') {
        roadqa_render_tasks($db, $user);
    } elseif ($page === 'task') {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            http_response_code(404);
            echo '<div class="alert alert-error">Work item not found.</div>';
        } else {
            roadqa_render_task($db, $user, $id);
        }
    } elseif ($page === 'team' && in_array($user['role'], ['admin', 'manager'], true)) {
        roadqa_render_team($db, $user);
    } elseif ($page === 'qa' && in_array($user['role'], ['admin', 'manager'], true)) {
        roadqa_render_qa($db);
    } elseif ($page === 'report' && in_array($user['role'], ['admin', 'manager'], true)) {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            http_response_code(404);
            echo '<div class="alert alert-error">QA report not found.</div>';
        } else {
            roadqa_render_report($db, $id);
        }
    } elseif ($page === 'settings' && in_array($user['role'], ['admin', 'manager'], true)) {
        roadqa_render_settings($db);
    } elseif (in_array($page, ['terms', 'privacy', 'how-to-use'], true)) {
        roadqa_render_information_page($page);
    } elseif ($page === 'team' || $page === 'qa' || $page === 'report' || $page === 'settings') {
        http_response_code(403);
        echo '<div class="alert alert-error">Administrator access is required.</div>';
    } else {
        roadqa_render_dashboard($db, $user);
    }
    roadqa_page_end();
}
