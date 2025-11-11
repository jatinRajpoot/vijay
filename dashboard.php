<?php
session_start();
require_once __DIR__ . '/helpers.php';
ensureLoggedIn();
hydrateSessionProfile($mysqli);

$userEmail = $_SESSION['user_email'];
$displayName = $_SESSION['user_name'] ?? '';
if ($displayName === '') {
    $fallback = str_replace(['.', '_', '-'], ' ', strtok($userEmail, '@'));
    $displayName = normalizeDisplayName($fallback);
    if ($displayName !== '') {
        $displayName = ucwords(strtolower($displayName));
    }
    if ($displayName === '') {
        $displayName = $userEmail;
    }
    $_SESSION['user_name'] = $displayName;
}
$message = '';
$messageClass = 'alert-success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_record') {
        $subject = sanitizeInput($_POST['subject'] ?? '');
        $topic = sanitizeInput($_POST['topic'] ?? '');
        $minutes = (int)($_POST['study_minutes'] ?? 0);
        $status = $_POST['status'] ?? 'pending';
        $studyDate = $_POST['study_date'] ?? date('Y-m-d');
        $dateCheck = DateTime::createFromFormat('Y-m-d', $studyDate);
        $isValidDate = $dateCheck && $dateCheck->format('Y-m-d') === $studyDate;

        if ($subject === '' || $topic === '') {
            $message = 'Subject and topic are required.';
            $messageClass = 'alert-error';
        } elseif (strlen($subject) > 255 || strlen($topic) > 255) {
            $message = 'Subject and topic must be 255 characters or fewer.';
            $messageClass = 'alert-error';
        } elseif (!in_array($status, ['pending', 'completed'], true)) {
            $message = 'Invalid status provided.';
            $messageClass = 'alert-error';
        } elseif ($minutes <= 0) {
            $message = 'Study time should be greater than zero minutes.';
            $messageClass = 'alert-error';
        } elseif ($minutes > 1440) {
            $message = 'Study time cannot exceed 1440 minutes (24 hours).';
            $messageClass = 'alert-error';
        } elseif (!$isValidDate) {
            $message = 'Please provide a valid study date.';
            $messageClass = 'alert-error';
        } else {
            $studyDate = $dateCheck->format('Y-m-d');
            $insertSql = "INSERT INTO studytracker (record_type, user_identifier, subject, topic, study_minutes, status, study_date) VALUES ('STUDY', ?, ?, ?, ?, ?, ?)";
            $stmt = $mysqli->prepare($insertSql);
            if ($stmt) {
                $stmt->bind_param('sssiss', $userEmail, $subject, $topic, $minutes, $status, $studyDate);
                if ($stmt->execute()) {
                    $message = 'Study record added successfully.';
                    $messageClass = 'alert-success';
                } else {
                    $message = 'Could not save your study record. Please try again.';
                    $messageClass = 'alert-error';
                }
                $stmt->close();
            } else {
                $message = 'Unable to prepare the save statement.';
                $messageClass = 'alert-error';
            }
        }
    }

    if ($action === 'mark_complete') {
        $recordId = (int)($_POST['record_id'] ?? 0);
        if ($recordId > 0) {
            $updateSql = "UPDATE studytracker SET status = 'completed' WHERE id = ? AND user_identifier = ? AND record_type = 'STUDY'";
            $stmt = $mysqli->prepare($updateSql);
            if ($stmt) {
                $stmt->bind_param('is', $recordId, $userEmail);
                if ($stmt->execute()) {
                    $message = 'Record marked as completed.';
                    $messageClass = 'alert-success';
                } else {
                    $message = 'Unable to update the record.';
                    $messageClass = 'alert-error';
                }
                $stmt->close();
            } else {
                $message = 'Failed to prepare the completion update.';
                $messageClass = 'alert-error';
            }
        }
    }

    if ($action === 'delete_record') {
        $recordId = (int)($_POST['record_id'] ?? 0);
        if ($recordId > 0) {
            $deleteSql = "DELETE FROM studytracker WHERE id = ? AND user_identifier = ? AND record_type = 'STUDY'";
            $stmt = $mysqli->prepare($deleteSql);
            if ($stmt) {
                $stmt->bind_param('is', $recordId, $userEmail);
                if ($stmt->execute()) {
                    $message = 'Record removed.';
                    $messageClass = 'alert-success';
                } else {
                    $message = 'Unable to remove the record.';
                    $messageClass = 'alert-error';
                }
                $stmt->close();
            } else {
                $message = 'Failed to prepare the delete statement.';
                $messageClass = 'alert-error';
            }
        }
    }
}

// Gather dashboard data.
$stats = [
    'total_records' => 0,
    'completed' => 0,
    'pending' => 0,
    'minutes' => 0,
];

