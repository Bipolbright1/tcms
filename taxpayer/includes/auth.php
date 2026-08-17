<?php
// Include this AFTER config.php at the top of any protected taxpayer page.
if (!isset($_SESSION['taxpayer_id'])) {
    redirect('login.php');
}
