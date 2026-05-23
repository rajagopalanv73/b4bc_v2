<?php
session_start();
session_unset();
session_destroy();

// Optional: also clear cookies if you set any

header('Location: ..\index.php');
exit;
