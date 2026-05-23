<?php
session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}
require __DIR__ . '/members_db.php';

$requested_event_id = isset($_GET['event_id']) ? (int) $_GET['event_id'] : 0;

// Fetch events (full list so deep-linked event_id is always available)
$events = [];
$today = date('Y-m-d');
$default_event_id = 0;

$events_sql = "
    SELECT event_id, event_name, event_date, start_time 
    FROM b4b_events 
    ORDER BY event_date DESC, start_time DESC
";
$events_res = $mysqli->query($events_sql);
if ($events_res) {
    while ($row = $events_res->fetch_assoc()) {
        $events[] = $row;
    }
}

if ($requested_event_id > 0) {
    foreach ($events as $row) {
        if ((int) $row['event_id'] === $requested_event_id) {
            $default_event_id = $requested_event_id;
            break;
        }
    }
}
if ($default_event_id === 0) {
    foreach ($events as $row) {
        if ($row['event_date'] === $today) {
            $default_event_id = (int) $row['event_id'];
            break;
        }
    }
}
if ($default_event_id === 0 && count($events) > 0) {
    $default_event_id = (int) $events[0]['event_id'];
}

// Build base url
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
$domainName = $_SERVER['HTTP_HOST'];
$base_url = $protocol . $domainName . dirname($_SERVER['REQUEST_URI']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Event QR Display</title>
    <!-- Use Bootstrap 5 for rapid UI -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- QR Code Library -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <style>
        body { 
            background: #f4f6f9; 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
        }
        .header {
            background: #343a40;
            color: #fff;
            padding: 20px 0;
            text-align: center;
        }
        .qr-container { 
            background: #fff; 
            padding: 40px; 
            border-radius: 12px; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.1); 
            text-align: center; 
            margin: 40px auto; 
            max-width: 600px; 
        }
        #qrcode { 
            display: flex; 
            justify-content: center; 
            margin-top: 30px; 
            margin-bottom: 20px; 
        }
        .event-title { 
            font-size: 2rem; 
            font-weight: bold; 
            color: #343a40; 
            margin-top:20px; 
        }
        @media print {
            .no-print { display: none !important; }
            body { background: #fff; }
            .qr-container { box-shadow: none !important; margin-top: 0 !important; }
        }
    </style>
</head>
<body>
    <div class="header no-print">
        <h2 class="m-0">B4Bc Network</h2>
        <p class="mb-0 mt-2">
            <a href="events_list.php" class="link-light text-decoration-underline">← Events list</a>
        </p>
    </div>
    
    <div class="container">
        <div class="qr-container">
            <div class="no-print text-end mb-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">Print QR</button>
            </div>
            <h3 class="text-primary fw-bold">Scan to Mark Attendance</h3>
            
            <div class="mb-3 mt-4 text-start no-print">
                <label for="eventSelect" class="form-label fw-bold text-secondary">Select Event:</label>
                <select id="eventSelect" class="form-select form-select-lg" onchange="generateQR()">
                    <?php foreach($events as $ev): ?>
                        <option value="<?= $ev['event_id'] ?>" <?= ($ev['event_id'] == $default_event_id) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($ev['event_name']) ?> (<?= $ev['event_date'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div id="eventDisplayTitle" class="event-title"></div>
            
            <div id="qrcode"></div>
            
            <p class="text-muted mt-3 fs-5 no-print">Please open your phone camera and scan the QR code to check in!</p>
        </div>
    </div>

    <script>
        const baseUrl = "<?= $base_url ?>";
        const eventsData = <?= json_encode($events) ?>;
        
        let qrcode = new QRCode(document.getElementById("qrcode"), {
            width: 300,
            height: 300,
            colorDark : "#000000",
            colorLight : "#ffffff",
            correctLevel : QRCode.CorrectLevel.H
        });

        function generateQR() {
            const select = document.getElementById('eventSelect');
            if(select.options.length === 0) return;
            const eventId = select.value;
            // The QR code URL pointing to mark_attendance
            const targetUrl = baseUrl + "/mark_attendance.php?event_id=" + eventId;
            
            qrcode.clear();
            qrcode.makeCode(targetUrl);
            
            // update printed title
            const ev = eventsData.find(e => e.event_id == eventId);
            if(ev) {
                document.getElementById('eventDisplayTitle').innerText = ev.event_name;
            }
        }
        
        // Init
        generateQR();
    </script>
</body>
</html>
