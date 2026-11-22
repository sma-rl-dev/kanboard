<?php

/**
 * Kanboard deterministic fixture for the tester-env CLI (seed + verify).
 *
 * The CLI pipes this file into the running app container:
 *   docker compose exec -T -e KANBOARD_SEED_MODE=seed app php < tester-env-seed.php
 *
 * Every write goes through the app's own /jsonrpc.php API (Basic auth
 * jsonrpc:<api_token>), so the fixture exercises the real project/user/task/
 * subtask/comment/file procedures instead of touching the database directly.
 * A final PDO pass pins the columns the app stamps with time() (task, comment and
 * activity dates, project last_modified), the tokens a fresh install generates,
 * the attachment object path and the session rows each API call creates, so
 * reset -> deploy -> seed always yields the same state.
 */

declare(strict_types=1);

const RPC_URL   = 'http://127.0.0.1/jsonrpc.php';
const DB_PATH   = '/var/www/app/data/db.sqlite';
const FILES_DIR = '/var/www/app/data/files';

// Fixed epochs (UTC). Task id N is created at TASK_BASE + (N-1)*12h, comment id N
// at COMMENT_BASE + (N-1)*12h, activity id N at ACTIVITY_BASE + (N-1)*30min.
const TASK_BASE     = 1792486800; // 2026-10-20 09:00
const COMMENT_BASE  = 1794819600; // 2026-11-16 09:00
const ACTIVITY_BASE = 1793606400; // 2026-11-02 08:00

// bcrypt hashes of 'admin' and 'kanboard', pinned so resets create identical rows.
const ADMIN_HASH = '$2y$12$dxOabTf7YkUmskOwm0JbdO4241N6ECE6G/tUdGMDlRpXX35KzpCja';
const USER_HASH  = '$2y$12$fNWazq3Q7a3ZslMEYoTQhu0PKfu1kyDnvEqjVNGBVRiUZKbSW366G';

$rpcId = 0;
$apiToken = '';

function fail(string $message): void
{
    fwrite(STDERR, '==> seed error: '.$message.PHP_EOL);
    exit(1);
}

function rpc(string $method, array $params = [])
{
    global $apiToken, $rpcId;

    $payload = json_encode([
        'jsonrpc' => '2.0',
        'method' => $method,
        'params' => $params,
        'id' => ++$rpcId,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\n"
            .'Authorization: Basic '.base64_encode('jsonrpc:'.$apiToken)."\r\n",
        'content' => $payload,
        'timeout' => 60,
        'ignore_errors' => true,
    ]]);

    $raw = @file_get_contents(RPC_URL, false, $context);

    if ($raw === false || $raw === '') {
        fail($method.': no response from '.RPC_URL);
    }

    $response = json_decode($raw, true);

    if (! is_array($response)) {
        fail($method.': invalid JSON response: '.$raw);
    }

    if (isset($response['error'])) {
        fail($method.': '.json_encode($response['error']));
    }

    return $response['result'] ?? null;
}

