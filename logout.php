<?php
 $_SESSION['logged_in'] = false;
 $_SESSION[] = [];
 session_destroy();
 header("Location: login.php");
 exit();
?>