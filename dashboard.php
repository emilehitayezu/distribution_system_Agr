<?php
require_once 'db.php';
session_start();

define('ACCESS_GRANTED', true);

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'header.php';

$role = $_SESSION['role'];

switch ($role) {
    case 'farmer':
        include 'dashboards/farmer.php';
        break;
    case 'distributor':
        include 'dashboards/distributor.php';
        break;
    case 'officer':
        include 'dashboards/officer.php';
        break;
    default:
        header("Location: logout.php");
        exit();
}

require_once 'footer.php';
?>
