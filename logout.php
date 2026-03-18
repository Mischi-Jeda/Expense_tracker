<?php
 $_SESSION['logged_in'] = false;
 session_destroy();
 header("Location: login.php");
 exit();
?>