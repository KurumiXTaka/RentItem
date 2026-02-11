<?php
require_once 'config/config.php';

logoutUser();

setFlashMessage('success', 'Anda telah berhasil logout');
redirect('login.php');
?>