function db(): PDO
{
    $pdo = new PDO('sqlite:'.DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    return $pdo;
}

/**
 * Task rows in creation order (task ids 1..22):
 * project, column, title, owner, category, priority, color, due date ('' = none),
 * score, swimlane ('' = default), tags, description, closed.
 */
function taskRows(): array
{
    return [
        ['MAL', 'Backlog', 'Offline sync conflict resolution', 'marcus', 'Feature', 2, 'yellow', '2027-01-15', 8, 'Customer-facing', ['ios', 'android'], 'Decide merge rules when the same task is edited offline on two devices.', false],
        ['MAL', 'Backlog', 'Crash on Android 14 cold start', 'marcus', 'Bug', 3, 'red', '2026-11-12', 3, '', ['android', 'regression'], 'App closes right after the splash screen on Pixel 8.', false],
        ['MAL', 'Backlog', 'Empty state illustrations', 'olivia', 'Feature', 0, 'purple', '', 2, 'Customer-facing', [], 'Placeholder art for the empty task list and empty project views.', false],
        ['MAL', 'Ready', 'Push notification opt-in prompt', 'olivia', 'Feature', 1, 'blue', '2026-12-04', 3, 'Customer-facing', [], 'Ask for notification permission after the first completed task.', false],
        ['MAL', 'Ready', 'Biometric login toggle', 'marcus', 'Feature', 2, 'blue', '2026-12-11', 5, '', ['ios'], 'Allow Face ID and fingerprint sign-in from account settings.', false],
        ['MAL', 'Ready', 'Fix deep link routing on iOS', 'marcus', 'Bug', 3, 'red', '2026-11-15', 3, '', ['regression', 'ios'], 'Project links open Safari instead of the app on iOS 18.2.', false],
        ['MAL', 'Work in progress', 'Redesign onboarding flow', 'olivia', 'Feature', 2, 'yellow', '2026-12-18', 13, 'Customer-facing', [], 'Three-step onboarding with an offline-ready progress indicator.', false],
        ['MAL', 'Work in progress', 'Migrate image uploader to new API', 'marcus', 'Tech debt', 1, 'grey', '2027-01-08', 8, '', [], 'Replace the deprecated upload endpoint and drop legacy retries.', false],
        ['MAL', 'Work in progress', 'Accessibility audit fixes', 'olivia', 'Tech debt', 1, 'orange', '2026-12-22', 5, '', [], 'Fix contrast and focus order issues reported in the November audit.', false],
        ['MAL', 'Done', 'Set up nightly build pipeline', 'marcus', 'Tech debt', 0, 'green', '2026-11-06', 2, '', [], 'Run unit tests and produce signed builds every night.', false],
        ['MAL', 'Done', 'Release notes template', 'olivia', 'Feature', 0, 'green', '2026-11-08', 1, 'Customer-facing', [], 'Reusable template for App Store and Play Store release notes.', false],
        ['MAL', 'Done', 'Home screen performance profile', 'marcus', 'Tech debt', 1, 'green', '2026-11-18', 5, '', [], 'Profile frame times on the home screen and record the baseline.', false],
        ['MAL', 'Done', 'Upgrade crash reporting SDK', 'marcus', 'Tech debt', 0, 'grey', '2026-11-14', 3, '', [], 'Upgrade to the 6.x SDK and remove the legacy bridge.', true],
        ['MAL', 'Done', 'Fix typo in welcome email', 'olivia', 'Bug', 0, 'grey', '2026-11-09', 1, '', [], 'Correct the misspelled product name in the welcome email.', true],
        ['PLT', 'Backlog', 'Inventory billing service dependencies', 'priya', 'Discovery', 1, 'yellow', '2026-12-02', 5, 'Data services', [], 'List every consumer of the legacy billing service and its owner.', false],
        ['PLT', 'Backlog', 'Define cutover rollback plan', 'olivia', 'Discovery', 2, 'orange', '2026-12-16', 8, '', [], 'Document the rollback steps and the decision owner for cutover.', false],
        ['PLT', 'Backlog', 'Audit scheduled job inventory', 'marcus', 'Discovery', 0, 'grey', '', 2, '', [], 'Find cron jobs that still write to the legacy schema.', false],
        ['PLT', 'Ready', 'Provision staging Postgres cluster', 'marcus', 'Implementation', 2, 'green', '2026-12-05', 5, 'Data services', ['postgres'], 'Create the staging cluster with the production snapshot policy.', false],
        ['PLT', 'Ready', 'Write migration runbook', 'priya', 'Documentation', 1, 'purple', '2026-12-19', 3, '', [], 'Step-by-step runbook for the weekend migration window.', false],
        ['PLT', 'Work in progress', 'Dual-write invoices to new schema', 'marcus', 'Implementation', 3, 'red', '2027-01-09', 13, 'Data services', ['postgres', 'billing'], 'Write invoices to both schemas and compare totals nightly.', false],
        ['PLT', 'Work in progress', 'Backfill customer usage records', 'priya', 'Implementation', 2, 'blue', '2027-01-16', 8, '', ['postgres'], 'Backfill 18 months of usage records into the new tables.', false],
        ['PLT', 'Done', 'Freeze legacy billing endpoints', 'marcus', 'Implementation', 0, 'green', '2026-11-20', 2, '', ['billing'], 'Return 410 for the retired billing endpoints and update clients.', false],
    ];
}

function seed(): void
{
    global $apiToken;

    $pdo = db();
    $apiToken = (string) $pdo->query("SELECT value FROM settings WHERE \"option\" = 'api_token'")->fetchColumn();

    if ($apiToken === '') {
        fail('settings.api_token is empty; the JSON-RPC application login cannot work');
    }

    $projects = rpc('getAllProjects');

    if (! is_array($projects)) {
        fail('getAllProjects returned '.json_encode($projects));
    }

    $projectNames = array_column($projects, 'name');

    if ($projectNames !== []) {
        if (in_array('Mobile App Launch', $projectNames, true) && in_array('Platform Migration', $projectNames, true)) {
            echo '==> Fixture already present, nothing to do (run reset + deploy for a clean seed).'.PHP_EOL;
            return;
        }
        fail('expected an empty install, found '.count($projects).' project(s): '.implode(', ', $projectNames));
    }

    echo '==> Creating 3 users and 2 projects...'.PHP_EOL;

    $userIds = [];
    foreach ([
        ['olivia', 'Olivia Brown', 'olivia.brown@example.com', 'app-manager'],
        ['marcus', 'Marcus Chen', 'marcus.chen@example.com', 'app-user'],
        ['priya', 'Priya Patel', 'priya.patel@example.com', 'app-user'],
    ] as [$username, $name, $email, $role]) {
        $userId = rpc('createUser', [
            'username' => $username,
            'password' => 'kanboard',
            'name' => $name,
            'email' => $email,
            'role' => $role,
        ]);

        if (! is_int($userId) || $userId <= 0) {
            fail('createUser failed for '.$username);
        }

        $userIds[$username] = $userId;
    }

    $userIds['admin'] = (int) rpc('getUserByName', ['username' => 'admin'])['id'];

    $projectIds = [];
    foreach ([
        'MAL' => ['Mobile App Launch', 'Customer mobile app v2 with offline sync and a redesigned onboarding flow.', 'olivia'],
        'PLT' => ['Platform Migration', 'Move billing and reporting services onto the new platform cluster.', 'marcus'],
    ] as $identifier => [$name, $description, $owner]) {
        $projectId = rpc('createProject', [
            'name' => $name,
            'description' => $description,
            'owner_id' => $userIds[$owner],
            'identifier' => $identifier,
            'priority_default' => 1,
            'priority_start' => 0,
            'priority_end' => 3,
        ]);

        if (! is_int($projectId) || $projectId <= 0) {
            fail('createProject failed for '.$identifier);
        }

        $projectIds[$identifier] = $projectId;
    }

    // Project roles: admin oversees both projects; one manager, one member and one
    // viewer per project so permission-sensitive UI has something to show.
    foreach ([
        'MAL' => ['admin' => 'project-manager', 'olivia' => 'project-manager', 'marcus' => 'project-member', 'priya' => 'project-viewer'],
        'PLT' => ['admin' => 'project-manager', 'marcus' => 'project-manager', 'priya' => 'project-member', 'olivia' => 'project-member'],
    ] as $identifier => $roster) {
        foreach ($roster as $username => $role) {
            if (rpc('addProjectUser', [
                'project_id' => $projectIds[$identifier],
                'user_id' => $userIds[$username],
                'role' => $role,
            ]) !== true) {
                fail('addProjectUser failed for '.$identifier.'/'.$username);
            }
        }
    }

    echo '==> Creating columns, categories, swimlanes and tags...'.PHP_EOL;

    $columns = [];
    $swimlanes = [];
    $categories = [];

    foreach ($projectIds as $identifier => $projectId) {
        $columns[$identifier] = [];
        foreach (rpc('getColumns', ['project_id' => $projectId]) as $column) {
            $columns[$identifier][$column['title']] = (int) $column['id'];
        }

        $swimlanes[$identifier] = [];
        foreach (rpc('getAllSwimlanes', ['project_id' => $projectId]) as $swimlane) {
            $swimlanes[$identifier][$swimlane['name']] = (int) $swimlane['id'];
        }
    }

    foreach ([
        'MAL' => ['Customer-facing'],
        'PLT' => ['Data services'],
    ] as $identifier => $names) {
        foreach ($names as $name) {
            $swimlaneId = rpc('addSwimlane', ['project_id' => $projectIds[$identifier], 'name' => $name]);

            if (! is_int($swimlaneId) || $swimlaneId <= 0) {
                fail('addSwimlane failed for '.$identifier.'/'.$name);
            }

            $swimlanes[$identifier][$name] = $swimlaneId;
        }
    }

    foreach ([
        'MAL' => [['Bug', 'red'], ['Feature', 'blue'], ['Tech debt', 'grey']],
        'PLT' => [['Discovery', 'yellow'], ['Implementation', 'green'], ['Documentation', 'purple']],
    ] as $identifier => $definitions) {
        foreach ($definitions as [$name, $color]) {
            $categoryId = rpc('createCategory', [
                'project_id' => $projectIds[$identifier],
                'name' => $name,
                'color_id' => $color,
            ]);

            if (! is_int($categoryId) || $categoryId <= 0) {
                fail('createCategory failed for '.$identifier.'/'.$name);
            }

            $categories[$identifier][$name] = $categoryId;
        }
    }

    foreach ([
        'MAL' => [['regression', 'red'], ['ios', 'blue'], ['android', 'green']],
        'PLT' => [['postgres', 'blue'], ['billing', 'orange']],
    ] as $identifier => $definitions) {
        foreach ($definitions as [$name, $color]) {
            if (rpc('createTag', [
                'project_id' => $projectIds[$identifier],
                'tag' => $name,
                'color_id' => $color,
            ]) === false) {
                fail('createTag failed for '.$identifier.'/'.$name);
            }
        }
    }

    echo '==> Creating 22 tasks...'.PHP_EOL;

    // Hours estimated/spent, visible in task detail and the analytics views.
    $timeTracking = [
        'Redesign onboarding flow' => [16, 6],
        'Migrate image uploader to new API' => [8, 3],
        'Accessibility audit fixes' => [6, 2],
        'Provision staging Postgres cluster' => [8, 0],
        'Dual-write invoices to new schema' => [24, 10],
        'Backfill customer usage records' => [12, 4],
    ];

    $taskIds = [];
    $creators = ['MAL' => $userIds['olivia'], 'PLT' => $userIds['marcus']];

    foreach (taskRows() as $row) {
        [$projectKey, $columnTitle, $title, $owner, $category, $priority, $color, $due, $score, $swimlane, $tags, $description] = $row;

        $params = [
            'title' => $title,
            'project_id' => $projectIds[$projectKey],
            'color_id' => $color,
            'column_id' => $columns[$projectKey][$columnTitle],
            'owner_id' => $userIds[$owner],
            'creator_id' => $creators[$projectKey],
            'date_due' => $due,
            'description' => $description,
            'category_id' => $categories[$projectKey][$category],
            'score' => $score,
            'priority' => $priority,
            'tags' => $tags,
        ];

        if ($swimlane !== '') {
            $params['swimlane_id'] = $swimlanes[$projectKey][$swimlane];
        }

        if (isset($timeTracking[$title])) {
            [$params['time_estimated'], $params['time_spent']] = $timeTracking[$title];
        }

        $taskId = rpc('createTask', $params);

        if (! is_int($taskId) || $taskId <= 0) {
            fail('createTask failed for '.$title);
        }

        $taskIds[$title] = $taskId;

        if ($row[12] ?? false) {
            if (rpc('closeTask', ['task_id' => $taskId]) !== true) {
                fail('closeTask failed for '.$title);
            }
        }
    }

    echo '==> Creating subtasks, comments and one attachment...'.PHP_EOL;

    // Subtask status: 0 = Todo, 1 = In progress, 2 = Done.
    foreach ([
        ['Redesign onboarding flow', 'Wireframe three onboarding screens', 'olivia', 4, 4, 2],
        ['Redesign onboarding flow', 'Implement progress indicator', 'marcus', 6, 2, 1],
        ['Redesign onboarding flow', 'Run usability test with 5 users', 'olivia', 6, 0, 0],
        ['Migrate image uploader to new API', 'Add upload endpoint tests', 'marcus', 3, 1, 1],
        ['Migrate image uploader to new API', 'Remove legacy uploader code', 'marcus', 2, 0, 0],
        ['Provision staging Postgres cluster', 'Create Terraform module', 'marcus', 5, 5, 2],
        ['Provision staging Postgres cluster', 'Load anonymized dataset', 'priya', 3, 0, 0],
        ['Dual-write invoices to new schema', 'Add schema compatibility check', 'marcus', 8, 4, 1],
        ['Dual-write invoices to new schema', 'Verify invoice totals match', 'priya', 4, 1, 0],
    ] as [$title, $subtaskTitle, $username, $estimated, $spent, $status]) {
        if (rpc('createSubtask', [
            'task_id' => $taskIds[$title],
            'title' => $subtaskTitle,
            'user_id' => $userIds[$username],
            'time_estimated' => $estimated,
            'time_spent' => $spent,
            'status' => $status,
        ]) === false) {
            fail('createSubtask failed for '.$subtaskTitle);
        }
    }

    foreach ([
        ['Offline sync conflict resolution', 'priya', 'Product asked whether drafts created offline should sync as separate tasks. I left a note in the spec.'],
        ['Offline sync conflict resolution', 'marcus', 'Conflict UI is implemented behind the offline_sync flag; still need merge rules for attachments.'],
        ['Fix deep link routing on iOS', 'olivia', 'Reproduced on iOS 18.2 only, links open the browser instead of the app.'],
        ['Redesign onboarding flow', 'olivia', 'Second screen is approved; keep the skip link visible on small devices.'],
        ['Push notification opt-in prompt', 'marcus', 'Design copy is final, the prompt must respect the OS-level notification setting.'],
        ['Dual-write invoices to new schema', 'marcus', 'Dual write is enabled in staging and invoice totals matched last week.'],
        ['Dual-write invoices to new schema', 'priya', 'Backfill script needs the new usage table before we can compare totals.'],
        ['Freeze legacy billing endpoints', 'marcus', 'Legacy endpoints return 410 since November 20 and monitoring is clean.'],
    ] as [$title, $username, $content]) {
        if (rpc('createComment', [
            'task_id' => $taskIds[$title],
            'user_id' => $userIds[$username],
            'content' => $content,
        ]) === false) {
            fail('createComment failed on '.$title);
        }
    }

    $checklist = implode("\n", [
        'Onboarding release checklist',
        '',
        '- [x] Wireframes approved by product',
        '- [x] Progress indicator implemented',
        '- [ ] Usability test with 5 users',
        '- [ ] Store screenshots refreshed',
        '',
    ]);

    if (rpc('createTaskFile', [
        'project_id' => $projectIds['MAL'],
        'task_id' => $taskIds['Redesign onboarding flow'],
        'filename' => 'onboarding-checklist.txt',
        'blob' => base64_encode($checklist),
        'creator_id' => $userIds['olivia'],
    ]) === false) {
        fail('createTaskFile failed');
    }

    echo '==> Normalizing timestamps, tokens and attachment path...'.PHP_EOL;
    normalize($pdo);

    echo '==> Seeded 4 users, 2 projects, 22 tasks.'.PHP_EOL;
}

function normalize(PDO $pdo): void
{
    // One session row per API call; the CLI seeds before any browser login.
    $pdo->exec('DELETE FROM sessions');
    $pdo->exec('DELETE FROM last_logins');

    // Fresh installs generate random tokens.
    $setting = $pdo->prepare('UPDATE settings SET value = ? WHERE "option" = ?');
    $setting->execute([str_repeat('a1b2c3d4e5', 6), 'webhook_token']);
    $setting->execute([str_repeat('0f1e2d3c4b', 6), 'api_token']);

    // Pinned password hashes (admin/admin and kanboard/kanboard).
    $password = $pdo->prepare('UPDATE users SET password = ? WHERE username = ?');
    $password->execute([ADMIN_HASH, 'admin']);
    foreach (['olivia', 'marcus', 'priya'] as $username) {
        $password->execute([USER_HASH, $username]);
    }

    $pdo->exec('UPDATE projects SET last_modified = CASE identifier'
        ." WHEN 'MAL' THEN 1795190400 WHEN 'PLT' THEN 1795258800 END");

    $pdo->exec('UPDATE tasks SET'
        .' date_creation = '.TASK_BASE.' + (id - 1) * 43200,'
        .' date_modification = '.TASK_BASE.' + (id - 1) * 43200 + 21600,'
        .' date_moved = '.TASK_BASE.' + (id - 1) * 43200,'
        .' date_started = NULL,'
        .' date_completed = NULL');
    $pdo->exec('UPDATE tasks SET date_started = date_creation + 86400'
        ." WHERE is_active = 1 AND column_id IN (SELECT id FROM columns WHERE title = 'Work in progress')");
    $pdo->exec('UPDATE tasks SET date_completed = date_creation + 259200 WHERE is_active = 0');

    $pdo->exec('UPDATE comments SET'
        .' date_creation = '.COMMENT_BASE.' + (id - 1) * 43200,'
        .' date_modification = '.COMMENT_BASE.' + (id - 1) * 43200');

    $pdo->exec('UPDATE project_activities SET date_creation = '.ACTIVITY_BASE.' + (id - 1) * 1800');

    // Date-only due dates are parsed with the current time of day; keep the calendar day.
    $pdo->exec('UPDATE tasks SET date_due = date_due - (date_due % 86400) WHERE date_due IS NOT NULL');

    // The attachment row timestamp is the upload time; pin it like the task dates.
    $pdo->exec('UPDATE task_has_files SET date = 1795082400');

    // The upload path ends with sha1(filename + time()); move the object to a fixed name.
    $files = $pdo->query('SELECT id, task_id, path FROM task_has_files')->fetchAll(PDO::FETCH_ASSOC);
    $updatePath = $pdo->prepare('UPDATE task_has_files SET path = ? WHERE id = ?');

    foreach ($files as $file) {
        $target = 'tasks/'.$file['task_id'].'/onboarding-checklist.txt';
        $source = FILES_DIR.'/'.$file['path'];
        $destination = FILES_DIR.'/'.$target;

        if (is_file($source)) {
            if (! is_dir(dirname($destination)) && ! mkdir(dirname($destination), 0775, true)) {
                fail('cannot create attachment directory '.dirname($destination));
            }
            if (! rename($source, $destination)) {
                fail('cannot move attachment to '.$destination);
            }
            chmod($destination, 0644);
        }

        $updatePath->execute([$target, $file['id']]);
    }
}

function verify(): void
{
    global $apiToken;

    $problems = [];
    $expect = function (bool $ok, string $message) use (&$problems): void {
        if (! $ok) {
            $problems[] = $message;
        }
    };

    $pdo = db();
    $apiToken = (string) $pdo->query("SELECT value FROM settings WHERE \"option\" = 'api_token'")->fetchColumn();

    echo '==> Verifying project and user counts...'.PHP_EOL;

    $projects = [];
    foreach (rpc('getAllProjects') as $project) {
        $projects[$project['name']] = $project;
    }

    $expect(count($projects) === 2, 'expected 2 projects, got '.count($projects).' ('.implode(', ', array_keys($projects)).')');
    $expect(isset($projects['Mobile App Launch']), 'project "Mobile App Launch" is missing');
    $expect(isset($projects['Platform Migration']), 'project "Platform Migration" is missing');
    $expect(($projects['Mobile App Launch']['identifier'] ?? '') === 'MAL', 'MAL identifier mismatch');
    $expect(($projects['Platform Migration']['identifier'] ?? '') === 'PLT', 'PLT identifier mismatch');

    $users = [];
    foreach (rpc('getAllUsers') as $user) {
        $users[$user['username']] = $user;
    }

    $expect(count($users) === 4, 'expected 4 users, got '.count($users).' ('.implode(', ', array_keys($users)).')');
    $expect(($users['admin']['role'] ?? '') === 'app-admin', 'admin app role mismatch');
    $expect(($users['olivia']['role'] ?? '') === 'app-manager', 'olivia app role mismatch');
    $expect(($users['olivia']['name'] ?? '') === 'Olivia Brown', 'olivia name mismatch');
    $expect(($users['marcus']['name'] ?? '') === 'Marcus Chen', 'marcus name mismatch');
    $expect(($users['priya']['name'] ?? '') === 'Priya Patel', 'priya name mismatch');

    echo '==> Verifying board columns and task counts...'.PHP_EOL;

    $expectedColumnCounts = [
        'MAL' => ['Backlog' => 3, 'Ready' => 3, 'Work in progress' => 3, 'Done' => 3],
        'PLT' => ['Backlog' => 3, 'Ready' => 2, 'Work in progress' => 2, 'Done' => 1],
    ];

    // The board count per column is the number of open tasks in it.
    foreach (['Mobile App Launch' => 'MAL', 'Platform Migration' => 'PLT'] as $name => $identifier) {
        $projectId = (int) $projects[$name]['id'];
        $columnTitles = [];

        foreach (rpc('getColumns', ['project_id' => $projectId]) as $column) {
            $columnTitles[(int) $column['id']] = $column['title'];
        }

        $expect(array_values($columnTitles) === ['Backlog', 'Ready', 'Work in progress', 'Done'], $identifier.' Column mismatch: '.json_encode(array_values($columnTitles)));

        $counts = array_fill_keys($columnTitles, 0);

        foreach (rpc('getAllTasks', ['project_id' => $projectId]) as $task) {
            $counts[$columnTitles[(int) $task['column_id']] ?? 'unknown']++;
        }

        $expect($counts === $expectedColumnCounts[$identifier], $identifier.' Column counts expected '.json_encode($expectedColumnCounts[$identifier]).', got '.json_encode($counts));
    }

    $malId = (int) $projects['Mobile App Launch']['id'];
    $pltId = (int) $projects['Platform Migration']['id'];

    $malOpen = rpc('getAllTasks', ['project_id' => $malId]);
    $pltOpen = rpc('getAllTasks', ['project_id' => $pltId]);
    $malClosed = rpc('getAllTasks', ['project_id' => $malId, 'status_id' => 0]);

    $expect(count($malOpen) === 12, 'expected 12 open MAL tasks, got '.count($malOpen));
    $expect(count($pltOpen) === 8, 'expected 8 open PLT tasks, got '.count($pltOpen));
    $expect(count($malClosed) === 2, 'expected 2 closed MAL tasks, got '.count($malClosed));

    $titles = array_column($malOpen, 'title');
    foreach ([
        'Offline sync conflict resolution',
        'Crash on Android 14 cold start',
        'Redesign onboarding flow',
        'Accessibility audit fixes',
    ] as $title) {
        $expect(in_array($title, $titles, true), 'MAL task "'.$title.'" is missing from the open board');
    }

    $titles = array_column($pltOpen, 'title');
    foreach ([
        'Inventory billing service dependencies',
        'Provision staging Postgres cluster',
        'Dual-write invoices to new schema',
    ] as $title) {
        $expect(in_array($title, $titles, true), 'PLT task "'.$title.'" is missing from the open board');
    }

    echo '==> Verifying categories, swimlanes and tags...'.PHP_EOL;

    foreach ([
        'MAL' => [['Bug', 'Feature', 'Tech debt'], ['Customer-facing', 'Default swimlane'], ['android', 'ios', 'regression']],
        'PLT' => [['Discovery', 'Documentation', 'Implementation'], ['Data services', 'Default swimlane'], ['billing', 'postgres']],
    ] as $identifier => [$categoryNames, $swimlaneNames, $tagNames]) {
        $projectId = $identifier === 'MAL' ? $malId : $pltId;

        $names = array_column(rpc('getAllCategories', ['project_id' => $projectId]), 'name');
        sort($names);
        $expect($names === $categoryNames, $identifier.' categories expected '.json_encode($categoryNames).', got '.json_encode($names));

        $names = array_column(rpc('getAllSwimlanes', ['project_id' => $projectId]), 'name');
        sort($names);
        $expect($names === $swimlaneNames, $identifier.' swimlanes expected '.json_encode($swimlaneNames).', got '.json_encode($names));

        $names = array_column(rpc('getTagsByProject', ['project_id' => $projectId]), 'name');
        sort($names);
        $expect($names === $tagNames, $identifier.' tags expected '.json_encode($tagNames).', got '.json_encode($names));
    }

    echo '==> Verifying project roles, subtasks, comments and attachment...'.PHP_EOL;

    foreach ([
        'MAL' => ['admin' => 'project-manager', 'olivia' => 'project-manager', 'marcus' => 'project-member', 'priya' => 'project-viewer'],
        'PLT' => ['admin' => 'project-manager', 'marcus' => 'project-manager', 'priya' => 'project-member', 'olivia' => 'project-member'],
    ] as $identifier => $expectedRoles) {
        $projectId = $identifier === 'MAL' ? $malId : $pltId;
        $members = rpc('getProjectUsers', ['project_id' => $projectId]);

        $expect(count($members) === 4, $identifier.' expected 4 project users, got '.count($members));

        foreach ($expectedRoles as $username => $expectedRole) {
            $role = rpc('getProjectUserRole', ['project_id' => $projectId, 'user_id' => (int) $users[$username]['id']]);
            $expect($role === $expectedRole, $identifier.' role for '.$username.' expected '.$expectedRole.', got '.json_encode($role));
        }
    }

    $byTitle = [];
    foreach (array_merge($malOpen, $pltOpen) as $task) {
        $byTitle[$task['title']] = (int) $task['id'];
    }

    $onboardingId = $byTitle['Redesign onboarding flow'] ?? 0;
    $subtasks = rpc('getAllSubtasks', ['task_id' => $onboardingId]);
    $statuses = array_count_values(array_map(fn ($subtask) => (int) $subtask['status'], $subtasks));
    ksort($statuses);
    $expect(count($subtasks) === 3 && $statuses === [0 => 1, 1 => 1, 2 => 1], 'expected 3 subtasks (1 todo, 1 in progress, 1 done) on "Redesign onboarding flow", got '.json_encode($statuses));

    $comments = rpc('getAllComments', ['task_id' => $byTitle['Offline sync conflict resolution'] ?? 0]);
    $expect(count($comments) === 2, 'expected 2 comments on "Offline sync conflict resolution", got '.count($comments));

    $files = rpc('getAllTaskFiles', ['task_id' => $onboardingId]);
    $expect(count($files) === 1 && ($files[0]['name'] ?? '') === 'onboarding-checklist.txt', 'expected the onboarding-checklist.txt attachment on "Redesign onboarding flow"');

    echo '==> Verifying the pinned timestamps and tokens...'.PHP_EOL;

    $expect((string) $pdo->query("SELECT value FROM settings WHERE \"option\" = 'webhook_token'")->fetchColumn() === str_repeat('a1b2c3d4e5', 6), 'webhook_token is not the pinned value');
    $expect((string) $pdo->query("SELECT value FROM settings WHERE \"option\" = 'api_token'")->fetchColumn() === str_repeat('0f1e2d3c4b', 6), 'api_token is not the pinned value');

    $creation = (int) $pdo->query('SELECT date_creation FROM tasks WHERE id = 1')->fetchColumn();
    $expect($creation === TASK_BASE, 'task 1 date_creation expected '.TASK_BASE.', got '.$creation);

    $lastModified = (int) $pdo->query("SELECT last_modified FROM projects WHERE identifier = 'MAL'")->fetchColumn();
    $expect($lastModified === 1795190400, 'MAL last_modified expected 1795190400, got '.$lastModified);

    $attachmentPath = (string) $pdo->query('SELECT path FROM task_has_files')->fetchColumn();
    $expect($attachmentPath === 'tasks/'.$onboardingId.'/onboarding-checklist.txt', 'attachment path mismatch: '.$attachmentPath);
    $expect(is_file(FILES_DIR.'/'.$attachmentPath), 'attachment object is missing on disk: '.$attachmentPath);

    // The CLI's admin/admin probe above records a login and a session row; drop them
    // so a verify run leaves behind exactly the rows a seed run produced.
    $pdo->exec('DELETE FROM last_logins');
    $pdo->exec('DELETE FROM sessions');

    if ($problems !== []) {
        foreach ($problems as $problem) {
            fwrite(STDERR, '==> verify failed: '.$problem.PHP_EOL);
        }
        exit(1);
    }

    echo '==> Fixture verified: 2 projects, 4 users, 20 open + 2 closed tasks, subtasks, comments, 1 attachment.'.PHP_EOL;
}

$mode = getenv('KANBOARD_SEED_MODE') ?: 'seed';

if ($mode === 'seed') {
    seed();
} elseif ($mode === 'verify') {
    verify();
} else {
    fail('unknown KANBOARD_SEED_MODE "'.$mode.'" (use seed or verify)');
}
