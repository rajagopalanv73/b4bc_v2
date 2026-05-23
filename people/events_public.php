<?php
session_start();
require_once 'no_cache.php';
require __DIR__ . '\members_db.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Fetch upcoming active events (today or future)
$sql = "
    SELECT event_id, event_name, event_date, start_time, location, description
    FROM b4b_events
    WHERE is_active = 1
    ORDER BY event_date ASC, start_time ASC
";
$result = $mysqli->query($sql);
if (!$result) {
    die("DB Error: " . $mysqli->error);
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>B4B Events</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #eef1f7;
            padding: 20px;
        }
        h1 {
            margin-bottom: 15px;
        }
        .event-card {
            background: #fff;
            padding: 15px;
            border-radius: 10px;
            box-shadow: 0 0 8px rgba(0,0,0,0.08);
            margin-bottom: 15px;
        }
        .event-title {
            font-size: 18px;
            font-weight: bold;
        }
        .event-meta {
            font-size: 14px;
            color: #555;
            margin-top: 5px;
            margin-bottom: 8px;
        }
        .event-desc {
            font-size: 14px;
            margin-bottom: 10px;
        }
        .btn {
            display: inline-block;
            padding: 8px 14px;
            background: #007BFF;
            color: #fff;
            border-radius: 6px;
            text-decoration: none;
            font-size: 14px;
        }
        .btn:hover {
            background: #005fbd;
        }
        .small-note {
            font-size: 13px;
            color: #555;
            margin-bottom: 15px;
        }
    </style>
</head>
<body>

<h1>B4B Upcoming Events</h1>
<p class="small-note">
    Select an event and register yourself if you are available to attend.
</p>

<?php if ($result->num_rows > 0): ?>
    <?php while ($row = $result->fetch_assoc()): ?>
        <div class="event-card">
            <div class="event-title"><?= htmlspecialchars($row['event_name']) ?></div>
            <div class="event-meta">
                Date: <?= htmlspecialchars($row['event_date']) ?>
                <?php if (!empty($row['start_time'])): ?>
                    &nbsp; | &nbsp; Time: <?= htmlspecialchars(substr($row['start_time'], 0, 5)) ?>
                <?php endif; ?>
                <?php if (!empty($row['location'])): ?>
                    &nbsp; | &nbsp; Location: <?= htmlspecialchars($row['location']) ?>
                <?php endif; ?>
            </div>
            <?php if (!empty($row['description'])): ?>
                <div class="event-desc">
                    <?= nl2br(htmlspecialchars($row['description'])) ?>
                </div>
            <?php endif; ?>
            <a class="btn" href="event_register.php?event_id=<?= $row['event_id'] ?>">
                Register for this event
            </a>
        </div>
    <?php endwhile; ?>
<?php else: ?>
    <p>No upcoming events found.</p>
<?php endif; ?>

</body>
</html>