$statsSql = "SELECT 
        COUNT(*) AS total_records,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
        COALESCE(SUM(study_minutes), 0) AS minutes
    FROM studytracker
    WHERE record_type = 'STUDY' AND user_identifier = ?";

$stmt = $mysqli->prepare($statsSql);
if ($stmt) {
    $stmt->bind_param('s', $userEmail);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $stats = $row;
    }
    $stmt->close();
}

$progressPercent = 0;
if ((int)$stats['total_records'] > 0) {
    $progressPercent = round(((int)$stats['completed'] / (int)$stats['total_records']) * 100);
}

$records = [];
$listSql = "SELECT id, subject, topic, study_minutes, status, study_date, created_at
    FROM studytracker
    WHERE record_type = 'STUDY' AND user_identifier = ?
    ORDER BY study_date DESC, created_at DESC";

$stmt = $mysqli->prepare($listSql);
if ($stmt) {
    $stmt->bind_param('s', $userEmail);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $records[] = $row;
    }
    $stmt->close();
}

$timeline = [];
$timelineSql = $listSql . " LIMIT 4";
$stmt = $mysqli->prepare($timelineSql);
if ($stmt) {
    $stmt->bind_param('s', $userEmail);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $timeline[] = $row;
    }
    $stmt->close();
}

$todayMinutes = 0;
$longestSession = 0;
$todayDate = date('Y-m-d');
foreach ($records as $entry) {
    $entryMinutes = (int)($entry['study_minutes'] ?? 0);
    $entryDate = $entry['study_date'] ?? ($entry['created_at'] ?? null);
    if ($entryDate && substr($entryDate, 0, 10) === $todayDate) {
        $todayMinutes += $entryMinutes;
    }
    if ($entryMinutes > $longestSession) {
        $longestSession = $entryMinutes;
    }
}

$averageMinutes = (int)$stats['total_records'] > 0 ? (int)round((int)$stats['minutes'] / (int)$stats['total_records']) : 0;
$goalMinutes = 180;
$goalPercent = $goalMinutes > 0 ? (int)min(100, round(($todayMinutes / $goalMinutes) * 100)) : 0;
$goalLabel = $goalPercent >= 100 ? 'Goal met' : 'Goal progress';
$motivation = buildMotivation($progressPercent, (int)$stats['total_records'], (int)$stats['completed'], $todayMinutes, $averageMinutes);

function formatMinutes(int $minutes): string
{
    if ($minutes < 60) {
        return $minutes . ' min';
    }
    $hours = intdiv($minutes, 60);
    $remaining = $minutes % 60;
    return $remaining > 0 ? sprintf('%dh %02dmin', $hours, $remaining) : sprintf('%dh', $hours);
}

function formatFriendlyDate(?string $dateValue, ?string $fallback): string
{
    if (!$dateValue) {
        if (!$fallback) {
            return '';
        }
        $fallbackTimestamp = strtotime($fallback);
        return $fallbackTimestamp ? date('M d, Y', $fallbackTimestamp) : '';
    }

    $dateOnly = substr($dateValue, 0, 10);
    $date = DateTime::createFromFormat('Y-m-d', $dateOnly);
    if ($date instanceof DateTime) {
        return $date->format('M d, Y');
    }

    $timestamp = strtotime($dateValue);
    if ($timestamp) {
        return date('M d, Y', $timestamp);
    }

    if ($fallback) {
        $fallbackTimestamp = strtotime($fallback);
        return $fallbackTimestamp ? date('M d, Y', $fallbackTimestamp) : '';
    }

    return '';
}

