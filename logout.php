<?php
session_start();

// Destroy all session data
$_SESSION = array();
session_destroy();

// Redirect to login or home page
header("Location: login.php"); 
exit;
?>
