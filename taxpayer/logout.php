<?php
require_once '../config.php';
unset($_SESSION['taxpayer_id'], $_SESSION['taxpayer_name']);
redirect('login.php');