function buildMotivation(int $progress, int $total, int $completed, int $todayMinutes, int $averageMinutes): string
{
    if ($total === 0) {
        return 'Start strong by logging your first focus block.';
    }

    if ($progress >= 90 && $completed > 0) {
        return 'Outstanding consistency. You are only a step away from total mastery.';
    }

    if ($todayMinutes >= 120) {
        return 'Huge momentum today. Remember to take mindful breaks and celebrate wins.';
    }

    if ($averageMinutes >= 90) {
        return 'Your sessions are deep and focused. Keep balancing Review with Rest.';
    }

    if ($progress >= 50) {
        return 'You are halfway through your topics. Keep the rhythm steady.';
    }

    return 'Small consistent sessions will build the streak. You have got this.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>StudyTracker · Dashboard</title>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body class="has-nav">
    <div class="loading-overlay active">
        <div class="spinner"></div>
    </div>

    <nav class="top-nav fade-in">
        <span class="brand">StudyTracker</span>
        <div class="nav-controls">
            <div class="user-chip" aria-label="Signed in user">
                <span class="user-name"><?php echo htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8'); ?></span>
                <span class="user-email"><?php echo htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
            <a class="btn btn-secondary btn-logout" href="logout.php">Log out</a>
        </div>
    </nav>

    <section class="main-card fade-in" role="main">
        <header class="dashboard-header reveal">
            <div>
                <h1>Hello, <?php echo htmlspecialchars($displayName, ENT_QUOTES, 'UTF-8'); ?>!</h1>
                <p class="muted" style="margin-top: 6px; max-width: 420px;">
                    <?php echo htmlspecialchars($motivation, ENT_QUOTES, 'UTF-8'); ?>
                </p>
            </div>
            <div style="display: flex; flex-direction: column; align-items: flex-end; gap: 8px; min-width: 220px;">
                <small style="color: var(--text-secondary); font-size: 0.85rem; font-weight: 600;">Topics mastered</small>
                <div class="progress-bar" style="width: 100%;" aria-label="Completion progress">
                    <span data-progress-bar data-progress-value="<?php echo $progressPercent; ?>"></span>
                </div>
                <small style="color: var(--text-secondary); font-size: 0.85rem;">Completion rate: <?php echo $progressPercent; ?>%</small>
            </div>
        </header>

        <?php if (!empty($message)): ?>
            <div class="alert <?php echo $messageClass; ?> reveal"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></div>
            <span class="hidden" data-toast-message data-toast-tone="<?php echo strpos($messageClass, 'error') !== false ? 'error' : 'success'; ?>"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></span>
        <?php endif; ?>

        <div class="stats">
            <div class="stat-card reveal">
                <span class="stat-trend">All sessions</span>
                <span class="stat-value"><?php echo (int)$stats['total_records']; ?></span>
                <span class="muted">Keep logging to grow your study library.</span>
            </div>
            <div class="stat-card reveal">
                <span class="stat-trend">Completed</span>
                <span class="stat-value" style="color: var(--completed); "><?php echo (int)$stats['completed']; ?></span>
                <span class="muted">Completed sessions ready for review.</span>
            </div>
            <div class="stat-card reveal">
                <span class="stat-trend">Pending</span>
                <span class="stat-value" style="color: var(--pending); "><?php echo (int)$stats['pending']; ?></span>
                <span class="muted">Upcoming topics waiting for focus.</span>
            </div>
            <div class="stat-card reveal">
                <span class="stat-trend">Total focus time</span>
                <span class="stat-value"><?php echo formatMinutes((int)$stats['minutes']); ?></span>
                <span class="muted">Aggregate minutes invested so far.</span>
            </div>
        </div>

        <div class="card-grid reveal" style="margin-bottom: 8px;">
            <div class="surface" style="display: grid; gap: 14px;">
                <h3 class="section-title" style="font-size: 1.2rem; margin-bottom: 0;">Daily momentum</h3>
                <p class="muted">You have focused for <strong><?php echo formatMinutes($todayMinutes); ?></strong> today. Aim for consistent, sustainable sessions.</p>
                <div class="progress-bar" aria-label="Daily focus goal" data-goal="<?php echo htmlspecialchars($goalLabel . ' ' . $goalPercent . '%', ENT_QUOTES, 'UTF-8'); ?>">
                    <span data-progress-bar data-progress-value="<?php echo $goalPercent; ?>"></span>
                </div>
                <small class="muted">Goal: <?php echo $goalMinutes; ?> min · Progress: <?php echo $goalPercent; ?>%</small>
            </div>
            <div class="surface" style="display: grid; gap: 12px;">
                <h3 class="section-title" style="font-size: 1.2rem; margin-bottom: 0;">Session insights</h3>
                <div class="mini-metric">
                    <span class="muted">Average length</span>
                    <strong><?php echo formatMinutes($averageMinutes); ?></strong>
                </div>
                <div class="mini-metric">
                    <span class="muted">Longest session</span>
                    <strong><?php echo formatMinutes($longestSession); ?></strong>
                </div>
                <div class="mini-metric">
                    <span class="muted">Completion streak</span>
                    <strong><?php echo (int)$stats['completed']; ?></strong>
                </div>
            </div>
            <div class="surface" style="display: grid; gap: 12px;">
                <h3 class="section-title" style="font-size: 1.2rem; margin-bottom: 0;">Quick tips</h3>
                <ul style="list-style: none; display: grid; gap: 10px; color: var(--text-secondary);">
                    <li>- Batch similar topics to accelerate completion.</li>
                    <li>- Mark sessions completed before adding new ones to highlight wins.</li>
                    <li>- Use the filters below to revisit previous sessions fast.</li>
                </ul>
            </div>
        </div>

        <div class="grid grid-two" style="margin-top: 30px;">
            <div class="form-card reveal">
                <h2 class="section-title" style="font-size: 1.35rem;">Log a new study session</h2>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="action" value="add_record">
                    <div class="field">
                        <label for="subject">Subject</label>
                        <input type="text" id="subject" name="subject" placeholder="Mathematics" required>
                        <small class="helper">Make it specific so you can search it later.</small>
                    </div>
                    <div class="field">
                        <label for="topic">Topic</label>
                        <input type="text" id="topic" name="topic" placeholder="Calculus - Integrals" required>
                    </div>
                    <div class="field">
                        <label for="study_minutes">Study time (minutes)</label>
                        <input type="number" id="study_minutes" name="study_minutes" min="1" max="960" step="1" placeholder="90" required>
                    </div>
                    <div class="field">
                        <label for="study_date">Study date</label>
                        <input type="date" id="study_date" name="study_date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="field">
                        <label for="status">Status</label>
                        <select id="status" name="status" required>
                            <option value="pending">Pending review</option>
                            <option value="completed">Completed</option>
                        </select>
                    </div>
                    <button class="btn" type="submit" style="width: 100%;">Save session</button>
                </form>
            </div>
            <div class="form-card reveal">
                <h2 class="section-title" style="font-size: 1.35rem;">Latest highlights</h2>
                <div class="timeline">
                    <?php if (empty($timeline)): ?>
                        <div class="empty-state">Log your first study session to see it here.</div>
                    <?php else: ?>
                        <?php foreach ($timeline as $item): ?>
                            <div class="timeline-item">
                                <h4><?php echo htmlspecialchars($item['subject'] . ' - ' . $item['topic'], ENT_QUOTES, 'UTF-8'); ?></h4>
                                <span style="color: var(--text-secondary); font-size: 0.85rem;">Time: <?php echo formatMinutes((int)$item['study_minutes']); ?> | <?php echo htmlspecialchars(ucfirst($item['status']), ENT_QUOTES, 'UTF-8'); ?></span>
                                <span style="color: var(--text-secondary); font-size: 0.8rem;">Studied on <?php echo htmlspecialchars(formatFriendlyDate($item['study_date'] ?? null, $item['created_at'] ?? null), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="form-card reveal" style="margin-top: 30px;">
            <h2 class="section-title" style="font-size: 1.35rem;">All study sessions</h2>
            <div class="quick-actions">
                <div class="chip-group" role="group" aria-label="Filter sessions">
                    <button class="chip is-active" type="button" data-filter-btn="all">All</button>
                    <button class="chip" type="button" data-filter-btn="completed">Completed</button>
                    <button class="chip" type="button" data-filter-btn="pending">Pending</button>
                </div>
                <label class="search-input" style="display: block;">
                    <input type="text" placeholder="Search subject or topic" data-record-search aria-label="Search study sessions">
                    <span>Ctrl + F</span>
                </label>
            </div>
            <div class="table-wrapper" style="margin-top: 18px;">
                <table>
                    <thead>
                        <tr>
                            <th>Subject</th>
                            <th>Topic</th>
                            <th>Time</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($records)): ?>
                            <tr>
                                <td colspan="6" class="table-empty">No sessions yet. Add your first study session above.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($records as $record): ?>
                                <tr data-record-status="<?php echo htmlspecialchars($record['status'], ENT_QUOTES, 'UTF-8'); ?>" data-record-search="<?php echo htmlspecialchars(strtolower($record['subject'] . ' ' . $record['topic']), ENT_QUOTES, 'UTF-8'); ?>">
                                    <td><?php echo htmlspecialchars($record['subject'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($record['topic'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo formatMinutes((int)$record['study_minutes']); ?></td>
                                    <td>
                                        <span class="badge <?php echo $record['status'] === 'completed' ? 'badge-completed' : 'badge-pending'; ?>">
                                            <?php echo htmlspecialchars($record['status'], ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars(formatFriendlyDate($record['study_date'] ?? null, $record['created_at'] ?? null), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <div class="actions">
                                            <?php if ($record['status'] === 'pending'): ?>
                                                <form method="post">
                                                    <input type="hidden" name="action" value="mark_complete">
                                                    <input type="hidden" name="record_id" value="<?php echo (int)$record['id']; ?>">
                                                    <button class="btn" type="submit" style="padding: 8px 18px; font-size: 0.85rem;">Mark complete</button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="post" onsubmit="return confirm('Delete this record?');">
                                                <input type="hidden" name="action" value="delete_record">
                                                <input type="hidden" name="record_id" value="<?php echo (int)$record['id']; ?>">
                                                <button class="btn btn-secondary btn-danger" type="submit" style="padding: 8px 18px; font-size: 0.85rem;">Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="empty-state hidden" data-empty-state>Nothing matches your filters yet. Adjust the filter or clear your search.</div>
        </div>
    </section>

    <div class="toast" role="status" aria-live="polite"></div>

    <script src="assets/js/main.js"></script>
</body>
</html>
