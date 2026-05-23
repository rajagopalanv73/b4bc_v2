<?php
session_start();
require_once __DIR__ . '/no_cache.php';
if (empty($_SESSION['b4b_logged_in'])) {
    header('Location: ../index.php');
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Admin Dashboard</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .dash-card {
            border-width: 2px;
            border-radius: 0.6rem;
            transition: box-shadow 0.22s ease, transform 0.22s ease, border-color 0.22s ease;
        }
        @media (hover: hover) and (pointer: fine) {
            .dash-card-link:hover .dash-card {
                box-shadow: 0 0.45rem 1.15rem rgba(0, 0, 0, 0.11);
                transform: translateY(-3px);
            }
        }
        .dash-card-link:active .dash-card {
            transform: translateY(-1px);
        }
        /* Chapter — violet */
        .dash-palette-chapter {
            background: linear-gradient(148deg, #f5f3ff 0%, #ede9fe 55%, #e9d5ff 100%);
            border-color: #a78bfa;
        }
        .dash-palette-chapter .card-title { color: #5b21b6; }
        .dash-palette-chapter .card-text { color: #6b21a8; }
        .dash-palette-chapter .dash-badge { background: #7c3aed; color: #fff; }
        /* Events — sky blue */
        .dash-palette-event {
            background: linear-gradient(148deg, #eff6ff 0%, #dbeafe 55%, #bfdbfe 100%);
            border-color: #3b82f6;
        }
        .dash-palette-event .card-title { color: #1d4ed8; }
        .dash-palette-event .card-text { color: #1e40af; }
        .dash-palette-event .dash-cta { color: #1d4ed8; }
        .dash-card-link:hover .dash-palette-event { border-color: #2563eb; }
        /* Industry — teal / mint */
        .dash-palette-industry {
            background: linear-gradient(148deg, #f0fdfa 0%, #ccfbf1 55%, #99f6e4 100%);
            border-color: #14b8a6;
        }
        .dash-palette-industry .card-title { color: #0f766e; }
        .dash-palette-industry .card-text { color: #115e59; }
        .dash-palette-industry .dash-cta { color: #0f766e; }
        .dash-palette-industry .dash-badge { background: #0d9488; color: #fff; }
        .dash-card-link:hover .dash-palette-industry { border-color: #0d9488; }
        /* Notifications — amber */
        .dash-palette-notify {
            background: linear-gradient(148deg, #fffbeb 0%, #fef3c7 55%, #fde68a 100%);
            border-color: #f59e0b;
        }
        .dash-palette-notify .card-title { color: #b45309; }
        .dash-palette-notify .card-text { color: #92400e; }
        .dash-palette-notify .dash-badge { background: #d97706; color: #fff; }
        /* Members — rose */
        .dash-palette-member {
            background: linear-gradient(148deg, #fdf2f8 0%, #fce7f3 55%, #fbcfe8 100%);
            border-color: #ec4899;
        }
        .dash-palette-member .card-title { color: #be185d; }
        .dash-palette-member .card-text { color: #9d174d; }
        .dash-palette-member .dash-cta { color: #be185d; }
        .dash-card-link:hover .dash-palette-member { border-color: #db2777; }
        /* Business directory — emerald */
        .dash-palette-business {
            background: linear-gradient(148deg, #ecfdf5 0%, #d1fae5 55%, #a7f3d0 100%);
            border-color: #10b981;
        }
        .dash-palette-business .card-title { color: #065f46; }
        .dash-palette-business .card-text { color: #047857; }
        .dash-palette-business .dash-cta { color: #065f46; }
        .dash-card-link:hover .dash-palette-business { border-color: #059669; }
        /* Administration — slate indigo */
        .dash-palette-admin {
            background: linear-gradient(148deg, #f8fafc 0%, #e2e8f0 45%, #c7d2fe 100%);
            border-color: #6366f1;
        }
        .dash-palette-admin .card-title { color: #312e81; }
        .dash-palette-admin .card-text { color: #4338ca; }
        .dash-palette-admin .dash-cta { color: #3730a3; }
        .dash-card-link:hover .dash-palette-admin { border-color: #4f46e5; }
    </style>
</head>
<body class="bg-light min-vh-100 d-flex flex-column">
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-3 mb-md-4">
    <div class="container-fluid px-3 px-sm-4">
        <a class="navbar-brand py-2" href="dashboard.php">B4Bc</a>
        <button class="navbar-toggler py-2" type="button" data-bs-toggle="collapse" data-bs-target="#dashNav"
                aria-controls="dashNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="dashNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 pt-2 pt-lg-0">
                <li class="nav-item">
                    <a class="nav-link active py-2 py-lg-1" aria-current="page" href="dashboard.php">Dashboard</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-2 py-lg-1" href="members.php">Members</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-2 py-lg-1" href="event_attendance.php">Attendance</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-2 py-lg-1" href="events_list.php">Events</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link py-2 py-lg-1" href="chapters_list.php">Chapters</a>
                </li>
            </ul>
            <div class="d-grid d-lg-inline-block pb-3 pb-lg-0">
                <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
            </div>
        </div>
    </div>
</nav>

<div class="container-fluid px-3 px-sm-4 px-lg-5 pb-5 flex-grow-1">
    <h1 class="fs-3 fw-semibold mb-2">Dashboard</h1>
    <p class="text-muted mb-4 fs-6">Choose an area to manage.</p>

    <div class="row g-3 g-md-4">
        <div class="col-12 col-md-6 col-xl-4">
            <a href="chapters_list.php" class="text-decoration-none text-reset dash-card-link d-block h-100">
                <div class="card dash-card dash-palette-chapter h-100 shadow-sm">
                    <div class="card-body d-flex flex-column p-3 p-md-4">
                        <h2 class="h5 card-title">Chapter Management</h2>
                        <p class="card-text small flex-grow-1">Chapters, leadership, member links, and meeting defaults.</p>
                        <span class="dash-cta small fw-semibold">Open chapters →</span>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <a href="events_list.php" class="text-decoration-none text-reset dash-card-link d-block h-100">
                <div class="card dash-card dash-palette-event h-100 shadow-sm">
                    <div class="card-body d-flex flex-column p-3 p-md-4">
                        <h2 class="h5 card-title">Event Management</h2>
                        <p class="card-text small flex-grow-1">Events, registrations, attendance, and QR check-in.</p>
                        <span class="dash-cta small fw-semibold">Open events →</span>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <a href="industry_segments_list.php" class="text-decoration-none text-reset dash-card-link d-block h-100">
                <div class="card dash-card dash-palette-industry h-100 shadow-sm">
                    <div class="card-body d-flex flex-column p-3 p-md-4">
                        <h2 class="h5 card-title">Industry / Segment Management</h2>
                        <p class="card-text small flex-grow-1">ISCW segments, coordinators, and wing member roles.</p>
                        <span class="dash-cta small fw-semibold">Open segments →</span>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <div class="card dash-card dash-palette-notify h-100 shadow-sm">
                <div class="card-body d-flex flex-column p-3 p-md-4">
                    <h2 class="h5 card-title">Notification Management</h2>
                    <p class="card-text small flex-grow-1">SMS, email, and announcements.</p>
                    <span class="badge dash-badge rounded-pill align-self-start px-3 py-2">Coming soon</span>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <a href="members.php" class="text-decoration-none text-reset dash-card-link d-block h-100">
                <div class="card dash-card dash-palette-member h-100 shadow-sm">
                    <div class="card-body d-flex flex-column p-3 p-md-4">
                        <h2 class="h5 card-title">Member Management</h2>
                        <p class="card-text small flex-grow-1">Member records, profiles, and directory.</p>
                        <span class="dash-cta small fw-semibold">Open members →</span>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <a href="business_directory.php" class="text-decoration-none text-reset dash-card-link d-block h-100">
                <div class="card dash-card dash-palette-business h-100 shadow-sm">
                    <div class="card-body d-flex flex-column p-3 p-md-4">
                        <h2 class="h5 card-title">Business Directory</h2>
                        <p class="card-text small flex-grow-1">Search and browse members by business details.</p>
                        <span class="dash-cta small fw-semibold">Open directory →</span>
                    </div>
                </div>
            </a>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <a href="db_sync.php" class="text-decoration-none text-reset dash-card-link d-block h-100">
                <div class="card dash-card dash-palette-admin h-100 shadow-sm">
                    <div class="card-body d-flex flex-column p-3 p-md-4">
                        <h2 class="h5 card-title">Administration</h2>
                        <p class="card-text small flex-grow-1">Database sync, migration, and system maintenance tools.</p>
                        <span class="dash-cta small fw-semibold">Open administration →</span>
                    </div>
                </div>
            </a>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
