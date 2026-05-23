<?php
// index.php for B4B Dashboard
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>B4B Control Dashboard</title>

    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #eef1f7;
            padding: 40px;
        }

        h1 {
            text-align: center;
            margin-bottom: 30px;
        }

        .menu {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            max-width: 1000px;
            margin: auto;
        }

        .card {
            background: #fff;
            padding: 25px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }

        .card h2 {
            font-size: 20px;
            margin-bottom: 12px;
        }

        .card p {
            color: #555;
            margin-bottom: 18px;
            font-size: 14px;
        }

        .btn {
            display: inline-block;
            padding: 10px 18px;
            background: #007BFF;
            color: white;
            border-radius: 6px;
            font-size: 14px;
            text-decoration: none;
        }

        .btn:hover {
            background: #005fbd;
        }

        .footer {
            margin-top: 40px;
            text-align: center;
            font-size: 13px;
            color: #777;
        }
    </style>

</head>
<body>

<h1>B4B Management Dashboard</h1>

<div class="menu">

    <!-- Members List -->
    <div class="card">
        <h2>Members List</h2>
        <p>View all members, present them, or edit their details.</p>
        <a href="members.php" class="btn">Open Members</a>
    </div>

    <!-- Add Member -->
    <div class="card">
        <h2>Add New Member</h2>
        <p>Register a new member into the B4B system.</p>
        <a href="add_member.php" class="btn">Add Member</a>
    </div>

    <!-- Present Member -->
    <div class="card">
        <h2>Present a Member</h2>
        <p>Enter a member ID to present them in slideshow mode.</p>
        <a href="members.php#present" class="btn">Present Member</a>
    </div>

    <!-- Upcoming Events -->
    <div class="card">
        <h2>Upcoming Events</h2>
        <p>View upcoming B4B meetings and allow members to register.</p>
        <a href="events_public.php" class="btn">View Events</a>
    </div>

    <!-- Event Registration -->
    <div class="card">
        <h2>Event Registration</h2>
        <p>Register members for upcoming B4B events.</p>
        <a href="events_public.php" class="btn">Register for Events</a>
    </div>

    <!-- Slideshow -->
    <div class="card">
        <h2>Slideshow Viewer</h2>
        <p>Use this screen on a projector to present members.</p>
        <a href="person.php?id=1" target="projector" class="btn">Open Slideshow</a>
    </div>

</div>

<div class="footer">
    B4B Member System © <?= date('Y') ?>. All rights reserved.
</div>

</body>
</html>
