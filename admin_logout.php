<?php
require 'php/auth.php';
$_SESSION = [];
session_destroy();
header('Location: admin_login.php');
exit;
